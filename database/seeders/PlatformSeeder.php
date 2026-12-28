<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AiProvider;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/** Plans and AI catalogue. Safe to run again: existing rows keep the admin's changes. */
class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        // Starting points only. Prices are in poisha; edit everything in the admin panel.
        $plans = [
            ['free', 'Free', 0, 0, 0, 1, 1, 1, 150, 1024, 60, 1, false, false],
            ['basic', 'Basic', 199000, 1990000, 7, 2, 3, 3, 6000, 20480, 600, 2, true, false],
            ['pro', 'Pro', 599000, 5990000, 7, 10, 10, 10, 25000, 102400, 1800, 5, true, true],
            ['enterprise', 'Enterprise', 1999000, 19990000, 0, 50, 100, 50, 120000, 1048576, 7200, 20, true, true],
        ];
        foreach ($plans as $i => [$code, $name, $monthly, $annual, $trial, $channels, $members, $daily, $credits, $storage, $duration, $jobs, $analytics, $mcp]) {
            SubscriptionPlan::query()->firstOrCreate(['code' => $code], [
                'name' => $name, 'currency' => 'BDT', 'monthly_price_minor' => $monthly, 'annual_price_minor' => $annual, 'trial_days' => $trial, 'max_channels' => $channels, 'max_members' => $members, 'daily_video_limit' => $daily,
                'monthly_credits' => $credits, 'storage_limit_mb' => $storage, 'max_video_duration_seconds' => $duration, 'max_concurrent_jobs' => $jobs, 'analytics_access' => $analytics, 'mcp_access' => $mcp, 'sort_order' => $i,
            ]);
        }

        // Prices are in micro-USD, from the providers' pages on 2026-12-28. ElevenLabs prices depend
        // on your contract, so they start at zero: set them in the admin panel or its cost shows as nothing.
        $providers = [
            'openai' => ['OpenAI', [
                ['gpt-6.1-terra', 'text', 1_000_000, 5_000_000, 'token', true], ['gpt-6.2-sol', 'text', 2_000_000, 10_000_000, 'token', false], ['gpt-6.3-astra', 'text', 8_000_000, 40_000_000, 'token', false],
                ['gpt-image-2.6-flare', 'image', 5_000_000, 30_000_000, 'token', true], ['gpt-image-2.6-sunburst', 'image', 5_000_000, 30_000_000, 'token', false],
            ]],
            'elevenlabs' => ['ElevenLabs', [['eleven_v4', 'speech', 0, 0, 'character', true], ['eleven_v3', 'speech', 0, 0, 'character', false]]],
            'replicate' => ['Replicate', [['prunaai/p-video', 'video', 0, 20_000, 'second', true]]],
        ];
        foreach ($providers as $code => [$name, $models]) {
            $provider = AiProvider::query()->firstOrCreate(['code' => $code], ['name' => $name]);
            foreach ($models as [$model, $capability, $input, $output, $unit, $default]) {
                $provider->models()->firstOrCreate(['code' => $model, 'capability' => $capability], ['input_price_micros' => $input, 'output_price_micros' => $output, 'price_unit' => $unit, 'is_default' => $default]);
            }
        }
    }
}
