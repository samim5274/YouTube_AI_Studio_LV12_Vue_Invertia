<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\LoginActivity;
use App\Models\User;
use App\Notifications\SecurityAlert;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        $status = fn (Request $r): array => ['status' => $r->session()->get('status')];
        Fortify::loginView(fn (Request $r) => Inertia::render('Auth/Login', $status($r)));
        Fortify::registerView(fn () => Inertia::render('Auth/Register'));
        Fortify::requestPasswordResetLinkView(fn (Request $r) => Inertia::render('Auth/ForgotPassword', $status($r)));
        Fortify::resetPasswordView(fn (Request $r) => Inertia::render('Auth/ResetPassword', ['token' => $r->route('token'), 'email' => (string) $r->query('email')]));
        Fortify::verifyEmailView(fn (Request $r) => Inertia::render('Auth/VerifyEmail', $status($r)));
        Fortify::confirmPasswordView(fn () => Inertia::render('Auth/ConfirmPassword'));
        Fortify::twoFactorChallengeView(fn () => Inertia::render('Auth/TwoFactorChallenge'));

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(app(LoginRateLimiter::class)->throttleKeyFor($r)),
            Limit::perMinute(30)->by('login-ip:'.$r->ip()),
        ]);
        RateLimiter::for('two-factor', fn (Request $r) => Limit::perMinute(5)->by($r->session()->get('login.id')));

        Event::listen(Login::class, $this->recordLogin(...));
        Event::listen(Failed::class, fn (Failed $e) => $this->activity($e->user?->getAuthIdentifier(), 'failed'));
        Event::listen(TwoFactorAuthenticationConfirmed::class, fn ($e) => $e->user->notify(new SecurityAlert('Two-factor authentication was turned on', request()->ip())));
        Event::listen(TwoFactorAuthenticationDisabled::class, fn ($e) => $e->user->notify(new SecurityAlert('Two-factor authentication was turned off', request()->ip())));
    }

    private function recordLogin(Login $event): void
    {
        /** @var User $user */
        $user = $event->user;
        $previous = LoginActivity::query()->where('user_id', $user->id)->where('event', 'login');
        // Alert on an unfamiliar browser, but not on the very first sign-in.
        if ((clone $previous)->exists() && (clone $previous)->where('user_agent', $this->agent())->doesntExist()) {
            $user->notify(new SecurityAlert('New sign-in from an unfamiliar browser', request()->ip()));
        }
        $this->activity($user->id, 'login');
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
    }

    private function activity(int|string|null $userId, string $event): void
    {
        LoginActivity::query()->create(['user_id' => $userId, 'event' => $event, 'ip_address' => request()->ip(), 'user_agent' => $this->agent(), 'created_at' => now()]);
    }

    private function agent(): string
    {
        return Str::limit((string) request()->userAgent(), 250, '');
    }
}
