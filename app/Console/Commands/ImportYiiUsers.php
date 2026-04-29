<?php

namespace App\Console\Commands;

use App\Enums\OrderStage;
use App\Models\User;
use App\Support\YiiImportMap;
use Carbon\Carbon;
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

#[Signature('tuneup:import
    {--dry-run : Preview changes without writing}
    {--email-domain=tuneup.local : Domain used to synthesize emails from Yii usernames}
    {--users-only : Import only users + RBAC, skip shop data}
    {--shop-only : Import only shop data, skip users + RBAC}
')]
#[Description('Import users, RBAC, and shop data from the legacy Yii database.')]
class ImportYiiUsers extends Command
{
    private const YII_ITEM_TYPE_ROLE = 1;

    private const YII_ITEM_TYPE_PERMISSION = 2;

    public function handle(PermissionRegistrar $registrar, YiiImportMap $map): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $domain = (string) $this->option('email-domain');
        $usersOnly = (bool) $this->option('users-only');
        $shopOnly = (bool) $this->option('shop-only');

        if ($usersOnly && $shopOnly) {
            $this->error('--users-only and --shop-only are mutually exclusive.');

            return self::FAILURE;
        }

        $yii = DB::connection('yii_source');

        try {
            $yii->getPdo();
        } catch (Throwable $e) {
            $this->error('Could not connect to yii_source: '.$e->getMessage());

            return self::FAILURE;
        }

        $required = [];
        if (! $shopOnly) {
            $required = array_merge($required, ['user', 'auth_item', 'auth_item_child', 'auth_assignment']);
        }
        if (! $usersOnly) {
            $required = array_merge($required, ['customer', 'automobile', 'owns', 'order', 'note', 'labor', 'part', 'quantity_type']);
        }

        $missing = array_filter(
            $required,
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
            'quantity_types_imported' => 0,
            'quantity_types_updated' => 0,
            'customers_imported' => 0,
            'customers_updated' => 0,
            'automobiles_imported' => 0,
            'automobiles_updated' => 0,
            'ownership_pairs' => 0,
            'orders_imported' => 0,
            'orders_updated' => 0,
            'parts_imported' => 0,
            'parts_updated' => 0,
            'labors_imported' => 0,
            'labors_updated' => 0,
            'notes_imported' => 0,
            'notes_updated' => 0,
            'rows_skipped' => 0,
        ];
        $ruleTied = [];

        try {
            DB::transaction(function () use ($yii, $domain, $dryRun, $usersOnly, $shopOnly, $map, &$stats, &$ruleTied): void {
                if (! $shopOnly) {
                    $ruleTied = $this->syncRolesAndPermissions($yii, $stats);
                    $this->importUsers($yii, $domain, $map, $stats);
                }

                if (! $usersOnly) {
                    $this->importQuantityTypes($yii, $map, $stats);
                    $this->importCustomers($yii, $map, $stats);
                    $this->importAutomobiles($yii, $map, $stats);
                    $this->importOwnership($yii, $map, $stats);
                    $this->importOrders($yii, $map, $stats);
                    $this->importParts($yii, $map, $stats);
                    $this->importLabors($yii, $map, $stats);
                    $this->importNotes($yii, $map, $stats);
                }

                if ($dryRun) {
                    throw new DryRunRollback;
                }
            });
        } catch (DryRunRollback) {
            // Expected when --dry-run; the transaction has been rolled back.
        }

        $registrar->forgetCachedPermissions();

