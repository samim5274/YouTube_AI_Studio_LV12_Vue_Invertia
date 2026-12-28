<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Enums\Stage;
use App\Exceptions\DomainException;
use App\Models\ContentTopic;
use App\Models\Niche;
use App\Models\VideoAsset;
use App\Models\VideoProject;
use App\Models\VideoPublication;
use App\Models\VideoScriptVersion;
use App\Models\YoutubeChannel;
use App\Services\AuditLogger;
use App\Services\Production\PipelineOrchestrator;
use App\Services\Production\ProjectService;
use App\Services\Production\ScriptService;
use App\Services\Production\Stages\MetadataStage;
use App\Services\Tenancy\TenantStorageService;
use App\Services\Youtube\VideoPublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectController extends Controller
{
    public function __construct(private readonly PipelineOrchestrator $pipeline) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate(['status' => ['nullable', Rule::enum(ProjectStatus::class)]]);

        return Inertia::render('Production/Index', [
            'projects' => VideoProject::query()->with(['channel:id,title', 'stages'])->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->latest()->paginate(20)->withQueryString()->through(self::row(...)),
            'filters' => $filters, 'statuses' => array_column(ProjectStatus::cases(), 'value'),
            'channels' => YoutubeChannel::query()->where('status', 'connected')->orderBy('title')->get(['id', 'title']),
            'niches' => Niche::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, ProjectService $projects): RedirectResponse
    {
        $data = $request->validate([
            'channel_id' => ['required', 'uuid'], 'format' => ['required', 'in:long,short'], 'niche_id' => ['nullable', 'uuid'], 'topic_id' => ['nullable', 'uuid'],
            'duration' => ['nullable', 'integer', 'min:15', 'max:7200', Rule::when($request->input('format') === 'short', 'max:170')], 'auto_publish' => ['required', 'boolean'], 'publish_at' => ['nullable', 'date', 'after:now'],
        ]);
        $project = $projects->create(
            YoutubeChannel::query()->with('settings')->findOrFail($data['channel_id']), $data['format'],
            isset($data['niche_id']) ? Niche::query()->findOrFail($data['niche_id']) : null,
            isset($data['topic_id']) ? ContentTopic::query()->findOrFail($data['topic_id']) : null,
            isset($data['duration']) ? (int) $data['duration'] : null, (bool) $data['auto_publish'], $request->date('publish_at')?->utc(), $request->user(),
        );
        $this->pipeline->start($project, Stage::Research);

        return redirect()->route('projects.show', $project)->with('success', 'Production started.');
    }

    public function show(VideoProject $project): Response
    {
        $project->load(['channel:id,title', 'niche:id,name', 'stages', 'metadata', 'publication']);
        $script = $project->currentScript();
        $checks = fn ($c): array => ['name' => $c->check, 'result' => $c->result, 'problems' => $c->details['problems'] ?? [], 'note' => $c->details['note'] ?? null];
        $asset = fn (?VideoAsset $a): ?array => $a === null ? null : ['id' => $a->id, 'url' => route('assets.show', $a), 'mime' => $a->mime];

        return Inertia::render('Production/Show', [
            'project' => [...self::row($project), 'niche' => $project->niche?->name, 'auto_publish' => $project->auto_publish, 'language' => $project->language, 'scheduled_publish_at' => $project->scheduled_publish_at?->toIso8601String()],
            'script' => $script === null ? null : ['version' => $script->version, 'title' => $script->title, 'scenes' => $script->scenes, 'claims' => $script->claims ?? []],
            'versions' => $project->script?->versions()->orderByDesc('version')->get()
                ->map(fn (VideoScriptVersion $v): array => ['version' => $v->version, 'title' => $v->title, 'origin' => $v->origin, 'at' => $v->created_at?->toIso8601String()]) ?? [],
            'sources' => $project->topic?->researches()->latest('id')->first()?->sources()->get(['url', 'title', 'is_valid', 'validation_note']) ?? [],
            'metadata' => $project->metadata?->only(['title', 'description', 'tags', 'category_id', 'contains_synthetic_media']),
            'publication' => $project->publication === null ? null : PublishingController::data($project->publication),
            'video' => $asset($project->latestAsset('render')), 'thumbnail' => $asset($project->latestAsset('thumbnail')),
            'checks' => $project->qualityChecks->concat($project->copyrightChecks)->concat($project->reviews)->map($checks),
            'logs' => $project->logs()->latest('created_at')->limit(50)->get(['id', 'stage', 'level', 'message', 'created_at']),
        ]);
    }

    public function script(Request $request, VideoProject $project, ScriptService $scripts): RedirectResponse
    {
        $this->assertIdle($project);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'scenes' => ['required', 'array', 'min:2', 'max:60'], 'scenes.*.narration' => ['required', 'string', 'max:3000'], 'scenes.*.visual_prompt' => ['required', 'string', 'max:1000'],
        ]);
        $version = $scripts->addVersion($project, $data['title'], $data['scenes'], $project->currentScript()->claims ?? [], $request->user());

        return back()->with('success', "Saved as version {$version->version}. Produce the video again to use it.");
    }

    public function metadata(Request $request, VideoProject $project): RedirectResponse
    {
        $this->assertIdle($project);
        if ($project->publication()->whereNotNull('youtube_video_id')->exists()) {
            throw new DomainException('This video is already on YouTube. Edit its details there.', 'already_uploaded');
        }
        $data = $request->validate([
            'title' => ['required', 'string', 'min:5', 'max:100', 'not_regex:/[<>]/'], 'description' => ['required', 'string', 'min:30', 'max:5000', 'not_regex:/[<>]/'], 'tags' => ['array', 'max:50'], 'tags.*' => ['string', 'max:100'],
        ]);
        $project->metadata()->firstOrFail()->update([...$data, 'tags' => MetadataStage::fitTags($data['tags'] ?? [])]);

        return back()->with('success', 'Details saved. Safety checks will run again before publishing.');
    }

    public function start(Request $request, VideoProject $project): RedirectResponse
    {
        $data = $request->validate(['from' => ['required', Rule::enum(Stage::class)->except([Stage::Publish, Stage::Confirm])]]);
        $this->pipeline->start($project, Stage::from($data['from']), $project->auto_publish ? null : Stage::Quality);

        return back()->with('success', 'Production started.');
    }

    public function retry(VideoProject $project): RedirectResponse
    {
        $this->pipeline->retry($project);

        return back()->with('success', 'Trying again.');
    }

    public function cancel(VideoProject $project): RedirectResponse
    {
        $this->pipeline->cancel($project);

        return back()->with('success', 'Production cancelled.');
    }

    /** Checks always run again first, so an edit cannot slip past them. */
    public function publish(Request $request, VideoProject $project, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['publish_at' => ['nullable', 'date', 'after:now']]);
        $this->pipeline->publish($project, isset($data['publish_at']) ? $request->date('publish_at') : null);
        $audit->record('video.publish_requested', 'video_project', $project->id);

        return back()->with('success', 'Publishing started.');
    }

    public function reconcile(Request $request, VideoPublication $publication, VideoPublisher $publisher): RedirectResponse
    {
        $data = $request->validate(['youtube_video_id' => ['nullable', 'regex:/^[A-Za-z0-9_-]{11}$/'], 'confirmed_missing' => ['required_without:youtube_video_id', 'boolean']]);
        if (empty($data['youtube_video_id']) && ! ($data['confirmed_missing'] ?? false)) {
            throw new DomainException('Confirm that the video is not on YouTube.', 'confirmation_required');
        }
        $publisher->reconcile($publication, $data['youtube_video_id'] ?? null);
        $this->pipeline->start($publication->project, empty($data['youtube_video_id']) ? Stage::Publish : Stage::Confirm);

        return back()->with('success', 'Publishing continues.');
    }

    public function destroy(VideoProject $project, TenantStorageService $storage, AuditLogger $audit): RedirectResponse
    {
        $this->assertIdle($project);
        $project->assets()->get()->each($storage->delete(...));
        $project->delete();
        $audit->record('video.deleted', 'video_project', $project->id, ['title' => $project->title]);

        return redirect()->route('projects.index')->with('success', 'Video deleted. Anything already on YouTube stays there.');
    }

    /** Route binding has already limited the asset to the active workspace. */
    public function asset(VideoAsset $asset, TenantStorageService $storage): StreamedResponse
    {
        return $storage->download($asset);
    }

    /** @return array<string, mixed> */
    public static function row(VideoProject $p): array
    {
        return [
            'id' => $p->id, 'title' => $p->title, 'format' => $p->format, 'status' => $p->status->value, 'stage' => $p->current_stage?->value, 'channel' => $p->channel?->title,
            'failure' => $p->failure_message, 'failure_code' => $p->failure_code, 'created_at' => $p->created_at?->toIso8601String(),
            'stages' => $p->relationLoaded('stages') ? $p->stages->map(fn ($s): array => ['stage' => $s->stage->value, 'status' => $s->status, 'progress' => $s->progress, 'attempts' => $s->attempts, 'error' => $s->error])->values() : [],
        ];
    }

    private function assertIdle(VideoProject $project): void
    {
        if ($project->status === ProjectStatus::Processing) {
            throw new DomainException('Wait for production to finish, or cancel it first.', 'already_processing');
        }
    }
}
