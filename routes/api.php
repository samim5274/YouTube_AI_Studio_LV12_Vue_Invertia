<?php

use App\Http\Controllers\Api\V1Controller;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['api-token', 'throttle:tenant-api'])->group(function (): void {
    Route::get('channels', [V1Controller::class, 'channels'])->middleware('token-scope:channels:read');
    Route::get('projects', [V1Controller::class, 'projects'])->middleware('token-scope:content:read');
    Route::get('projects/{project}', [V1Controller::class, 'project'])->middleware('token-scope:content:read');
    Route::get('usage', [V1Controller::class, 'usage'])->middleware('token-scope:account:read');
});
