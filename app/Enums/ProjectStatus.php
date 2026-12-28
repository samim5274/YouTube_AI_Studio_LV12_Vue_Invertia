<?php

declare(strict_types=1);

namespace App\Enums;

enum ProjectStatus: string
{
    case Draft = 'draft';
    case Processing = 'processing';
    case Paused = 'paused';
    case Ready = 'ready';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Failed = 'failed';
    case Quarantined = 'quarantined';
}
