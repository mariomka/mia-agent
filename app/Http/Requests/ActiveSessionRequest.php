<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\InterviewSessionStatus;
use App\Enums\InterviewStatus;
use App\Models\Interview;
use App\Models\InterviewSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use LogicException;

/**
 * Resolves the in-progress session a participant is talking in, rejecting unavailable interviews and finished sessions.
 */
abstract class ActiveSessionRequest extends FormRequest
{
    private ?InterviewSession $resolvedSession = null;

    /**
     * @return array<string, list<string>>
     */
    abstract protected function payloadRules(): array;

    /**
     * @return array<string, list<string>>
     */
    final public function rules(): array
    {
        return [
            'sessionId' => ['required', 'uuid'],
            'interviewId' => ['bail', 'required', 'uuid', 'exists:interviews,id'],
            ...$this->payloadRules(),
        ];
    }

    final public function interviewSession(): InterviewSession
    {
        return $this->resolvedSession ?? throw new LogicException('The session is resolved after validation.');
    }

    protected function passedValidation(): void
    {
        $interview = Interview::query()->findOrFail($this->string('interviewId')->toString());
        $isHiddenDraft = $interview->status === InterviewStatus::Draft && $this->user() === null;
        $isClosed = $interview->status === InterviewStatus::Completed;

        $session = InterviewSession::query()
            ->where('id', $this->string('sessionId')->toString())
            ->where('interview_id', $interview->id)
            ->first();

        if ($isHiddenDraft || $isClosed || $session === null) {
            throw new HttpResponseException(response()->json(['error' => 'Interview not found or not available.'], 404));
        }

        $isFinished = $session->status !== InterviewSessionStatus::inProgress;

        if ($isFinished) {
            throw new HttpResponseException(response()->json([
                'error' => 'This interview is already completed and cannot accept new messages.',
                'finished' => true,
            ], 409));
        }

        $this->resolvedSession = $session;
    }
}
