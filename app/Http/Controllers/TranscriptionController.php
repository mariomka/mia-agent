<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\TranscriptionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Transcription;
use Throwable;

final class TranscriptionController
{
    public function __invoke(TranscriptionRequest $request): JsonResponse
    {
        try {
            $transcription = Transcription::of($request->audio())
                ->timeout(60)
                ->generate(config()->string('agent.transcription.provider'), config()->string('agent.transcription.model'));
        } catch (Throwable $throwable) {
            Log::error('Audio transcription failed.', ['exception' => $throwable]);

            return response()->json(['error' => 'The audio could not be transcribed.'], 502);
        }

        $request->interviewSession()->addTranscriptionUsage($transcription->usage);

        return response()->json(['text' => mb_trim($transcription->text)]);
    }
}
