<?php

declare(strict_types=1);

namespace App\Services\Safety;

use App\Exceptions\ContentQuarantined;
use App\Models\VideoAsset;
use App\Models\VideoProject;
use App\Models\VideoScene;
use App\Models\VideoScriptVersion;
use App\Services\Ai\Contracts\TextProvider;
use App\Services\Ai\Data\ProviderCandidate;
use App\Services\Ai\Data\TextRequest;
use App\Services\Ai\ProviderManager;
use App\Services\Media\FFmpeg;
use App\Services\Production\AssetService;
use App\Services\Production\Prompts;
use App\Services\Tenancy\TenantStorageService;
use Closure;
use Illuminate\Support\Collection;

/**
 * Checks a finished video before it may be published. Results are tied to a
 * fingerprint of the exact script, render, thumbnail and metadata, so any later
 * change makes them stale. There is deliberately no override.
 */
final class SafetyGate
{
    /** @var array<string, list<string>> project relation => checks that must pass */
    private const REQUIRED = [
        'qualityChecks' => ['media_integrity', 'metadata_quality'],
        'copyrightChecks' => ['asset_provenance', 'license_terms'],
        'reviews' => ['script_originality', 'factual_claims', 'youtube_policy', 'ai_disclosure'],
    ];

    private const COPYRIGHT_NOTE = 'Records the declared origin and licence terms only. It is not legal advice or proof of copyright clearance.';

    public function __construct(
        private readonly FFmpeg $ffmpeg,
        private readonly TenantStorageService $storage,
        private readonly AssetService $assets,
        private readonly ProviderManager $providers,
        private readonly Prompts $prompts,
    ) {}

    /** @return list<string> Names of the checks that failed */
    public function evaluate(VideoProject $project, Closure $heartbeat): array
    {
        $script = $project->currentScript();
        $render = $project->latestAsset('render');
        $fingerprint = $this->fingerprint($project);
        if ($script === null || $render === null || $fingerprint === null) {
            return ['incomplete_video'];
        }
        $used = $this->usedAssets($project, $script);
        $review = $this->aiReview($project, $script);
        $heartbeat();

        $results = [
            'qualityChecks' => ['media_integrity' => $this->mediaIntegrity($project, $script, $render, $heartbeat), 'metadata_quality' => $this->metadataQuality($project)],
            'copyrightChecks' => ['asset_provenance' => $this->provenance($used), 'license_terms' => $this->licenses($used)],
            'reviews' => [
                'script_originality' => $this->originality($project, $script),
                'factual_claims' => [...$this->claims($project, $script), ...$review['unsupported']],
                'youtube_policy' => $review['policy'],
                'ai_disclosure' => $project->metadata?->contains_synthetic_media || $used->doesntContain('source', 'ai') ? [] : ['AI-generated media must be disclosed.'],
            ],
        ];

        $failed = [];
        foreach ($results as $relation => $checks) {
            foreach ($checks as $check => $problems) {
                $project->{$relation}()->updateOrCreate(['check' => $check], [
                    'result' => $problems === [] ? 'passed' : 'failed', 'fingerprint' => $fingerprint,
                    'details' => ['problems' => array_slice($problems, 0, 20), ...($relation === 'copyrightChecks' ? ['note' => self::COPYRIGHT_NOTE] : [])],
                ]);
                if ($problems !== []) {
                    $failed[] = $check;
                }
            }
        }

        return $failed;
    }

    /**
     * Script checks that need no AI call. Passing them does not replace evaluate().
     *
     * @return list<string>
     */
    public function scriptProblems(VideoProject $project): array
    {
        $script = $project->currentScript();

        return $script === null ? ['This video has no script yet.'] : [...$this->originality($project, $script), ...$this->claims($project, $script)];
    }

    /** Re-read at the last moment before upload and again before going public. */
    public function assertPublishable(VideoProject $project): void
    {
        $fingerprint = $this->fingerprint($project);
        $missing = [];
        foreach (self::REQUIRED as $relation => $checks) {
            $passed = $fingerprint === null ? [] : $project->{$relation}()->where('result', 'passed')->where('fingerprint', $fingerprint)->pluck('check')->all();
            array_push($missing, ...array_diff($checks, $passed));
        }
        if ($missing !== []) {
            throw new ContentQuarantined($missing);
        }
    }

    private function fingerprint(VideoProject $project): ?string
    {
        $script = $project->currentScript();
        $render = $project->latestAsset('render');
        $thumbnail = $project->latestAsset('thumbnail');
        $metadata = $project->metadata()->first();
        // A render made from an older script version is not this script's video.
        if ($script === null || $render === null || $thumbnail === null || $metadata === null || ($render->metadata['script_version_id'] ?? null) !== $script->id) {
            return null;
        }

        return hash('sha256', (string) json_encode([
            $script->content_hash, $render->checksum, $thumbnail->checksum, $metadata->title, $metadata->description, $metadata->tags, $metadata->category_id, $metadata->contains_synthetic_media,
        ]));
    }

    /** @return Collection<int, VideoAsset> */
    private function usedAssets(VideoProject $project, VideoScriptVersion $script): Collection
    {
        return VideoScene::query()->with(['voiceAsset.license', 'visualAsset.license'])->where('script_version_id', $script->id)->get()
            ->flatMap(fn (VideoScene $s): array => [$s->voiceAsset, $s->visualAsset])->push($project->latestAsset('thumbnail')?->load('license'))->filter()->values();
    }

