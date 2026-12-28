<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AiProvider;
use App\Services\Ai\ProviderManager;
use Illuminate\Console\Command;
use Throwable;

class CheckProviders extends Command
{
    protected $signature = 'providers:check';

    protected $description = 'Test the platform credentials of every AI provider';

    public function handle(ProviderManager $providers): int
    {
        foreach (AiProvider::query()->where('is_active', true)->get() as $provider) {
            $key = config('services.ai.'.$provider->code);
            [$status, $message] = ['not_configured', null];
            if (filled($key)) {
                try {
                    $providers->adapter($provider->code)->testConnection((string) $key);
                    $status = 'healthy';
                } catch (Throwable $e) {
                    [$status, $message] = ['failing', mb_substr($e->getMessage(), 0, 200)];
                }
            }
            $provider->update(['health_status' => $status, 'health_message' => $message, 'last_checked_at' => now()]);
            $this->line("{$provider->code}: {$status}");
        }

        return self::SUCCESS;
    }
}
