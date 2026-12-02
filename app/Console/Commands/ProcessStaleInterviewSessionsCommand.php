<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\InterviewSessionStatus;
use App\Interviews\SummarizeInterviewSession;
use App\Models\InterviewSession;
use Closure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Throwable;

#[Description('Process interview sessions that have not been updated for more than two hours and summarize finished sessions that lack a summary')]
#[Signature('interview:process-stale')]
final class ProcessStaleInterviewSessionsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SummarizeInterviewSession $summarizeInterviewSession): int
    {
        $twoHoursAgo = Date::now()->subHours(2);

        $staleSessions = InterviewSession::query()->where('status', InterviewSessionStatus::inProgress)
            ->where('updated_at', '<', $twoHoursAgo)
            ->get();

        $this->info("Found {$staleSessions->count()} stale interview sessions.");

        $failedCount = 0;

        foreach ($staleSessions as $session) {
            $isProcessed = $this->attempt($session, fn () => $this->processStaleSession($summarizeInterviewSession, $session));
            $failedCount += $isProcessed ? 0 : 1;
        }

        $this->info('Stale interview sessions processed successfully.');

        $failedCount += $this->summarizeFinishedSessions($summarizeInterviewSession);

        $hasFailures = $failedCount > 0;

        if ($hasFailures) {
            $this->error("Failed to process {$failedCount} interview sessions.");

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * Runs the work for one session, reporting a failure instead of aborting the run.
     *
     * @param  Closure(): void  $work
     */
    private function attempt(InterviewSession $session, Closure $work): bool
    {
        try {
            $work();

            return true;
        } catch (Throwable $throwable) {
            report($throwable);
            $this->error("Failed to process session {$session->id}: {$throwable->getMessage()}");

            return false;
        }
    }

    /**
     * Retries the summary of finished sessions whose deferred summary failed, keeping their status.
     *
     * @return int The number of sessions that failed
     */
    private function summarizeFinishedSessions(SummarizeInterviewSession $summarizeInterviewSession): int
    {
        // Leaves time for the summary deferred at the end of the last turn to finish first.
        $tenMinutesAgo = Date::now()->subMinutes(10);

        $unsummarizedSessions = InterviewSession::query()
            ->whereIn('status', [InterviewSessionStatus::completed, InterviewSessionStatus::partiallyCompleted])
            ->whereNull('summary')
            ->where('updated_at', '<', $tenMinutesAgo)
            ->get()
            ->filter(fn (InterviewSession $session): bool => $this->hasUserMessages($session));

        $this->info("Found {$unsummarizedSessions->count()} finished interview sessions without a summary.");

        $failedCount = 0;

        foreach ($unsummarizedSessions as $session) {
            $this->info("Summarizing finished session: {$session->id}");

            $isSummarized = $this->attempt($session, fn () => $summarizeInterviewSession->handle($session));
            $failedCount += $isSummarized ? 0 : 1;
        }

        return $failedCount;
    }

    /**
     * Process a stale interview session.
     */
    private function processStaleSession(SummarizeInterviewSession $summarizeInterviewSession, InterviewSession $session): void
    {
        $this->info("Processing stale session: {$session->id}");

        $hasUserMessages = $this->hasUserMessages($session);

        if ($hasUserMessages) {
            $this->processSessionWithUserMessages($summarizeInterviewSession, $session);
        } else {
            $this->processSessionWithoutUserMessages($session);
        }

        $session->save();
    }

    /**
     * Check if the session has any user messages.
     */
    private function hasUserMessages(InterviewSession $session): bool
    {
        return array_any($session->messages, fn (array $message): bool => $message['type'] === 'user');
    }

    /**
     * Process a session that has user messages.
     */
    private function processSessionWithUserMessages(SummarizeInterviewSession $summarizeInterviewSession, InterviewSession $session): void
    {
        $this->info("Session {$session->id} has user messages, processing as partially completed.");

        $summarizeInterviewSession->handle($session, InterviewSessionStatus::partiallyCompleted);

        $this->info("Session {$session->id} marked as partially completed.");
    }

    /**
     * Process a session that has no user messages.
     */
    private function processSessionWithoutUserMessages(InterviewSession $session): void
    {
        $this->info("Session {$session->id} has no user messages, marking as canceled.");

        $session->update(['status' => InterviewSessionStatus::canceled]);

        $this->info("Session {$session->id} marked as canceled.");
    }
}
