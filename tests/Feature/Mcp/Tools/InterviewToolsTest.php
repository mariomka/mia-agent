<?php

declare(strict_types=1);

use App\Enums\InterviewStatus;
use App\Interviews\InterviewRules;
use App\Mcp\Servers\MiaServer;
use App\Mcp\Tools\Interviews\CreateInterview;
use App\Mcp\Tools\Interviews\DeleteInterview;
use App\Mcp\Tools\Interviews\GetInterview;
use App\Mcp\Tools\Interviews\GetInterviewUrl;
use App\Mcp\Tools\Interviews\ListInterviews;
use App\Mcp\Tools\Interviews\UpdateInterview;
use App\Models\Interview;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Testing\PendingTestResponse;

use function Pest\Laravel\actingAs;

pest()->use(RefreshDatabase::class);

function mia(): PendingTestResponse
{
    return MiaServer::actingAs(User::factory()->create());
}

describe('list-interviews', function (): void {
    it('lists interviews with their session count and cost, filtered by status and text', function (): void {
        $match = Interview::factory()->create(['name' => 'Checkout feedback', 'status' => InterviewStatus::Published]);
        InterviewSession::factory()->for($match)->count(2)->create(['cost' => '0.5']);
        Interview::factory()->create(['name' => 'Checkout research', 'status' => InterviewStatus::Draft]);
        Interview::factory()->create(['name' => 'Onboarding', 'status' => InterviewStatus::Published]);

        mia()->tool(ListInterviews::class, ['status' => 'published', 'search' => 'checkout'])
            ->assertOk()
            ->assertStructuredContentCount(1, 'interviews')
            ->assertStructuredContentPaths([
                'interviews.0.id' => $match->id,
                'interviews.0.sessions_count' => 2,
                'interviews.0.total_cost' => 1,
                'interviews.0.url' => $match->url(),
            ]);
    });
});

describe('list-interviews search', function (): void {
    it('matches % _ and ! literally', function (string $search, string $expectedName): void {
        foreach (['100% satisfied', '100 satisfied', 'user_id check', 'userXid check', 'Wow! survey', 'Wow survey'] as $name) {
            Interview::factory()->create(['name' => $name, 'interview_type' => 'Survey', 'target_name' => 'Acme']);
        }

        mia()->tool(ListInterviews::class, ['search' => $search])
            ->assertOk()
            ->assertStructuredContentCount(1, 'interviews')
            ->assertStructuredContentPath('interviews.0.name', $expectedName);
    })->with([
        ['0%', '100% satisfied'],
        ['user_id', 'user_id check'],
        ['Wow!', 'Wow! survey'],
    ]);
});

describe('get-interview', function (): void {
    it('returns the full definition', function (): void {
        $interview = Interview::factory()->create(['target_additional_context' => 'Chefbot is the assistant.']);

        mia()->tool(GetInterview::class, ['interview_id' => $interview->id])
            ->assertOk()
            ->assertStructuredContentPaths([
                'target_additional_context' => 'Chefbot is the assistant.',
                'topics' => $interview->topics,
            ]);
    });

    it('reports a missing interview', function (): void {
        mia()->tool(GetInterview::class, ['interview_id' => (string) Str::uuid()])->assertHasErrors(['Interview not found.']);
    });
});

describe('create-interview', function (): void {
    it('creates a draft with the form defaults and generated topic keys', function (): void {
        mia()->tool(CreateInterview::class, [
            'name' => 'Checkout feedback',
            'interview_type' => 'User Interview',
            'target_name' => 'Foodie',
            'topics' => [['question' => 'How do you pay?'], ['question' => 'What fails?', 'approach' => 'indirect', 'enabled' => false]],
        ])->assertOk()->assertStructuredContentPaths(['name' => 'Checkout feedback', 'status' => 'draft']);

        $interview = Interview::query()->sole();
        expect($interview->agent_name)->toBe('Mia')
            ->and($interview->language)->toBe('English')
            ->and($interview->status)->toBe(InterviewStatus::Draft)
            ->and($interview->topics)->toHaveCount(2)
            ->and($interview->topics[0])->toMatchArray(['question' => 'How do you pay?', 'approach' => 'direct', 'enabled' => true])
            ->and($interview->topics[1])->toMatchArray(['approach' => 'indirect', 'enabled' => false])
            ->and($interview->topics[0]['key'])->toHaveLength(10);
    });

    it('validates the fields with the admin form limits', function (): void {
        mia()->tool(CreateInterview::class, [
            'name' => str_repeat('a', 123),
            'interview_type' => 'User Interview',
            'target_name' => 'Foodie',
            'topics' => [],
        ])->assertHasErrors();

        expect(Interview::query()->count())->toBe(0);
    });

    it('rejects topics sent as a keyed object instead of a list', function (): void {
        mia()->tool(CreateInterview::class, [
            'name' => 'Onboarding',
            'interview_type' => 'User Interview',
            'target_name' => 'Acme',
            'topics' => ['intro' => ['question' => 'How did you find us?']],
        ])->assertHasErrors(['The topics field must be a list.']);

        expect(Interview::query()->count())->toBe(0);
    });

    it('rejects topics that are all disabled', function (): void {
        mia()->tool(CreateInterview::class, [
            'name' => 'Checkout feedback',
            'interview_type' => 'User Interview',
            'target_name' => 'Foodie',
            'topics' => [['question' => 'How do you pay?', 'enabled' => false]],
        ])->assertHasErrors([InterviewRules::NO_ENABLED_TOPIC_MESSAGE]);

        expect(Interview::query()->count())->toBe(0);
    });
});

