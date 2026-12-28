<?php

declare(strict_types=1);

return [
    'media_disk' => env('MEDIA_DISK', 'local'),
    'ffmpeg' => env('FFMPEG_BINARY', 'ffmpeg'),
    'ffprobe' => env('FFPROBE_BINARY', 'ffprobe'),
    'subtitle_font' => env('SUBTITLE_FONT', 'Noto Sans Bengali'),

    // Comma-separated proxy addresses, when running behind a load balancer.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'max_owned_workspaces' => (int) env('MAX_OWNED_WORKSPACES', 5),

    'defaults' => ['daily_video_target' => 3, 'long_form_target' => 1, 'shorts_target' => 2],
    'durations' => ['long' => 480, 'short' => 45],

    'default_niches' => [
        'Technology', 'Artificial Intelligence', 'Education', 'History', 'Documentary',
        'Science', 'Health', 'Business', 'Storytelling', 'Entertainment',
    ],

    'billing' => ['grace_days' => 7, 'invoice_days_before' => 7],

    // Defaults only. The platform_settings key "credit_costs" overrides them.
    'credit_costs' => [
        'research' => 5, 'script' => 10, 'voice' => 10, 'visuals_image' => 4, 'visuals_video' => 25,
        'render' => 10, 'thumbnail' => 5, 'metadata' => 2, 'quality' => 3, 'publish' => 0, 'confirm' => 0,
    ],

    // A running stage with no heartbeat for its timeout plus this margin counts as lost.
    'stale_margin_seconds' => 300,
];
