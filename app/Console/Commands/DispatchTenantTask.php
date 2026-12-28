<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\RunTenantTask;
use App\Models\Tenant;
use Illuminate\Console\Command;

class DispatchTenantTask extends Command
{
    protected $signature = 'tenants:run {task : subscription, automation, recover, scheduled-videos or analytics}';

    protected $description = 'Queue a scheduled task for every active workspace';

    public function handle(): int
    {
        $task = (string) $this->argument('task');
        if (! in_array($task, RunTenantTask::TASKS, true)) {
            $this->error('Unknown task: '.$task);

            return self::INVALID;
        }
        Tenant::query()->where('status', 'active')->select('id')->lazyById(200)->each(fn (Tenant $t) => RunTenantTask::dispatch($t->id, $task));

        return self::SUCCESS;
    }
}