describe('update-interview', function (): void {
    it('changes only the fields sent and keeps the topic keys given', function (): void {
        $interview = Interview::factory()->create(['name' => 'Old', 'language' => 'Spanish']);
        $keptKey = $interview->topics[0]['key'];

        mia()->tool(UpdateInterview::class, [
            'interview_id' => $interview->id,
            'name' => 'New',
            'status' => 'published',
            'topics' => [['key' => $keptKey, 'question' => 'Reworded?'], ['question' => 'Brand new?']],
        ])->assertOk()->assertStructuredContentPaths(['name' => 'New', 'status' => 'published']);

        $interview->refresh();
        expect($interview->language)->toBe('Spanish')
            ->and($interview->topics)->toHaveCount(2)
            ->and($interview->topics[0])->toMatchArray(['key' => $keptKey, 'question' => 'Reworded?'])
            ->and($interview->topics[1]['key'])->not->toBe($keptKey);
    });

    it('rejects invalid values', function (): void {
        $interview = Interview::factory()->create(['name' => 'Old']);

        mia()->tool(UpdateInterview::class, ['interview_id' => $interview->id, 'status' => 'archived'])->assertHasErrors();

        expect($interview->refresh()->name)->toBe('Old');
    });

    it('rejects topics that are all disabled', function (): void {
        $interview = Interview::factory()->create();
        $originalTopics = $interview->topics;

        mia()->tool(UpdateInterview::class, [
            'interview_id' => $interview->id,
            'topics' => [['question' => 'How do you pay?', 'enabled' => false], ['question' => 'What fails?', 'enabled' => false]],
        ])->assertHasErrors([InterviewRules::NO_ENABLED_TOPIC_MESSAGE]);

        expect($interview->refresh()->topics)->toBe($originalTopics);
    });

    it('rejects topics sent as a keyed object and keeps the interview viewable', function (): void {
        $user = User::factory()->create();
        $interview = Interview::factory()->create();

        MiaServer::actingAs($user)->tool(UpdateInterview::class, [
            'interview_id' => $interview->id,
            'topics' => ['intro' => ['question' => 'How did you find us?']],
        ])->assertHasErrors(['The topics field must be a list.']);

        actingAs($user)->get(route('filament.admin.resources.interviews.view', $interview))->assertOk();
    });
});

describe('delete-interview', function (): void {
    it('deletes the interview and its sessions', function (): void {
        $interview = Interview::factory()->create();
        InterviewSession::factory()->for($interview)->count(2)->create();

        mia()->tool(DeleteInterview::class, ['interview_id' => $interview->id])
            ->assertOk()
            ->assertStructuredContent(['id' => $interview->id, 'deleted' => true, 'deleted_sessions' => 2]);

        expect(Interview::query()->count())->toBe(0)
            ->and(InterviewSession::query()->count())->toBe(0);
    });
});

describe('get-interview-url', function (): void {
    it('builds the participant link with the query parameters to tag sessions with', function (): void {
        $interview = Interview::factory()->create(['status' => InterviewStatus::Draft]);

        mia()->tool(GetInterviewUrl::class, ['interview_id' => $interview->id, 'query_parameters' => ['user_id' => '42', 'campaign' => 'spring']])
            ->assertOk()
            ->assertStructuredContent([
                'url' => url("/interviews/{$interview->id}?user_id=42&campaign=spring"),
                'status' => 'draft',
                'is_open_to_participants' => false,
            ]);
    });

    it('keeps the interview id when a query parameter is named interview or is only digits', function (): void {
        $interview = Interview::factory()->create();

        mia()->tool(GetInterviewUrl::class, ['interview_id' => $interview->id, 'query_parameters' => ['interview' => 'round-2', '2026' => 'spring']])
            ->assertOk()
            ->assertStructuredContentPath('url', url("/interviews/{$interview->id}?interview=round-2&2026=spring"));
    });

    it('rejects query parameter names that are not plain identifiers', function (): void {
        mia()->tool(GetInterviewUrl::class, ['interview_id' => Interview::factory()->create()->id, 'query_parameters' => ['a b' => '1']])
            ->assertHasErrors(['Query parameter names may only use letters, digits, "_" and "-".']);
    });
});
