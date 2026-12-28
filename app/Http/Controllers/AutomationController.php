<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AutomationRun;
use App\Services\Automation\AutomationPlanner;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AutomationController extends Controller
{
    public function show(AutomationPlanner $planner, EntitlementService $entitlements): Response
    {
        return Inertia::render('Automation/Index', [
            'settings' => $planner->settings()->only(['enabled', 'daily_video_target', 'long_form_target', 'shorts_target', 'daily_credit_budget', 'auto_publish', 'timezone', 'paused_reason']),
            'dailyLimit' => $entitlements->plan()->daily_video_limit,
            'runs' => AutomationRun::query()->with(['channel:id,title', 'project:id,tenant_id,title,status'])->latest()->limit(20)->get()
                ->map(fn (AutomationRun $r): array => ['id' => $r->id, 'date' => (string) $r->run_date, 'slot' => $r->slot, 'status' => $r->status, 'note' => $r->note, 'channel' => $r->channel?->title, 'project_id' => $r->video_project_id, 'title' => $r->project?->title]),
        ]);
    }

    public function update(Request $request, AutomationPlanner $planner): RedirectResponse
    {
        $planner->configure($request->validate(self::rules()));

        return back()->with('success', 'Automation settings saved.');
    }

    /** @return array<string, list<string>> */
    public static function rules(string $presence = 'required'): array
    {
        return [
            'enabled' => [$presence, 'boolean'], 'daily_video_target' => [$presence, 'integer', 'between:0,100'], 'long_form_target' => [$presence, 'integer', 'between:0,100'],
            'shorts_target' => [$presence, 'integer', 'between:0,100'], 'daily_credit_budget' => ['sometimes', 'nullable', 'integer', 'min:1'], 'auto_publish' => [$presence, 'boolean'], 'timezone' => [$presence, 'timezone'],
        ];
    }
}
