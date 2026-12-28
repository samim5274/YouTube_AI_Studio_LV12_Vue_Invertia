<?php

declare(strict_types=1);

namespace App\Services\Production\Stages;

use App\Exceptions\DomainException;
use App\Models\VideoProject;
use App\Services\Ai\Contracts\TextProvider;
use App\Services\Ai\Data\ProviderCandidate;
use App\Services\Ai\Data\TextRequest;
use App\Services\Ai\ProviderManager;
use App\Services\Production\Prompts;
use App\Services\Production\StageHandler;
use App\Services\Production\StageRun;

final class MetadataStage implements StageHandler
{
    public function __construct(private readonly ProviderManager $providers, private readonly Prompts $prompts) {}

    public function handle(VideoProject $project, StageRun $run): void
    {
        $script = $project->currentScript() ?? throw new DomainException('This video has no script yet.', 'missing_script');
        $schema = Prompts::object(['title' => ['type' => 'string'], 'description' => ['type' => 'string'], 'tags' => Prompts::list(['type' => 'string'])]);
        $input = "Write metadata in language \"{$project->language}\": a title of at most 90 characters, a description of 80 to 200 words, and 5 to 12 tags.\nScript: "
            .$this->prompts->data(['title' => $script->title, 'text' => mb_substr($script->full_text, 0, 12000)]);
        [$result] = $this->providers->run('text', fn (TextProvider $p, ProviderCandidate $c) => $p->generate($c->apiKey, $c->model->code,
            new TextRequest($this->prompts->for('metadata'), $input, 'video_metadata', $schema, maxOutputTokens: 4000)), $project->id);

        $project->metadata()->updateOrCreate([], [
            'title' => mb_substr($this->clean((string) $result->data['title']), 0, 100),
            'description' => $this->description($project, $this->clean((string) $result->data['description'])),
            'tags' => self::fitTags($result->data['tags'] ?? []),
            'category_id' => $project->channel?->settings->category_id ?? '27',
            'contains_synthetic_media' => true,
        ]);
    }

    /** Appends the sources and an AI disclosure, within YouTube's 5,000 character limit. */
    private function description(VideoProject $project, string $body): string
    {
        $urls = $project->topic?->researches()->latest('id')->first()?->sources()->where('is_valid', true)->limit(10)->pluck('url')->all() ?? [];
        $footer = ($urls === [] ? '' : "\n\nSources:\n".$this->clean(implode("\n", $urls)))."\n\nThis video was made with the help of AI tools.";

        return mb_substr($body, 0, max(0, 5000 - mb_strlen($footer))).mb_substr($footer, 0, 5000);
    }

    private function clean(string $text): string
    {
        return trim(str_replace(['<', '>'], '', $text));
    }

    /**
     * YouTube counts separators, and two extra characters for a tag containing spaces.
     *
     * @param  array<int, mixed>  $tags
     * @return list<string>
     */
    public static function fitTags(array $tags): array
    {
        [$kept, $length] = [[], 0];
        foreach ($tags as $tag) {
            $tag = trim(str_replace(['<', '>', ',', '"', '#'], '', (string) $tag));
            $size = mb_strlen($tag) + (str_contains($tag, ' ') ? 2 : 0) + ($kept === [] ? 0 : 1);
            if (mb_strlen($tag) < 2 || mb_strlen($tag) > 100 || in_array(mb_strtolower($tag), array_map(mb_strtolower(...), $kept), true) || $length + $size > 500) {
                continue;
            }
            $kept[] = $tag;
            $length += $size;
        }

        return $kept;
    }
}
