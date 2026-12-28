<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\VideoPublication;
use Inertia\Inertia;
use Inertia\Response;

class PublishingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Publishing/Index', [
            'publications' => VideoPublication::query()->with(['project:id,tenant_id,title,format', 'channel:id,title'])->latest()->paginate(25)
                ->through(fn (VideoPublication $p): array => [...self::data($p), 'title' => $p->project?->title, 'format' => $p->project?->format, 'channel' => $p->channel?->title]),
        ]);
    }

    /** @return array<string, mixed> */
    public static function data(VideoPublication $p): array
    {
        return [
            'id' => $p->id, 'project_id' => $p->video_project_id, 'status' => $p->status, 'youtube_video_id' => $p->youtube_video_id,
            'youtube_url' => $p->youtube_video_id ? 'https://www.youtube.com/watch?v='.$p->youtube_video_id : null,
            'publish_at' => $p->publish_at?->toIso8601String(), 'published_at' => $p->published_at?->toIso8601String(), 'error' => $p->last_error,
        ];
    }
}
