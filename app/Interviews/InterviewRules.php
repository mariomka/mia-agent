<?php

declare(strict_types=1);

namespace App\Interviews;

use App\Enums\InterviewStatus;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Validation for interviews written outside the admin form, kept to the limits that form enforces.
 */
final class InterviewRules
{
    public const array APPROACHES = ['direct', 'indirect'];

    public const int TOPIC_KEY_LENGTH = 10;

    public const string NO_ENABLED_TOPIC_MESSAGE = 'Enable at least one topic, or the interview has nothing to ask.';

    /**
     * @return array<string, list<mixed>>
     */
    public static function create(): array
    {
        return [
            'name' => ['required', 'string', 'max:122'],
            'interview_type' => ['required', 'string', 'max:100'],
            'target_name' => ['required', 'string', 'max:100'],
            'target_description' => ['nullable', 'string', 'max:300'],
            'target_additional_context' => ['nullable', 'string', 'max:15000'],
            'welcome_message' => ['nullable', 'string', 'max:300'],
            'goodbye_message' => ['nullable', 'string', 'max:300'],
            'agent_name' => ['required', 'string', 'max:40'],
            'language' => ['required', 'string', 'max:40'],
            'status' => ['required', Rule::enum(InterviewStatus::class)],
            'topics' => ['required', 'array', 'min:1', 'max:10', self::hasEnabledTopic()],
            'topics.*' => ['array:key,question,description,approach,enabled'],
            'topics.*.key' => ['nullable', 'string', 'alpha_num', 'max:40', 'distinct'],
            'topics.*.question' => ['required', 'string', 'max:180'],
            'topics.*.description' => ['nullable', 'string', 'max:300'],
            'topics.*.approach' => ['nullable', Rule::in(self::APPROACHES)],
            'topics.*.enabled' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Every field is optional on update, but one that is sent must be valid.
     *
     * @return array<string, list<mixed>>
     */
    public static function update(): array
    {
        $rules = self::create();

        foreach ($rules as $field => $fieldRules) {
            $isTopLevelField = ! str_contains($field, '.');

            if ($isTopLevelField) {
                $rules[$field] = ['sometimes', ...$fieldRules];
            }
        }

        return $rules;
    }

    /**
     * Topics left without an enabled one give the agent nothing to ask, so a session would end on its first message.
     *
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    public static function hasEnabledTopic(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $topics = is_array($value) ? $value : [];
            $hasEnabledTopic = array_any($topics, fn (mixed $topic): bool => is_array($topic) && (bool) ($topic['enabled'] ?? true));

            if (! $hasEnabledTopic) {
                $fail(self::NO_ENABLED_TOPIC_MESSAGE);
            }
        };
    }

    /**
     * Fills the defaults the admin form gives a new topic, and keeps the keys that sessions' topic answers point to.
     *
     * @param  list<array<string, mixed>>  $topics
     * @return list<array{key: string, question: mixed, description: mixed, approach: mixed, enabled: bool}>
     */
    public static function normalizeTopics(array $topics): array
    {
        return array_map(fn (array $topic): array => [
            'key' => is_string($topic['key'] ?? null) && $topic['key'] !== '' ? $topic['key'] : Str::random(self::TOPIC_KEY_LENGTH),
            'question' => $topic['question'] ?? null,
            'description' => $topic['description'] ?? null,
            'approach' => $topic['approach'] ?? self::APPROACHES[0],
            'enabled' => (bool) ($topic['enabled'] ?? true),
        ], $topics);
    }
}
