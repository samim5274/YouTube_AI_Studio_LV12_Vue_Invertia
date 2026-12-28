<?php

declare(strict_types=1);

namespace App\Services\Production;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\VideoProject;
use App\Models\VideoScript;
use App\Models\VideoScriptVersion;
use Illuminate\Support\Facades\DB;

final class ScriptService
{
    /**
     * Versions are never edited in place; every change adds one.
     *
     * @param  list<array{narration: string, visual_prompt: string}>  $scenes
     * @param  list<array{claim: string, source_url: string}>  $claims
     */
    public function addVersion(VideoProject $project, string $title, array $scenes, array $claims, ?User $author = null): VideoScriptVersion
    {
        if ($project->publication()->whereNotNull('youtube_video_id')->exists()) {
            throw new DomainException('This video is already on YouTube, so its script is locked.', 'already_uploaded');
        }
        $scenes = array_values(array_map(fn (array $s): array => ['narration' => trim(strip_tags($s['narration'])), 'visual_prompt' => trim(strip_tags($s['visual_prompt']))], $scenes));
        $text = implode("\n\n", array_column($scenes, 'narration'));

        return DB::transaction(function () use ($project, $title, $scenes, $claims, $author, $text): VideoScriptVersion {
            VideoProject::query()->whereKey($project->id)->lockForUpdate()->first();
            $script = VideoScript::query()->firstOrCreate(['video_project_id' => $project->id]);
            $version = $script->versions()->create([
                'version' => (int) $script->versions()->max('version') + 1, 'title' => mb_substr($title, 0, 200), 'full_text' => $text, 'scenes' => $scenes, 'claims' => $claims,
                'content_hash' => hash('sha256', mb_strtolower((string) preg_replace('/\s+/u', ' ', $text))),
                'origin' => $author === null ? 'ai' : 'human', 'created_by' => $author?->id,
            ]);
            $script->update(['current_version' => $version->version]);

            return $version;
        });
    }
}