    /** @return list<string> */
    private function mediaIntegrity(VideoProject $project, VideoScriptVersion $script, VideoAsset $render, Closure $heartbeat): array
    {
        return $this->assets->inWorkspace(function (string $dir) use ($project, $render, $heartbeat): array {
            $this->storage->copyToLocal($render, $dir.'/render.mp4');
            $info = $this->ffmpeg->probe($dir.'/render.mp4');
            $expected = (int) ($render->metadata['expected_ms'] ?? 0);
            $size = $project->isShort() ? [1080, 1920] : [1920, 1080];

            return array_values(array_filter([
                $info['has_video'] && $info['has_audio'] ? null : 'The video or audio track is missing.',
                [$info['width'], $info['height']] === $size ? null : 'The resolution is wrong.',
                $info['duration_ms'] >= $expected && $info['duration_ms'] <= $expected * 1.25 + 5000 ? null : 'The length does not match the narration.',
                $project->isShort() && $info['duration_ms'] > 180_000 ? 'Shorts can be at most three minutes long.' : null,
                $this->ffmpeg->decodeErrors($dir.'/render.mp4', $heartbeat) === null ? null : 'The file has decoding errors.',
            ]));
        });
    }

    /** @return list<string> */
    private function metadataQuality(VideoProject $project): array
    {
        $m = $project->metadata()->first();
        if ($m === null) {
            return ['Metadata is missing.'];
        }

        return array_values(array_filter([
            mb_strlen(trim($m->title)) < 5 || mb_strlen($m->title) > 100 ? 'The title must be 5 to 100 characters.' : null,
            mb_strlen(trim($m->description)) < 30 || mb_strlen($m->description) > 5000 ? 'The description must be 30 to 5,000 characters.' : null,
            preg_match('/[<>]/', $m->title.$m->description) === 1 ? 'Angle brackets are not allowed.' : null,
        ]));
    }

    /**
     * @param  Collection<int, VideoAsset>  $assets
     * @return list<string>
     */
    private function provenance(Collection $assets): array
    {
        return $assets->filter(fn (VideoAsset $a): bool => $a->license === null || blank($a->license->source_reference) || ($a->source === 'ai' && blank($a->provider)))
            ->map(fn (VideoAsset $a): string => "A {$a->kind} asset has no recorded origin.")->unique()->values()->all();
    }

    /**
     * @param  Collection<int, VideoAsset>  $assets
     * @return list<string>
     */
    private function licenses(Collection $assets): array
    {
        return $assets->filter(fn (VideoAsset $a): bool => ! ($a->license?->commercial_use || ($a->provider !== null && $this->assets->providerConfirmed($a->provider, $a->metadata['mode'] ?? 'platform'))))
            ->map(fn (VideoAsset $a): string => "Commercial use has not been confirmed for the {$a->provider} account.")->unique()->values()->all();
    }

    /** @return list<string> */
    private function originality(VideoProject $project, VideoScriptVersion $script): array
    {
        $mine = $this->shingles($script->full_text);
        $others = VideoScriptVersion::query()->where('video_script_id', '!=', $script->video_script_id)->latest()->limit(200)->get(['id', 'full_text', 'content_hash']);
        foreach ($others as $other) {
            $theirs = $this->shingles($other->full_text);
            $overlap = $mine === [] ? 0 : count(array_intersect_key($mine, $theirs)) / count($mine);
            if ($other->content_hash === $script->content_hash || $overlap > 0.4) {
                return ['The script repeats too much of an earlier video.'];
            }
        }

        return [];
    }

    /** @return array<string, true> Five-word sequences */
    private function shingles(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $set = [];
        for ($i = 0; $i + 5 <= count($words); $i++) {
            $set[implode(' ', array_slice($words, $i, 5))] = true;
        }

        return $set;
    }

    /** @return list<string> */
    private function claims(VideoProject $project, VideoScriptVersion $script): array
    {
        $valid = $project->topic?->researches()->latest('id')->first()?->sources()->where('is_valid', true)->pluck('url')->map(fn (string $u): string => rtrim($u, '/'))->all() ?? [];
        if ($valid === []) {
            return ['No verified sources are on record.'];
        }

        return collect($script->claims ?? [])->reject(fn (array $c): bool => in_array(rtrim((string) ($c['source_url'] ?? ''), '/'), $valid, true))
            ->map(fn (array $c): string => 'No verified source for: '.mb_substr((string) ($c['claim'] ?? ''), 0, 200))->values()->all();
    }

    /** @return array{unsupported: list<string>, policy: list<string>} */
    private function aiReview(VideoProject $project, VideoScriptVersion $script): array
    {
        $strings = Prompts::list(['type' => 'string']);
        $metadata = $project->metadata()->first();
        $input = 'Review this video before publication. '
            ."\nFacts: ".$this->prompts->data($project->topic?->researches()->latest('id')->first()->key_facts ?? [])
            ."\nMetadata: ".$this->prompts->data(['title' => $metadata?->title, 'description' => $metadata?->description])
            ."\nScript: ".$this->prompts->data($script->full_text);
        [$result] = $this->providers->run('text', fn (TextProvider $p, ProviderCandidate $c) => $p->generate($c->apiKey, $c->model->code, new TextRequest(
            $this->prompts->for('review'), $input, 'safety_review', Prompts::object(['unsupported_claims' => $strings, 'policy_issues' => $strings]), maxOutputTokens: 6000,
        )), $project->id);
        if (! is_array($result->data['unsupported_claims'] ?? null) || ! is_array($result->data['policy_issues'] ?? null)) {
            return ['unsupported' => ['The review did not finish.'], 'policy' => ['The review did not finish.']];
        }

        return ['unsupported' => array_values(array_map(strval(...), $result->data['unsupported_claims'])), 'policy' => array_values(array_map(strval(...), $result->data['policy_issues']))];
    }
}
