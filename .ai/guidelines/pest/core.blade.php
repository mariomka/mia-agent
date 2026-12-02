@php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
@endphp
# Pest

- This project uses Pest. Create tests with `{{ $assist->artisanCommand('make:test --pest {name}') }}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Do not delete tests or test files without approval.
- Fake AI providers in tests with `InterviewAgent::fake()`, `InterviewSummarizer::fake()` and `Transcription::fake()`. Tests never call a real provider.

## Running Tests

- Run the narrowest set of tests that covers the change: `just test <file>` or `just test --filter=<name>`.
- The complete suite is `just check`, and the pre-push hook runs it.
