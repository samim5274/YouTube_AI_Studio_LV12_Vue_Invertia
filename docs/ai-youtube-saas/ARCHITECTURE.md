# Architecture

A multi-tenant Laravel 12 application with an Inertia 3, Vue 3 and TypeScript front end. MySQL stores the data. Redis runs the queues through Horizon. FFmpeg renders the videos.

## Layers

| Layer | Location | Responsibility |
|---|---|---|
| HTTP | `app/Http` | Validate input, check permission, call a service |
| MCP and REST | `app/Mcp`, `app/Http/Controllers/Api` | The same services, behind token scopes |
| Services | `app/Services` | All business rules |
| Jobs | `app/Jobs` | `RunPipelineStage`, `RunTenantTask`, `DiscoverTopics` |
| Tenancy | `app/Tenancy` | Workspace isolation, see [TENANCY.md](TENANCY.md) |
| Front end | `resources/js` | `Pages`, `Components`, `Layouts`, `Composables`, `Types` |

`resources/css/app.css` and `resources/js/app.js` belong to the original welcome page. The studio uses `studio.css` and `app.ts`.

## How a video is made

Every step is one row in `pipeline_stages` and one queued job.

| Step | Queue | Time limit | Result |
|---|---|---|---|
| research | research | 5 min | Topic, facts and checked sources |
| script | script | 5 min | A new script version with scenes and claims |
| voice | voice | 15 min | One audio file per scene |
| visuals | video | 30 min | One image or clip per scene |
| render | render | 60 min | MP4 and subtitles |
| thumbnail | video | 5 min | JPEG |
| metadata | script | 5 min | Title, description and tags |
| quality | script | 5 min | Safety checks |
| publish | publishing | 60 min | Private upload to YouTube |
| confirm | publishing | 5 min | Waits for processing, then makes the video public or schedules it |

- **Duplicates:** each run has a number. A job with an old number, or for a finished step, does nothing. A lock allows one worker per step.
- **Retries:** temporary errors are tried four times, after 30 seconds, 2 minutes and 10 minutes. Scenes that are already done are kept, so they are not paid for again.
- **Credits:** taken once per run before the work starts, and returned if the step finally fails.
- **Lost workers:** `tenants:run recover` puts steps without a heartbeat back in the queue.

## Safety gate

`app/Services/Safety/SafetyGate.php` runs eight checks: media integrity, metadata, asset origin, licence terms, originality, sourced claims, YouTube policy and AI disclosure.

Results belong to a fingerprint of the script, video, thumbnail and metadata. Any edit makes them invalid. The gate is read again just before the upload and again before the video goes public. Nobody can override it, including administrators and MCP clients.

The checks reduce risk. They do not prove copyright clearance, and an AI model does part of the review, so it can miss things.

## Publishing without duplicates

Uploads are resumable and always start as private. If the connection drops after the last bytes were sent, nobody can tell whether YouTube has the video. The upload is then marked `needs_reconciliation` and a person decides. It is never sent again automatically.

## Schedule

| Command | When |
|---|---|
| `tenants:run subscription` | Hourly |
| `tenants:run automation` | Every 10 minutes |
| `tenants:run recover` | Every 5 minutes |
| `tenants:run scheduled-videos` | Every 10 minutes |
| `tenants:run analytics` | Daily at 09:00 |
| `providers:check` | Every 30 minutes |

Automation books one slot per video per day. A unique database key stops overlapping runs from booking a slot twice. The default is one long video and two Shorts.

## Tests

```bash
php artisan test
npm run type-check
npm run build
```

Every external API is faked, and any request that is not faked fails the test. The two full-video tests really run FFmpeg and are skipped when it is missing. Set `FFMPEG_BINARY` and `FFPROBE_BINARY` to run them.
