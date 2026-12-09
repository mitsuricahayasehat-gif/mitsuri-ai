# Mitsuri AI

Mitsuri AI is an AI-assisted content generation platform for Mitsuri Family Massage & Reflexology.

## Release

Current release: `v0.1.0-alpha`

This is an early development release. Some integrations and deployment procedures still require validation.

## Technology Stack

- Laravel 13
- Filament 5
- PHP 8.4
- PostgreSQL 17
- Redis 7
- n8n 2.48.7
- Docker Compose
- Google Gemini through an n8n workflow

## Current Capabilities

- Queued AI content generation using Redis.
- n8n webhook integration.
- Provider response and metadata validation.
- AI output validation for supported social media formats.
- Retry policy for selected temporary service errors.
- Redis-based cooldown handling.
- AI generation job and log tracking.
- Content versioning.
- Filament action to request AI generation.
- Stale AI job recovery command.
- Generated content is stored as a draft.

## Supported Content Targets

- Instagram Feed
- Instagram Story
- Instagram Reels
- Threads

## Architecture Overview

1. A user requests content generation from the Filament interface.
2. Laravel creates an AI generation job.
3. Redis queues the job for the AI worker.
4. The worker sends a request to the n8n webhook.
5. The n8n workflow communicates with the configured AI provider.
6. Laravel validates provider evidence and generated content.
7. Valid output is saved as a content version in draft status.

## Docker Compose

The tracked `docker-compose.yml` provides the infrastructure services:

- PostgreSQL
- Redis
- n8n

Application, web server, worker, and scheduler deployment configuration may be environment-specific. Production overrides and secrets must be maintained separately and must not be committed to this repository.

## Configuration

Use the Laravel `.env.example` as a starting point for local configuration.

Never commit:
- `.env` files containing real credentials.
- Database dumps or production databases.
- API keys, access tokens, or encryption keys.
- Production Docker Compose overrides.
- Backups or runtime data.

Keep `N8N_ENCRYPTION_KEY` stable for an existing n8n installation. Do not regenerate it when restoring or continuing an existing environment.

## Testing

The project includes automated tests for AI generation, provider evidence validation, retry behavior, concurrency, stale recovery, and queue processing.

Some integration tests use mocked HTTP responses. Passing those tests does not establish that the live n8n workflow or Gemini provider is working.

## Current Limitations

- Live n8n and Gemini integration still requires end-to-end validation.
- Image generation is not implemented in this release.
- Generated content is saved as draft.
- Automatic approval and publishing are not implemented.
- Production deployment instructions are environment-specific.

## Security

- Keep credentials outside source control.
- Restrict access to Filament and infrastructure services.
- Do not expose the n8n editor publicly without appropriate access controls.
- Review configuration and access permissions before production deployment.

## License

All rights reserved. No open-source license has been granted unless explicitly added to this repository.