        $this->newLine();
        if (! $shopOnly) {
            $this->line(sprintf(
                'Roles synced: %d | Permissions synced: %d | Users imported: %d | Users updated: %d',
                $stats['roles_synced'],
                $stats['permissions_synced'],
                $stats['users_imported'],
                $stats['users_updated']
            ));
        }
        if (! $usersOnly) {
            $this->line(sprintf(
                'QuantityTypes: +%d/~%d | Customers: +%d/~%d | Automobiles: +%d/~%d | Ownership pairs: %d',
                $stats['quantity_types_imported'],
                $stats['quantity_types_updated'],
                $stats['customers_imported'],
                $stats['customers_updated'],
                $stats['automobiles_imported'],
                $stats['automobiles_updated'],
                $stats['ownership_pairs'],
            ));
            $this->line(sprintf(
                'Orders: +%d/~%d | Parts: +%d/~%d | Labors: +%d/~%d | Notes: +%d/~%d | Skipped: %d',
                $stats['orders_imported'],
                $stats['orders_updated'],
                $stats['parts_imported'],
                $stats['parts_updated'],
                $stats['labors_imported'],
                $stats['labors_updated'],
                $stats['notes_imported'],
                $stats['notes_updated'],
                $stats['rows_skipped'],
            ));
        }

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
    private function importUsers(Connection $yii, string $domain, YiiImportMap $map, array &$stats): void
    {
        $yiiUsers = $yii->table('user')->get();

        /** @var Collection<int, Collection<int, object>> $assignmentsByUser */
        $assignmentsByUser = $yii->table('auth_assignment')->get()->groupBy('user_id');

        $domain = ltrim($domain, '@');

        foreach ($yiiUsers as $yiiUser) {
            $userId = $this->upsertUser($yiiUser, $domain, $stats);

            $map->record(YiiImportMap::ENTITY_USER, (int) $yiiUser->id, $userId);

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

    /**
     * @param  array<string, int>  $stats
     */
    private function importQuantityTypes(Connection $yii, YiiImportMap $map, array &$stats): void
    {
        $rows = $yii->table('quantity_type')->get();

        foreach ($rows as $row) {
            $existingId = $map->lookup(YiiImportMap::ENTITY_QUANTITY_TYPE, (int) $row->id);
            $payload = [
                'description' => $row->description,
                'updated_at' => now(),
            ];

            if ($existingId !== null) {
                DB::table('quantity_types')->where('id', $existingId)->update($payload);
                $stats['quantity_types_updated']++;

                continue;
            }

            // Reuse a seeded row if its description matches; otherwise create.
            $matched = DB::table('quantity_types')->where('description', $row->description)->first();
            $id = $matched
                ? (int) $matched->id
                : (int) DB::table('quantity_types')->insertGetId($payload + ['created_at' => now()]);

            $map->record(YiiImportMap::ENTITY_QUANTITY_TYPE, (int) $row->id, $id);
            $matched ? $stats['quantity_types_updated']++ : $stats['quantity_types_imported']++;
        }
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function importCustomers(Connection $yii, YiiImportMap $map, array &$stats): void
    {
        $rows = $yii->table('customer')->get();

        foreach ($rows as $row) {
            $payload = [
                'first_name' => $row->first_name,
                'last_name' => $row->last_name,
                'street_address' => $row->street_address ?? null,
                'city' => $row->city ?? null,
                'state' => $row->state ?? null,
                'zip' => $row->zip ?? null,
                'phone_number_1' => $row->phone_number_1 ?? null,
                'phone_number_2' => $row->phone_number_2 ?? null,
                'updated_at' => now(),
            ];

            $existingId = $map->lookup(YiiImportMap::ENTITY_CUSTOMER, (int) $row->id);

            if ($existingId !== null) {
                DB::table('customers')->where('id', $existingId)->update($payload);
                $stats['customers_updated']++;

                continue;
            }

            $id = (int) DB::table('customers')->insertGetId($payload + ['created_at' => now()]);
            $map->record(YiiImportMap::ENTITY_CUSTOMER, (int) $row->id, $id);
            $stats['customers_imported']++;
        }
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function importAutomobiles(Connection $yii, YiiImportMap $map, array &$stats): void
    {
        $rows = $yii->table('automobile')->get();

        foreach ($rows as $row) {
            $payload = [
                'vin' => $row->vin,
                'make' => $row->make,
                'model' => $row->model,
                'year' => (int) $row->year,
                'motor_number' => isset($row->motor_number) ? (string) $row->motor_number : null,
                'updated_at' => now(),
            ];

            $existingId = $map->lookup(YiiImportMap::ENTITY_AUTOMOBILE, (int) $row->id);

            if ($existingId !== null) {
                DB::table('automobiles')->where('id', $existingId)->update($payload);
                $stats['automobiles_updated']++;

                continue;
            }

            $matched = DB::table('automobiles')->where('vin', $row->vin)->first();
            $id = $matched
                ? (int) $matched->id
                : (int) DB::table('automobiles')->insertGetId($payload + ['created_at' => now()]);

            $map->record(YiiImportMap::ENTITY_AUTOMOBILE, (int) $row->id, $id);
            $matched ? $stats['automobiles_updated']++ : $stats['automobiles_imported']++;
        }
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function importOwnership(Connection $yii, YiiImportMap $map, array &$stats): void
    {
        $rows = $yii->table('owns')->get();

        DB::table('customer_automobile')->delete();

        foreach ($rows as $row) {
            $customerId = $map->lookup(YiiImportMap::ENTITY_CUSTOMER, (int) $row->customer_id);
            $automobileId = $map->lookup(YiiImportMap::ENTITY_AUTOMOBILE, (int) $row->automobile_id);

            if ($customerId === null || $automobileId === null) {
                $this->warn(sprintf(
                    'owns: skipping (customer_id=%d, automobile_id=%d) — parent not imported.',
                    $row->customer_id,
                    $row->automobile_id,
                ));
                $stats['rows_skipped']++;

                continue;
            }

            DB::table('customer_automobile')->insertOrIgnore([
                'customer_id' => $customerId,
                'automobile_id' => $automobileId,
            ]);
            $stats['ownership_pairs']++;
        }
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function importOrders(Connection $yii, YiiImportMap $map, array &$stats): void
    {
        $rows = $yii->table('order')->get();

        foreach ($rows as $row) {
            $customerId = $map->lookup(YiiImportMap::ENTITY_CUSTOMER, (int) $row->customer_id);
            $automobileId = $map->lookup(YiiImportMap::ENTITY_AUTOMOBILE, (int) $row->automobile_id);

            if ($customerId === null || $automobileId === null) {
                $this->warn(sprintf('order #%d skipped — customer or automobile not imported.', $row->id));
                $stats['rows_skipped']++;

                continue;
            }

            $stage = OrderStage::tryFrom((int) $row->stage) ?? OrderStage::Created;

            $payload = [
                'customer_id' => $customerId,
                'automobile_id' => $automobileId,
                'odometer_reading' => (int) ($row->odometer_reading ?? 0),
                'stage' => $stage->value,
                'date' => $row->date ? Carbon::parse($row->date)->toDateString() : now()->toDateString(),
                'tax_rate' => $row->tax !== null ? (float) $row->tax : 0,
                'amount_paid' => $row->amount_paid !== null ? (float) $row->amount_paid : 0,
                'paid_in_full' => (bool) ($row->paid_in_full ?? false),
                'updated_at' => now(),
            ];

            $existingId = $map->lookup(YiiImportMap::ENTITY_ORDER, (int) $row->id);

            if ($existingId !== null) {
                DB::table('orders')->where('id', $existingId)->update($payload);
                $stats['orders_updated']++;

                continue;
            }

            $id = (int) DB::table('orders')->insertGetId($payload + ['created_at' => now()]);
            $map->record(YiiImportMap::ENTITY_ORDER, (int) $row->id, $id);
            $stats['orders_imported']++;
        }
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function importParts(Connection $yii, YiiImportMap $map, array &$stats): void
    {
        $rows = $yii->table('part')->get();

        foreach ($rows as $row) {
            $orderId = $map->lookup(YiiImportMap::ENTITY_ORDER, (int) $row->order_id);
            $quantityTypeId = $map->lookup(YiiImportMap::ENTITY_QUANTITY_TYPE, (int) $row->quantity_type_id);

            if ($orderId === null || $quantityTypeId === null) {
                $this->warn(sprintf('part #%d skipped — order or quantity_type not imported.', $row->id));
                $stats['rows_skipped']++;

                continue;
            }

            $payload = [
                'order_id' => $orderId,
                'quantity_type_id' => $quantityTypeId,
                'price' => (float) $row->price,
                'margin' => (float) $row->margin,
                'quantity' => (float) $row->quantity,
                'description' => $row->description,
                'part_number' => $row->part_number,
                'updated_at' => now(),
            ];

            $existingId = $map->lookup(YiiImportMap::ENTITY_PART, (int) $row->id);

            if ($existingId !== null) {
                DB::table('parts')->where('id', $existingId)->update($payload);
                $stats['parts_updated']++;

                continue;
            }

            $id = (int) DB::table('parts')->insertGetId($payload + ['created_at' => now()]);
            $map->record(YiiImportMap::ENTITY_PART, (int) $row->id, $id);
            $stats['parts_imported']++;
        }
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function importLabors(Connection $yii, YiiImportMap $map, array &$stats): void
    {
        $rows = $yii->table('labor')->get();

        foreach ($rows as $row) {
            $orderId = $map->lookup(YiiImportMap::ENTITY_ORDER, (int) $row->order_id);

            if ($orderId === null) {
                $this->warn(sprintf('labor #%d skipped — order not imported.', $row->id));
                $stats['rows_skipped']++;

                continue;
            }

            $payload = [
                'order_id' => $orderId,
                'description' => $row->description,
                'notes' => $row->notes ?? null,
                'price' => (float) $row->price,
                'updated_at' => now(),
            ];

            $existingId = $map->lookup(YiiImportMap::ENTITY_LABOR, (int) $row->id);

            if ($existingId !== null) {
                DB::table('labors')->where('id', $existingId)->update($payload);
                $stats['labors_updated']++;

                continue;
            }

            $id = (int) DB::table('labors')->insertGetId($payload + ['created_at' => now()]);
            $map->record(YiiImportMap::ENTITY_LABOR, (int) $row->id, $id);
            $stats['labors_imported']++;
        }
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function importNotes(Connection $yii, YiiImportMap $map, array &$stats): void
    {
        $rows = $yii->table('note')->get();

        foreach ($rows as $row) {
            $orderId = $map->lookup(YiiImportMap::ENTITY_ORDER, (int) $row->order_id);

            if ($orderId === null) {
                $this->warn(sprintf('note #%d skipped — order not imported.', $row->id));
                $stats['rows_skipped']++;

                continue;
            }

            $createdBy = $row->created_by !== null
                ? $map->lookup(YiiImportMap::ENTITY_USER, (int) $row->created_by)
                : null;

            $payload = [
                'order_id' => $orderId,
                'created_by' => $createdBy,
                'text' => $row->text ?? null,
                'updated_at' => now(),
            ];

            $existingId = $map->lookup(YiiImportMap::ENTITY_NOTE, (int) $row->id);

            if ($existingId !== null) {
                DB::table('notes')->where('id', $existingId)->update($payload);
                $stats['notes_updated']++;

                continue;
            }

            $id = (int) DB::table('notes')->insertGetId($payload + ['created_at' => now()]);
            $map->record(YiiImportMap::ENTITY_NOTE, (int) $row->id, $id);
            $stats['notes_imported']++;
        }
    }
}

final class DryRunRollback extends RuntimeException {}
