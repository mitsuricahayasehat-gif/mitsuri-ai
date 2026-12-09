# Release Notes

## v0.1.0-alpha

Release stage: Alpha
Project: Mitsuri AI

### Added

- AI content generation job processing.
- Redis queue integration for AI generation.
- n8n webhook client.
- Google Gemini provider workflow integration.
- Provider evidence and metadata validation.
- AI output validation for Instagram Feed, Instagram Story, Instagram Reels, and Threads.
- Conservative retry policy for selected temporary service errors.
- Redis-based cooldown mechanism.
- AI generation logs and job tracking.
- Content versioning.
- Filament action to trigger AI generation.
- Stale AI generation job recovery command.
- Automated tests for validation, retry, concurrency, recovery, and queue processing.

### Behavior

- Generated content is saved as a draft.
- Active generation jobs prevent duplicate generation requests from the Filament action.
- Invalid provider evidence or invalid output is rejected.
- Retry behavior is limited to configured retryable errors.
- No automatic publishing is performed.

### Validation

Automated test suites previously executed during development include:

- AI error classification.
- AI V3 regression.
- Provider evidence validation.
- HTTP client evidence integration.
- Retry policy and retry edge cases.
- Concurrency and job lifecycle.
- Finalization and stale recovery.
- Worker processing.
- Redis queue end-to-end test using a mocked n8n HTTP response.

These results represent development test coverage. They do not certify live n8n/Gemini integration or production readiness.

### Known Limitations

- Live n8n/Gemini end-to-end validation remains pending.
- Actual image generation is not included.
- Content approval and social media publishing workflows are not included.
- Production deployment configuration is maintained separately.

### Upgrade Notes

- Preserve existing environment variables and credentials.
- Do not regenerate the existing Laravel application key or n8n encryption key.
- Back up the database before applying deployment changes.
