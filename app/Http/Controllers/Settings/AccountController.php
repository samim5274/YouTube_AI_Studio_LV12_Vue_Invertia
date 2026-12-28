<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\LoginActivity;
use App\Models\Tenant;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function profile(Request $request): Response
    {
        return Inertia::render('Settings/Profile', ['deletionRequestedAt' => $request->user()->deletion_requested_at?->toIso8601String()]);
    }

    public function security(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Settings/Security', [
            'twoFactor' => ['enabled' => $user->two_factor_secret !== null, 'confirmed' => $user->two_factor_confirmed_at !== null],
            'sessions' => DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->limit(20)->get()
                ->map(fn (object $s): array => ['ip' => $s->ip_address, 'agent' => $s->user_agent, 'current' => $s->id === $request->session()->getId(), 'last_active' => date(DATE_ATOM, (int) $s->last_activity)]),
            'activity' => LoginActivity::query()->where('user_id', $user->id)->latest('created_at')->limit(15)->get()
                ->map(fn (LoginActivity $a): array => ['id' => $a->id, 'event' => $a->event, 'ip' => $a->ip_address, 'agent' => $a->user_agent, 'at' => $a->created_at->toIso8601String()]),
        ]);
    }

    public function logoutOthers(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        // Also invalidates "remember me" cookies on other devices.
        $request->user()->forceFill(['remember_token' => Str::random(60)])->save();

        return back()->with('success', 'Other sessions were signed out.');
    }

    public function requestDeletion(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        if (Tenant::query()->where('owner_id', $request->user()->id)->whereHas('members', fn ($q) => $q->where('user_id', '!=', $request->user()->id))->exists()) {
            return back()->with('error', 'Remove the other members from the workspaces you own first.');
        }
        $request->user()->forceFill(['deletion_requested_at' => now()])->save();
        $audit->record('account.deletion_requested', 'user', $request->user()->id);

        return back()->with('success', 'We received your deletion request and will process it within 30 days.');
    }

    public function cancelDeletion(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->user()->forceFill(['deletion_requested_at' => null])->save();
        $audit->record('account.deletion_withdrawn', 'user', $request->user()->id);

        return back()->with('success', 'Your deletion request was withdrawn.');
    }
}
