<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Tools\Connections\ListConnections;
use App\Mcp\Tools\Connections\RevokeConnection;
use App\Mcp\Tools\Interviews\CreateInterview;
use App\Mcp\Tools\Interviews\DeleteInterview;
use App\Mcp\Tools\Interviews\GetInterview;
use App\Mcp\Tools\Interviews\GetInterviewUrl;
use App\Mcp\Tools\Interviews\ListInterviews;
use App\Mcp\Tools\Interviews\UpdateInterview;
use App\Mcp\Tools\Reports\GetInterviewReport;
use App\Mcp\Tools\Sessions\DeleteSessions;
use App\Mcp\Tools\Sessions\GetSession;
use App\Mcp\Tools\Sessions\SearchSessions;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Override;

#[Name('Mia Agent')]
#[Version('1.0.0')]
#[Instructions(<<<'MARKDOWN'
    Mia Agent runs user interviews through an AI interviewer. An interview defines a target (a product, company or role), background context, and the topics to explore. Each participant who opens the interview link gets a session: the chat transcript, and once it ends, a summary and the participant's answers grouped by topic key.

    - Write interview content in the language the interviewer will speak, which is the interview's `language`.
    - A new interview is a draft that only signed-in admins can open. Set its status to "published" to share the link, and to "completed" to close it while keeping its results.
    - Every change applies as soon as its tool runs. Confirm with the user before deleting interviews or sessions, which cannot be undone.
    - For reports, start with get-interview-report, then use search-sessions and get-session to quote or drill into individual participants.
    MARKDOWN)]
final class MiaServer extends Server
{
    #[Override]
    public int $defaultPaginationLength = 50;

    /**
     * @var list<class-string<Server\Tool>>
     */
    #[Override]
    protected array $tools = [
        ListInterviews::class,
        GetInterview::class,
        CreateInterview::class,
        UpdateInterview::class,
        DeleteInterview::class,
        GetInterviewUrl::class,
        SearchSessions::class,
        GetSession::class,
        DeleteSessions::class,
        GetInterviewReport::class,
        ListConnections::class,
        RevokeConnection::class,
    ];
}
