<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;

class PromoteSuperAdmin extends Command
{
    protected $signature = 'admin:promote {email} {--revoke : Remove Super Admin access instead}';

    protected $description = 'Grant or revoke Super Admin access. There is no web page for this on purpose.';

    public function handle(AuditLogger $audit): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();
        if ($user === null) {
            $this->error('No user has that email address.');

            return self::FAILURE;
        }
        $grant = ! $this->option('revoke');
        $user->forceFill(['is_super_admin' => $grant])->save();
        $audit->record($grant ? 'admin.granted' : 'admin.revoked', 'user', $user->id, actor: 'console');
        $this->info($user->email.($grant ? ' is now a Super Admin.' : ' is no longer a Super Admin.'));

        return self::SUCCESS;
    }
}
