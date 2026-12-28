<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\ContentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NicheController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PublishingController;
use App\Http\Controllers\Settings\AccountController;
use App\Http\Controllers\Settings\McpController;
use App\Http\Controllers\Settings\ProviderController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Called by payment gateways and by the customer's browser coming back from them.
Route::post('billing/webhook/{gateway}', [BillingController::class, 'webhook'])->middleware('throttle:120,1')->name('billing.webhook');
Route::match(['get', 'post'], 'billing/return/{gateway}/{result}', [BillingController::class, 'returned'])->name('billing.return');
Route::get('invitations/{token}', [TeamController::class, 'showInvitation'])->middleware('throttle:30,1')->name('invitations.show');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding');
    Route::post('onboarding/workspace', [OnboardingController::class, 'workspace'])->name('onboarding.workspace');
    Route::post('onboarding/plan', [OnboardingController::class, 'plan'])->middleware(['tenant', 'permission:billing.manage'])->name('onboarding.plan');
    Route::post('invitations/{token}/accept', [TeamController::class, 'accept'])->name('invitations.accept');
    Route::post('workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('workspaces/{workspace}/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');
});

Route::middleware(['auth', 'verified', 'tenant', 'onboarded'])->group(function (): void {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::middleware('permission:content.view')->group(function (): void {
        Route::get('content', [ContentController::class, 'index'])->name('content.index');
        Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
        Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
        Route::get('assets/{asset}', [ProjectController::class, 'asset'])->name('assets.show');
        Route::get('publishing', [PublishingController::class, 'index'])->name('publishing.index');
        Route::get('channels', [ChannelController::class, 'index'])->name('channels.index');
    });

    Route::middleware('permission:content.edit')->group(function (): void {
        Route::post('content/topics', [ContentController::class, 'store'])->name('topics.store');
        Route::post('content/discover', [ContentController::class, 'discover'])->middleware('throttle:ai-actions')->name('topics.discover');
        Route::patch('content/topics/{topic}', [ContentController::class, 'update'])->name('topics.update');
        Route::get('niches', [NicheController::class, 'index'])->name('niches.index');
        Route::post('niches', [NicheController::class, 'store'])->name('niches.store');
        Route::put('niches/{niche}', [NicheController::class, 'update'])->name('niches.update');
        Route::post('projects', [ProjectController::class, 'store'])->middleware('throttle:ai-actions')->name('projects.store');
        Route::post('projects/{project}/script', [ProjectController::class, 'script'])->name('projects.script');
        Route::put('projects/{project}/metadata', [ProjectController::class, 'metadata'])->name('projects.metadata');
        Route::post('projects/{project}/start', [ProjectController::class, 'start'])->middleware('throttle:ai-actions')->name('projects.start');
        Route::post('projects/{project}/retry', [ProjectController::class, 'retry'])->middleware('throttle:ai-actions')->name('projects.retry');
        Route::post('projects/{project}/cancel', [ProjectController::class, 'cancel'])->name('projects.cancel');
        Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    });
    Route::middleware('permission:content.publish')->group(function (): void {
        Route::post('projects/{project}/publish', [ProjectController::class, 'publish'])->name('projects.publish');
        Route::post('publications/{publication}/reconcile', [ProjectController::class, 'reconcile'])->name('publications.reconcile');
    });

    Route::get('analytics', AnalyticsController::class)->middleware('permission:analytics.view')->name('analytics.index');

    Route::middleware('permission:automation.manage')->group(function (): void {
        Route::get('automation', [AutomationController::class, 'show'])->name('automation.show');
        Route::put('automation', [AutomationController::class, 'update'])->name('automation.update');
    });

    Route::middleware('permission:channels.manage')->prefix('channels')->name('channels.')->group(function (): void {
        Route::get('connect', [ChannelController::class, 'connect'])->name('connect');
        Route::get('callback', [ChannelController::class, 'callback'])->name('callback');
        Route::get('{channel}', [ChannelController::class, 'show'])->name('show');
        Route::put('{channel}', [ChannelController::class, 'update'])->name('update');
        Route::delete('{channel}', [ChannelController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('billing')->name('billing.')->group(function (): void {
        Route::get('/', [BillingController::class, 'index'])->middleware('permission:billing.view')->name('index');
        Route::middleware('permission:billing.manage')->group(function (): void {
            Route::put('profile', [BillingController::class, 'profile'])->name('profile');
            Route::post('change', [BillingController::class, 'change'])->name('change');
            Route::post('cancel', [BillingController::class, 'cancel'])->name('cancel');
            Route::post('resume', [BillingController::class, 'resume'])->name('resume');
            Route::post('renew', [BillingController::class, 'renew'])->name('renew');
            Route::post('invoices/{invoice}/checkout', [BillingController::class, 'checkout'])->middleware('throttle:10,1')->name('checkout');
            Route::post('invoices/{invoice}/manual', [BillingController::class, 'manual'])->middleware('throttle:10,1')->name('manual');
        });
    });

    Route::middleware('permission:team.manage')->prefix('team')->name('team.')->group(function (): void {
        Route::get('/', [TeamController::class, 'index'])->name('index');
        Route::post('invitations', [TeamController::class, 'invite'])->middleware('throttle:20,1')->name('invite');
        Route::delete('invitations/{invitation}', [TeamController::class, 'revoke'])->name('invitations.revoke');
        Route::patch('{member}', [TeamController::class, 'update'])->name('update');
        Route::delete('{member}', [TeamController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('settings')->name('settings.')->group(function (): void {
        Route::middleware('permission:workspace.manage')->group(function (): void {
            Route::get('workspace', [WorkspaceController::class, 'show'])->name('workspace');
            Route::put('workspace', [WorkspaceController::class, 'update'])->name('workspace.update');
            Route::post('support-access', [WorkspaceController::class, 'grantSupport'])->name('support.grant');
            Route::delete('support-access/{grant}', [WorkspaceController::class, 'revokeSupport'])->name('support.revoke');
        });
        Route::get('audit', [WorkspaceController::class, 'audit'])->middleware('permission:audit.view')->name('audit');
        Route::middleware(['permission:credentials.manage', 'password.confirm'])->group(function (): void {
            Route::get('providers', [ProviderController::class, 'index'])->name('providers');
            Route::put('providers/{provider}', [ProviderController::class, 'update'])->name('providers.update');
            Route::post('providers/{provider}/test', [ProviderController::class, 'test'])->middleware('throttle:10,1')->name('providers.test');
            Route::post('voices', [ProviderController::class, 'storeVoice'])->name('voices.store');
            Route::delete('voices/{voice}', [ProviderController::class, 'destroyVoice'])->name('voices.destroy');
            Route::put('styles', [ProviderController::class, 'styles'])->name('styles');
        });
        Route::middleware(['permission:mcp.manage', 'password.confirm'])->group(function (): void {
            Route::get('mcp', [McpController::class, 'index'])->name('mcp');
            Route::post('mcp', [McpController::class, 'store'])->name('mcp.store');
            Route::delete('mcp/{client}', [McpController::class, 'destroy'])->name('mcp.destroy');
        });
    });
});

// Personal account pages work without a workspace.
Route::middleware('auth')->prefix('settings')->name('settings.')->group(function (): void {
    Route::get('profile', [AccountController::class, 'profile'])->name('profile');
    Route::get('security', [AccountController::class, 'security'])->name('security');
    Route::delete('sessions', [AccountController::class, 'logoutOthers'])->middleware('throttle:6,1')->name('sessions.destroy');
    Route::post('deletion', [AccountController::class, 'requestDeletion'])->middleware('throttle:6,1')->name('deletion.request');
    Route::delete('deletion', [AccountController::class, 'cancelDeletion'])->name('deletion.cancel');
});

Route::middleware(['auth', 'verified', 'super-admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('users', [AdminController::class, 'users'])->name('users');
    Route::get('tenants', [AdminController::class, 'tenants'])->name('tenants');
    Route::get('tenants/{tenant}', [AdminController::class, 'tenant'])->name('tenant');
    Route::patch('tenants/{tenant}', [AdminController::class, 'updateTenant'])->name('tenant.update');
    Route::get('payments', [AdminController::class, 'payments'])->name('payments');
    Route::post('payments/{transaction}/review', [AdminController::class, 'reviewPayment'])->name('payments.review');
    Route::post('payments/{payment}/refund', [AdminController::class, 'refund'])->name('payments.refund');
    Route::get('plans', [PlanController::class, 'index'])->name('plans');
    Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
    Route::put('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
    Route::get('settings', [AdminController::class, 'settings'])->name('settings');
    Route::put('settings', [AdminController::class, 'updateSettings'])->name('settings.update');
    Route::put('providers/{provider}', [AdminController::class, 'updateProvider'])->name('providers.update');
    Route::get('audit', [AdminController::class, 'audit'])->name('audit');
});
