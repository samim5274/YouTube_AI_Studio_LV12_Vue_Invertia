<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Jobs\DiscoverTopics;
use App\Models\ContentTopic;
use App\Models\Niche;
use App\Models\YoutubeChannel;
use App\Services\Billing\EntitlementService;
use App\Services\Production\TopicService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ContentController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['status' => ['nullable', 'in:suggested,approved,used,rejected'], 'search' => ['nullable', 'string', 'max:100']]);

        return Inertia::render('Content/Index', [
            'topics' => ContentTopic::query()->with(['channel:id,title', 'niche:id,name'])
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($filters['search'] ?? null, fn ($q, $s) => $q->where('title', 'like', '%'.addcslashes($s, '%_\\').'%'))
                ->orderByRaw('scheduled_for is null')->orderBy('scheduled_for')->orderByDesc('score')->paginate(30)->withQueryString()
                ->through(fn (ContentTopic $t): array => [
                    'id' => $t->id, 'title' => $t->title, 'angle' => $t->angle, 'format' => $t->format, 'score' => $t->score, 'status' => $t->status,
                    'scheduled_for' => $t->scheduled_for?->toDateString(), 'channel' => $t->channel?->title, 'channel_id' => $t->youtube_channel_id, 'niche' => $t->niche?->name,
                ]),
            'filters' => $filters,
            'channels' => YoutubeChannel::query()->where('status', 'connected')->orderBy('title')->get(['id', 'title']),
            'niches' => Niche::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, TopicService $topics): RedirectResponse
    {
        $data = $request->validate([
            'channel_id' => ['required', 'uuid'], 'niche_id' => ['nullable', 'uuid'], 'title' => ['required', 'string', 'max:200'],
            'angle' => ['nullable', 'string', 'max:1000'], 'format' => ['required', 'in:long,short'], 'scheduled_for' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $topic = $topics->add(YoutubeChannel::query()->findOrFail($data['channel_id']), $data['title'], $data['format'],
            isset($data['niche_id']) ? Niche::query()->findOrFail($data['niche_id']) : null, $data['angle'] ?? null)
            ?? throw new DomainException('This channel already has a very similar topic.', 'duplicate_topic');
        $topic->update(['status' => 'approved', 'scheduled_for' => $data['scheduled_for'] ?? null]);

        return back()->with('success', 'Topic added.');
    }

    public function discover(Request $request, TenantContext $context, EntitlementService $entitlements): RedirectResponse
    {
        $data = $request->validate(['channel_id' => ['required', 'uuid'], 'niche_id' => ['nullable', 'uuid'], 'format' => ['required', 'in:long,short']]);
        $entitlements->assertUsable();
        $channel = YoutubeChannel::query()->findOrFail($data['channel_id']);
        $niche = isset($data['niche_id']) ? Niche::query()->findOrFail($data['niche_id']) : null;
        DiscoverTopics::dispatch($context->id(), (string) Str::uuid7(), $channel->id, $niche?->id, $data['format'], 8);

        return back()->with('success', 'Looking for topics. New ideas will appear here in a minute or two.');
    }

    public function update(Request $request, ContentTopic $topic): RedirectResponse
    {
        $data = $request->validate(['status' => ['sometimes', 'in:suggested,approved,rejected'], 'scheduled_for' => ['sometimes', 'nullable', 'date_format:Y-m-d']]);
        if ($topic->status === 'used') {
            throw new DomainException('This topic is already in use.', 'topic_used');
        }
        $topic->update($data);

        return back()->with('success', 'Topic updated.');
    }
}
