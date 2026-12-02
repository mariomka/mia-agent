<p align="center">
  <img src="public/images/mia-agent-logo-squared.png" alt="Mia Agent" width="150">
</p>

# Mia Agent

Mia Agent runs user interviews through an AI interviewer. You define the interview in an admin panel. You then share a link, and participants answer in a chat. When an interview ends, Mia Agent summarizes it and groups the answers by topic.

## Features

- **Streamed AI interviews.** The agent runs on Claude Haiku 5.5 through the [Laravel AI SDK](https://github.com/laravel/ai) and streams its replies. It ends the interview with a tool call when the topics are covered or the turn limit is reached.
- **Interview context.** Each interview can include background on the product or company. The agent and the summarizer then understand the names and terms that participants mention.
- **Configurable topics.** Each topic has a question, a description and an approach. Enable or disable topics per interview.
- **Multi-language.** Set the language the agent uses for each interview.
- **Voice dictation.** Participants can dictate answers with the microphone. OpenAI transcribes the audio, and the text goes into the input so the participant can review it before sending.
- **Summaries.** Completed and abandoned sessions get a summary and the answers grouped per topic.
- **Cost tracking.** Each session records its token usage and the cost of its tokens and dictated audio, with prices per model in `config/agent.php`.
- **Admin panel.** A Filament panel at `/admin` manages interviews and shows sessions, transcripts and results.
- **MCP server.** Claude and other MCP clients can create and edit interviews, build their links, search sessions and get reports per interview, signing in with OAuth.

## Stack

Laravel 13, PHP 8.6, Filament 5, Inertia 3, Vue 3 with TypeScript, Pinia, Tailwind 4, Vite 8, Pest 5 and Vitest.

## Getting started

### Prerequisites

- PHP 8.6
- Composer
- Node.js and npm
- [just](https://github.com/casey/just)
- An Anthropic API key for the interviews and an OpenAI API key for transcription

### Installation

```bash
just setup
```

This command installs the dependencies, creates `.env`, generates the app key, runs the migrations, installs the git hooks and builds the frontend.

Then set your keys in `.env`:

```dotenv
ANTHROPIC_API_KEY=
OPENAI_API_KEY=
```

To create the local admin user (`admin@example.com` / `password`), run:

```bash
just artisan db:seed
```

### Configuration

| Variable                       | Default            | Purpose                          |
| ------------------------------ | ------------------ | -------------------------------- |
| `AGENT_PROVIDER`               | `anthropic`        | Provider for the interview agent |
| `AGENT_MODEL`                  | `claude-haiku-5-5` | Model for the interview agent    |
| `AGENT_TRANSCRIPTION_PROVIDER` | `openai`           | Provider for voice dictation     |
| `AGENT_TRANSCRIPTION_MODEL`    | `gpt-transcribe`   | Model for voice dictation        |

Token prices per model are in `config/agent.php`. A model without a price records its tokens at zero cost and logs a warning.

### Development

```bash
just dev
```

This command runs the web server, the queue worker, the log viewer and Vite. It does not run the scheduler. The scheduler runs `interview:process-stale`, which closes and summarizes abandoned sessions. To run the scheduler locally, use `just artisan schedule:work`. Run `just` to list all recipes.

### MCP server

The MCP server lives at `/mcp`. A client only needs that URL. It discovers the OAuth server, registers itself, and sends you through the admin login and a consent screen.

- **Claude (web and desktop):** go to Settings, then Connectors, add a custom connector, and enter `https://<your-host>/mcp`. Claude must be able to reach the host over HTTPS.
- **Claude Code:** run `claude mcp add --transport http mia https://<your-host>/mcp`, then `/mcp` inside Claude Code to sign in.

The tools are `list-interviews`, `get-interview`, `create-interview`, `update-interview`, `delete-interview`, `get-interview-url`, `search-sessions`, `get-session`, `delete-sessions`, `get-interview-report`, `list-connections` and `revoke-connection`.

In the admin panel, the user menu opens **MCP Connections**. It shows the server URL and the clients connected to your account, and revokes any of them.

Access tokens last one hour and refresh tokens 30 days. In production, set `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY` (generate them with `php artisan passport:keys`) and run the scheduler, which purges expired tokens and abandoned client registrations daily.

### Quality checks

```bash
just lint                  # apply Rector, Pint, ESLint and Prettier fixes
just test tests/Feature    # run the given Pest tests
just check                 # full gate: type coverage, all tests, lint and static analysis
```

The git hooks lint the staged files on commit and run `just check` before every push.

## License

[AGPL-3.0](LICENSE)
