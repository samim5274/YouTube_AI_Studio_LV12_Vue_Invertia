<?php

declare(strict_types=1);

namespace App\Services\Production;

use App\Models\ContentTopic;
use App\Models\Niche;
use App\Models\YoutubeChannel;
use App\Services\Ai\Contracts\TextProvider;
use App\Services\Ai\Data\ProviderCandidate;
use App\Services\Ai\Data\TextRequest;
use App\Services\Ai\ProviderManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class TopicService
{
    private const SIMILARITY_LIMIT = 0.6;

    public function __construct(private readonly ProviderManager $providers, private readonly Prompts $prompts) {}

    /** @return Collection<int, ContentTopic> New topics, best first */
    public function discover(YoutubeChannel $channel, ?Niche $niche, string $format, int $count = 5, ?string $projectId = null, ?string $planId = null): Collection
    {
        $recent = $this->recentTitles($channel);
        $score = ['type' => 'integer', 'minimum' => 0, 'maximum' => 100];
        $schema = Prompts::object(['topics' => Prompts::list(Prompts::object([
            'title' => ['type' => 'string'], 'angle' => ['type' => 'string'], 'interest' => $score, 'originality' => $score, 'sourceability' => $score,
        ]))]);
        $input = "Propose {$count} topics for a ".($format === 'short' ? 'vertical Short under one minute' : 'long-form video').', written in language "'.($channel->settings->language ?? 'en').'".'
            ."\nChannel: ".$this->prompts->data($channel->title)
            ."\nNiche: ".$this->prompts->data($niche ? ['name' => $niche->name, 'description' => $niche->description, 'keywords' => $niche->keywords] : 'any subject that suits the channel')
            ."\nAlready covered, do not repeat: ".$this->prompts->data(array_slice($recent, 0, 60));

        [$result] = $this->providers->run('text', fn (TextProvider $p, ProviderCandidate $c) => $p->generate($c->apiKey, $c->model->code,
            new TextRequest($this->prompts->for('topics'), $input, 'topic_ideas', $schema, webSearch: true, maxOutputTokens: 6000)), $projectId);

        $created = collect();
        foreach ($result->data['topics'] ?? [] as $idea) {
            $topic = $this->add($channel, (string) $idea['title'], $format, $niche, (string) $idea['angle'], $planId, [
                'interest' => (int) $idea['interest'], 'originality' => (int) $idea['originality'], 'sourceability' => (int) $idea['sourceability'],
            ], $recent);
            if ($topic !== null) {
                $created->push($topic);
                $recent[] = $topic->title;
            }
        }

        return $created->sortByDesc('score')->values();
    }

    /**
     * Returns null when the topic duplicates one this channel already has.
     *
     * @param  array<string, int>  $scores
     * @param  list<string>|null  $recent
     */
    public function add(YoutubeChannel $channel, string $title, string $format, ?Niche $niche = null, ?string $angle = null, ?string $planId = null, array $scores = [], ?array $recent = null): ?ContentTopic
    {
        $title = Str::limit(trim(strip_tags($title)), 200, '');
        if ($title === '' || $this->isDuplicate($title, $recent ?? $this->recentTitles($channel))) {
            return null;
        }
        $scores = array_map(fn (int $s): int => max(0, min(100, $s)), $scores);

        try {
            return ContentTopic::query()->create([
                'youtube_channel_id' => $channel->id, 'niche_id' => $niche?->id, 'content_plan_id' => $planId, 'title' => $title, 'angle' => $angle, 'format' => $format,
                'topic_hash' => hash('sha256', implode(' ', $this->words($title))), 'score_breakdown' => $scores,
                'score' => $scores === [] ? 50 : (int) round(($scores['interest'] ?? 0) * 0.4 + ($scores['originality'] ?? 0) * 0.3 + ($scores['sourceability'] ?? 0) * 0.3),
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /** @param list<string> $existing */
    public function isDuplicate(string $title, array $existing): bool
    {
        $words = $this->words($title);
        foreach ($existing as $other) {
            $otherWords = $this->words($other);
            $union = count(array_unique([...$words, ...$otherWords]));
            if ($union > 0 && count(array_intersect($words, $otherWords)) / $union >= self::SIMILARITY_LIMIT) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function recentTitles(YoutubeChannel $channel): array
    {
        return array_values(ContentTopic::query()->withTrashed()->where('youtube_channel_id', $channel->id)->latest()->limit(500)->pluck('title')->all());
    }

    /** @return list<string> Sorted unique words, so word order and punctuation do not matter. \p{M} keeps Bengali vowel signs. */
    private function words(string $title): array
    {
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($title), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_diff(array_unique($words), ['the', 'a', 'an', 'of', 'to', 'in', 'and', 'for', 'is', 'on', 'how', 'why', 'what']);
        sort($words);

        return $words;
    }
}
