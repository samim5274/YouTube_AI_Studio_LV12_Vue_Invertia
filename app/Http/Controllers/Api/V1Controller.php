<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ChannelController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PublishingController;
use App\Models\VideoProject;
use App\Models\YoutubeChannel;
use App\Services\Billing\CreditService;
use App\Services\Billing\UsageService;
use Illuminate\Http\JsonResponse;

/** Read-only REST API. It uses the same tokens and scopes as the MCP server. */
class V1Controller extends Controller
{
    public function channels(): JsonResponse
    {
        return response()->json(['data' => YoutubeChannel::query()->orderBy('title')->get()->map(ChannelController::data(...))]);
    }

    public function projects(): JsonResponse
    {
        $page = VideoProject::query()->with(['channel:id,title', 'stages'])->latest()->paginate(25);

        return response()->json(['data' => $page->getCollection()->map(ProjectController::row(...)), 'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    public function project(VideoProject $project): JsonResponse
    {
        $project->load(['channel:id,title', 'stages', 'publication']);

        return response()->json(['data' => [...ProjectController::row($project), 'publication' => $project->publication ? PublishingController::data($project->publication) : null]]);
    }

    public function usage(UsageService $usage, CreditService $credits): JsonResponse
    {
        return response()->json(['data' => ['credits' => $credits->balance(), 'month' => $usage->currentMonth()]]);
    }
}
