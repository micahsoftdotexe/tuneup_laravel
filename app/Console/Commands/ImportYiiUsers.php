<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

#[Signature('tuneup:import-users
    {--dry-run : Preview changes without writing}
    {--email-domain=tuneup.local : Domain used to synthesize emails from Yii usernames}
')]
#[Description('Import users, roles, and permissions from the legacy Yii (DbManager RBAC) database.')]
class ImportYiiUsers extends Command
{
    private const YII_ITEM_TYPE_ROLE = 1;

    private const YII_ITEM_TYPE_PERMISSION = 2;

    public function handle(PermissionRegistrar $registrar): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $domain = (string) $this->option('email-domain');

        $yii = DB::connection('yii_source');

        try {
            $yii->getPdo();
        } catch (Throwable $e) {
            $this->error('Could not connect to yii_source: '.$e->getMessage());

            return self::FAILURE;
        }

        $missing = array_filter(
            ['user', 'auth_item', 'auth_item_child', 'auth_assignment'],
            fn (string $table): bool => ! $yii->getSchemaBuilder()->hasTable($table),
        );

        if ($missing !== []) {
            $this->error(sprintf(
                'yii_source (%s) is missing expected Yii tables: %s. Run the Yii migrations against this DB first.',
                $yii->getDatabaseName(),
                implode(', ', $missing),
            ));

            return self::FAILURE;
        }

        $stats = [
            'roles_synced' => 0,
            'permissions_synced' => 0,
            'users_imported' => 0,
            'users_updated' => 0,
        ];
        $ruleTied = [];

        try {
            DB::transaction(function () use ($yii, $domain, $dryRun, &$stats, &$ruleTied): void {
                $ruleTied = $this->syncRolesAndPermissions($yii, $stats);
                $this->importUsers($yii, $domain, $stats);

                if ($dryRun) {
                    throw new DryRunRollback();
                }
            });
        } catch (DryRunRollback) {
            // Expected when --dry-run; the transaction has been rolled back.
        }

        $registrar->forgetCachedPermissions();

        $this->newLine();
        $this->line(sprintf(
            'Roles synced: %d | Permissions synced: %d | Users imported: %d | Users updated: %d',
            $stats['roles_synced'],
            $stats['permissions_synced'],
            $stats['users_imported'],
            $stats['users_updated']
        ));

        if ($ruleTied !== []) {
            $this->warn('Yii permissions tied to rule classes — imported but ownership checks not yet enforced:');
            foreach ($ruleTied as $name => $rule) {
                $this->warn(sprintf('  - %s (Yii rule: %s)', $name, $rule));
            }
            $this->warn('Add the corresponding Laravel Policies in later parts.');
        }

        if ($dryRun) {
            $this->info('Dry run — no changes committed.');
        }

        return self::SUCCESS;
    }

    /**
     * Translate Yii's auth_item / auth_item_child graph into spatie's flat
     * role→permission model. Returns a map of rule-tied permission names for
     * caller-side warnings.
     *
     * @param  array<string, int>  $stats
     * @return array<string, string>
     */
    private function syncRolesAndPermissions(Connection $yii, array &$stats): array
    {
        $items = $yii->table('auth_item')->get();

        $roleNames = [];
        $permissionNames = [];
        $ruleTied = [];

        foreach ($items as $item) {
            $type = (int) $item->type;

            if ($type === self::YII_ITEM_TYPE_ROLE) {
                Role::findOrCreate($item->name);
                $roleNames[] = $item->name;
                $stats['roles_synced']++;

                continue;
            }

            if ($type === self::YII_ITEM_TYPE_PERMISSION) {
                Permission::findOrCreate($item->name);
                $permissionNames[] = $item->name;
                $stats['permissions_synced']++;

                if (! empty($item->rule_name)) {
                    $ruleTied[$item->name] = $item->rule_name;
                }
            }
        }

        $children = $yii->table('auth_item_child')->get()->groupBy('parent');

        foreach ($roleNames as $roleName) {
            $flattened = $this->flattenPermissions(
                $roleName,
                $children,
                $permissionNames,
                $roleNames,
            );

            Role::findByName($roleName)->syncPermissions($flattened);
        }

        return $ruleTied;
    }

    /**
     * Recursively resolve a role's permission closure, following role→role edges
     * and de-duplicating by permission name.
     *
     * @param  Collection<string, Collection<int, object>>  $childrenByParent
     * @param  array<int, string>  $permissionNames
     * @param  array<int, string>  $roleNames
     * @param  array<string, true>  $visited
     * @return array<int, string>
     */
    private function flattenPermissions(
        string $roleName,
        Collection $childrenByParent,
        array $permissionNames,
        array $roleNames,
        array $visited = [],
    ): array {
        if (isset($visited[$roleName])) {
            return [];
        }
        $visited[$roleName] = true;

        $permissions = [];

        /** @var Collection<int, object> $edges */
        $edges = $childrenByParent->get($roleName, collect());

        foreach ($edges as $edge) {
            $child = $edge->child;

            if (in_array($child, $permissionNames, true)) {
                $permissions[] = $child;

                continue;
            }

            if (in_array($child, $roleNames, true)) {
                $permissions = array_merge(
                    $permissions,
                    $this->flattenPermissions($child, $childrenByParent, $permissionNames, $roleNames, $visited),
                );
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function importUsers(Connection $yii, string $domain, array &$stats): void
    {
        $yiiUsers = $yii->table('user')->get();

        /** @var Collection<int, Collection<int, object>> $assignmentsByUser */
        $assignmentsByUser = $yii->table('auth_assignment')->get()->groupBy('user_id');

        $domain = ltrim($domain, '@');

        foreach ($yiiUsers as $yiiUser) {
            $userId = $this->upsertUser($yiiUser, $domain, $stats);

            $roles = $assignmentsByUser
                ->get($yiiUser->id, collect())
                ->pluck('item_name')
                ->all();

            User::find($userId)?->syncRoles($roles);
        }
    }

    /**
     * Write the user row via the query builder to bypass the `hashed` password
     * cast — Yii's bcrypt hashes (cost 13 by default) fail Laravel's
     * verifyConfiguration if BCRYPT_ROUNDS is lower. Hash::check still verifies
     * them correctly at login time regardless of cost mismatch.
     *
     * @param  array<string, int>  $stats
     */
    private function upsertUser(object $yiiUser, string $domain, array &$stats): int
    {
        $now = now();
        $fullName = trim(($yiiUser->first_name ?? '').' '.($yiiUser->last_name ?? ''));
        $email = strtolower($yiiUser->username.'@'.$domain);

        $existing = DB::table('users')->where('username', $yiiUser->username)->first();

        $payload = [
            'name' => $fullName !== '' ? $fullName : $yiiUser->username,
            'first_name' => $yiiUser->first_name,
            'last_name' => $yiiUser->last_name,
            'email' => $email,
            'password' => $yiiUser->password,
            'status' => (int) $yiiUser->status,
            'updated_at' => $now,
        ];

        if ($existing) {
            DB::table('users')->where('id', $existing->id)->update($payload);
            $stats['users_updated']++;

            return (int) $existing->id;
        }

        $payload['username'] = $yiiUser->username;
        $payload['email_verified_at'] = $now;
        $payload['created_at'] = $now;

        $userId = DB::table('users')->insertGetId($payload);

        if ($userId === 0) {
            throw new RuntimeException("Failed to insert Yii user '{$yiiUser->username}'.");
        }

        $stats['users_imported']++;

        return (int) $userId;
    }
}

final class DryRunRollback extends RuntimeException
{
}
