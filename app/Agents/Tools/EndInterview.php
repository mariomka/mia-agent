<?php

declare(strict_types=1);

namespace App\Agents\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

final class EndInterview implements Tool
{
    public const string NAME = 'end_interview';

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return 'Ends the interview. Call it once every topic is covered or the turn limit is reached, in the same reply as your closing message.';
    }

    public function handle(Request $request): string
    {
        return 'The interview has ended. Write a brief closing message to the participant.';
    }

    /**
     * @return array<string, never>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
