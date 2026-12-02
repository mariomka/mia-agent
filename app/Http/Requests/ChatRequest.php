<?php

declare(strict_types=1);

namespace App\Http\Requests;

final class ChatRequest extends ActiveSessionRequest
{
    public const int MAX_MESSAGE_LENGTH = 5000;

    /**
     * @return array<string, list<string>>
     */
    protected function payloadRules(): array
    {
        return [
            'chatInput' => ['nullable', 'string', 'max:'.self::MAX_MESSAGE_LENGTH],
        ];
    }
}
