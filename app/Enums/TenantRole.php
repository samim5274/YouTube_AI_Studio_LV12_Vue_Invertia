<?php

declare(strict_types=1);

namespace App\Enums;

enum TenantRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Editor = 'editor';
    case Analyst = 'analyst';
    case Viewer = 'viewer';

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner, self::Admin => Permission::cases(),
            self::Editor => [Permission::ViewWorkspace, Permission::ViewContent, Permission::EditContent, Permission::Publish, Permission::ViewAnalytics],
            self::Analyst => [Permission::ViewWorkspace, Permission::ViewContent, Permission::ViewAnalytics],
            self::Viewer => [Permission::ViewWorkspace, Permission::ViewContent],
        };
    }

    public function can(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** @return list<string> Roles that can be handed out; ownership is not one of them. */
    public static function assignable(): array
    {
        return [self::Admin->value, self::Editor->value, self::Analyst->value, self::Viewer->value];
    }
}
