<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Interviews;

use App\Enums\InterviewStatus;
use App\Interviews\InterviewRules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

final class InterviewSchema
{
    /**
     * @return array<string, Type>
     */
    public static function fields(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Internal name of the interview, at most 122 characters.'),
            'interview_type' => $schema->string()->description('Kind of interview, such as "User Interview", "Screening Interview" or "Customer Feedback".'),
            'target_name' => $schema->string()->description('Product, company or role the interview is about.'),
            'target_description' => $schema->string()->description('One or two sentences about the target, at most 300 characters.'),
            'target_additional_context' => $schema->string()->description('Background the interviewer and the summarizer need: products, features, names and jargon participants may mention. At most 15000 characters.'),
            'welcome_message' => $schema->string()->description('Fixed first message. Leave empty to let the agent greet.'),
            'goodbye_message' => $schema->string()->description('Fixed closing message. Leave empty to let the agent say goodbye.'),
            'agent_name' => $schema->string()->description('Name the interviewer introduces itself with. Defaults to "Mia".'),
            'language' => $schema->string()->description('Language the interviewer speaks, in English, such as "Spanish". Defaults to "English".'),
            'status' => $schema->string()->enum(array_column(InterviewStatus::cases(), 'value'))->description('draft is only reachable by signed-in admins, published is open to anyone with the link, completed closes it. Defaults to draft.'),
            'topics' => $schema->array()->min(1)->max(10)->items($schema->object([
                'key' => $schema->string()->description('Keep the existing key when editing a topic, so past session answers stay linked to it. Omit for a new topic.'),
                'question' => $schema->string()->description('The question to explore, at most 180 characters.')->required(),
                'description' => $schema->string()->description('What to find out with this topic, at most 300 characters.'),
                'approach' => $schema->string()->enum(InterviewRules::APPROACHES)->description('direct asks the question as is, indirect gets at it through related questions. Defaults to direct.'),
                'enabled' => $schema->boolean()->description('Disabled topics are kept but not asked. Defaults to true.'),
            ]))->description('Between 1 and 10 topics, in the order they are asked. Sending topics replaces the whole list.'),
        ];
    }
}
