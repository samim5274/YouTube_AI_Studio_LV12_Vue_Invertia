<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Base for platform-level and identity records, which carry no tenant scope. */
abstract class PlatformModel extends Model
{
    use HasFactory;
    use HasUuids;

    protected $guarded = ['id'];
}
