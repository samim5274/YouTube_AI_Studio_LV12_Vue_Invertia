<?php

declare(strict_types=1);

namespace App\Services\Production\Stages;

use App\Exceptions\ProviderException;
use App\Models\ContentTopic;
use App\Models\TopicResearch;
use App\Models\VideoProject;
use App\Services\Ai\Contracts\TextProvider;
use App\Services\Ai\Data\ProviderCandidate;
use App\Services\Ai\Data\TextRequest;
use App\Services\Ai\ProviderManager;
use App\Services\Media\SafeHttpClient;
use App\Services\Production\Prompts;
use App\Services\Production\StageHandler;
use App\Services\Production\StageRun;
use App\Services\Production\TopicService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;

final class ResearchStage implements StageHandler
{
    private const MIN_SOURCES = 2;

    public function __construct(
        private readonly ProviderManager $providers,
        private readonly TopicService $topics,
        private readonly Prompts $prompts,
        private readonly SafeHttpClient $http,
    ) {}

    public function handle(VideoProject $project, StageRun $run): void
    {
        $topic = $project->topic ?? $this->chooseTopic($project, $run);
        $run->progress(30);

        $schema = Prompts::object([
            'summary' => ['type' => 'string'],
            'key_facts' => Prompts::list(Prompts::object(['fact' => ['type' => 'string'], 'source_url' => ['type' => 'string']])),
        ]);
        [$result, $candidate] = $this->providers->run('text', fn (TextProvider $p, ProviderCandidate $c) => $p->generate($c->apiKey, $c->model->code, new TextRequest(
            $this->prompts->for('research'), 'Research this video topic: '.$this->prompts->data(['title' => $topic->title, 'angle' => $topic->angle]), 'research', $schema, webSearch: true,
        )), $project->id);
        $run->progress(60);

        // Trust only URLs the search tool reports having used, not ones written into the answer.
        $searched = [];
        foreach ($result->sources as $source) {
            $searched[$this->normalize($source['url'])] = $source;
        }
        $facts = array_values(array_filter($result->data['key_facts'] ?? [], fn (array $f): bool => isset($searched[$this->normalize($f['source_url'])])));
        $checked = [];
        foreach (array_unique(array_map(fn (array $f): string => $this->normalize($f['source_url']), $facts)) as $url) {
            $checked[$url] = $this->validate($searched[$url]['url']);
            $run->heartbeat();
        }
        $valid = array_keys(array_filter($checked, fn (?string $problem): bool => $problem === null));

        DB::transaction(function () use ($topic, $result, $candidate, $facts, $valid, $checked, $searched): void {
            $research = TopicResearch::query()->create([
                'content_topic_id' => $topic->id, 'summary' => (string) ($result->data['summary'] ?? ''), 'provider' => $candidate->provider, 'model' => $candidate->model->code,
                'key_facts' => array_values(array_filter($facts, fn (array $f): bool => in_array($this->normalize($f['source_url']), $valid, true))),
            ]);
            foreach ($checked as $url => $problem) {
                $research->sources()->create([
                    'url' => $searched[$url]['url'], 'title' => mb_substr($searched[$url]['title'], 0, 500), 'is_valid' => $problem === null, 'validation_note' => $problem, 'accessed_at' => now(),
                ]);
            }
        });
        if (count($valid) < self::MIN_SOURCES) {
            throw new ProviderException('Not enough reliable sources were found for this topic.', 'insufficient_sources');
        }
        $run->log(count($valid).' sources verified.');
    }

    private function chooseTopic(VideoProject $project, StageRun $run): ContentTopic
    {
        $pick = fn (): ?ContentTopic => ContentTopic::query()->where('youtube_channel_id', $project->youtube_channel_id)->where('format', $project->format)
            ->when($project->niche_id, fn ($q) => $q->where('niche_id', $project->niche_id))
            ->whereIn('status', ['approved', 'suggested'])
            ->where(fn ($q) => $q->whereNull('scheduled_for')->orWhereDate('scheduled_for', '<=', today()))
            ->orderByRaw("case when status = 'approved' then 0 else 1 end")->orderByDesc('score')->first();

        $topic = $pick();
        if ($topic === null) {
            $this->topics->discover($project->channel, $project->niche, $project->format, projectId: $project->id);
            $topic = $pick();
        }
        // The conditional update makes sure two projects never take the same topic.
        if ($topic === null || ContentTopic::query()->whereKey($topic->id)->whereIn('status', ['approved', 'suggested'])->update(['status' => 'used']) === 0) {
            throw new ProviderException('No new topic was found. Trying again.', 'no_topic', true);
        }
        $project->update(['content_topic_id' => $topic->id, 'title' => $topic->title]);
        $project->setRelation('topic', $topic);
        $run->log('Chose topic: '.$topic->title);

        return $topic;
    }

    /** Null when the page is reachable, otherwise the reason it was rejected. */
    private function validate(string $url): ?string
    {
        try {
            $response = $this->http->get($url);
        } catch (ProviderException $e) {
            return $e->getMessage();
        } catch (ConnectionException) {
            return 'The page could not be reached.';
        }

        return match (true) {
            $response->successful() => null,
            // The search tool read the page even though the site turns away automated checks.
            in_array($response->status(), [401, 403, 429], true) => null,
            default => 'The page returned HTTP '.$response->status().'.',
        };
    }

    private function normalize(string $url): string
    {
        $url = (string) preg_replace('/([?&])utm_[^&#]*/', '$1', $url);

        return rtrim((string) preg_replace('/#.*$/', '', $url), '/?&');
    }
}
