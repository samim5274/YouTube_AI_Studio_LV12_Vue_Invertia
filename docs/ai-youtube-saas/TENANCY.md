# Tenancy

All workspaces share one database. Each customer row has a `tenant_id`.

## How isolation works

1. **The server picks the workspace.** For web requests it comes from the signed-in user's membership. For MCP and REST it comes from the token. A `tenant_id` sent by a client is ignored.
2. **Queries are scoped.** Models extending `TenantModel` only see the active workspace. A query without an active workspace throws an error; it never returns everything.
3. **The owner cannot change.** `tenant_id` is filled in on creation, cannot be mass assigned and cannot be edited.
4. **The database checks too.** Foreign keys use `(tenant_id, id)`, so MySQL refuses a link to another workspace's row.
5. **Unknown and foreign look the same.** Both return 404.

The same applies to jobs (`TenantAwareJob` middleware), cache keys (`TenantContext::cacheKey()`) and files (`TenantStorageService` refuses paths outside the workspace).

## Tables without the scope

These are handled by explicit queries, because they are needed before a workspace is known or belong to the platform:

- Identity: `tenants`, `tenant_members`, `tenant_invitations`, `tenant_domains`
- Platform: `users`, `audit_logs`, `login_activities`, `platform_settings`, `subscription_plans`, `ai_providers`, `ai_models`

`tenant_domains` is only a table so far. Custom domains are not implemented.

## Roles

| | Owner | Admin | Editor | Analyst | Viewer |
|---|---|---|---|---|---|
| See content | Yes | Yes | Yes | Yes | Yes |
| Make and publish videos | Yes | Yes | Yes | No | No |
| Analytics | Yes | Yes | Yes | Yes | No |
| Channels, automation, team, billing, keys, MCP | Yes | Yes | No | No | No |

The owner cannot be demoted or removed. The exact list is in `app/Enums/TenantRole.php`.

## Administrators and support

Super Admins see totals and account data, not customer content. A customer can allow support access for 4, 24 or 72 hours. Every view during that time is written to the customer's own activity log.

Super Admins are created only from the command line: `php artisan admin:promote person@example.com`. In production they must also turn on two-step login.

## Adding a table

1. Use `TenantSchema::base()` and `TenantSchema::reference()` in the migration.
2. Extend `TenantModel`.
3. Add its routes to `tests/Feature/Tenancy/IsolationTest.php`. That suite already fails if a table has a `tenant_id` but no scoped model.
