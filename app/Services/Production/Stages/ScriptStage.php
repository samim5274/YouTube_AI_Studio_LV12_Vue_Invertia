<?php

declare(strict_types=1);

namespace App\Services\Production\Stages;

use App\Exceptions\ProviderException;
use App\Models\VideoProject;
use App\Services\Ai\Contracts\TextProvider;
use App\Services\Ai\Data\ProviderCandidate;
use App\Services\Ai\Data\TextRequest;
use App\Services\Ai\ProviderManager;
use App\Services\Production\Prompts;
use App\Services\Production\ScriptService;
use App\Services\Production\StageHandler;
use App\Services\Production\StageRun;

final class ScriptStage implements StageHandler
{
    private const WORDS_PER_SECOND = 2.3;

    public function __construct(private readonly ProviderManager $providers, private readonly Prompts $prompts, private readonly ScriptService $scripts) {}

    public function handle(VideoProject $project, StageRun $run): void
    {
        $research = $project->topic?->researches()->latest('id')->first()
            ?? throw new ProviderException('This topic has not been researched yet.', 'missing_research');
        $words = (int) round($project->target_duration_seconds * self::WORDS_PER_SECOND);
        $scenes = max(3, min(40, (int) round($project->target_duration_seconds / ($project->isShort() ? 7 : 14))));
        $string = ['type' => 'string'];
        $schema = Prompts::object([
            'title' => $string,
            'scenes' => Prompts::list(Prompts::object(['narration' => $string, 'visual_prompt' => $string])),
            'claims' => Prompts::list(Prompts::object(['claim' => $string, 'source_url' => $string])),
        ]);
        $input = "Write a script of about {$words} words in {$scenes} scenes, in language \"{$project->language}\". Visual prompts must be in English."
            .($project->isShort() ? ' It is a vertical Short: be fast and make one point.' : '')
            ."\nList every factual claim you make with the source URL that supports it."
            ."\nVisual style: ".$this->prompts->data($project->channel?->settings?->visual_style ?: 'cinematic, realistic, consistent lighting')
            ."\nTopic: ".$this->prompts->data(['title' => $project->topic->title, 'angle' => $project->topic->angle])
            ."\nResearch: ".$this->prompts->data(['summary' => $research->summary, 'facts' => $research->key_facts]);

        [$result] = $this->providers->run('text', fn (TextProvider $p, ProviderCandidate $c) => $p->generate($c->apiKey, $c->model->code,
            new TextRequest($this->prompts->for('script'), $input, 'video_script', $schema, maxOutputTokens: 24000)), $project->id);

        $written = array_values(array_filter($result->data['scenes'] ?? [], fn (array $s): bool => trim($s['narration']) !== '' && trim($s['visual_prompt']) !== ''));
        if (count($written) < 2 || count($written) > 60) {
            throw new ProviderException('The script came back incomplete.', 'invalid_output', true);
        }
        $version = $this->scripts->addVersion($project, (string) $result->data['title'], $written, $result->data['claims'] ?? []);
        $project->update(['title' => $version->title]);
        $run->log("Script version {$version->version} written with ".count($written).' scenes.');
    }
}
