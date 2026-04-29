<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config()->set('database.connections.yii_source', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]);

    DB::purge('yii_source');

    $yii = DB::connection('yii_source');

    $yii->statement('CREATE TABLE user (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL,
        first_name TEXT,
        last_name TEXT,
        password TEXT NOT NULL,
        auth_key TEXT,
        status INTEGER DEFAULT 1
    )');

    $yii->statement('CREATE TABLE auth_item (
        name TEXT PRIMARY KEY,
        type INTEGER NOT NULL,
        description TEXT,
        rule_name TEXT,
        data TEXT,
        created_at INTEGER,
        updated_at INTEGER
    )');

    $yii->statement('CREATE TABLE auth_item_child (
        parent TEXT NOT NULL,
        child TEXT NOT NULL,
        PRIMARY KEY (parent, child)
    )');

    $yii->statement('CREATE TABLE auth_assignment (
        item_name TEXT NOT NULL,
        user_id TEXT NOT NULL,
        created_at INTEGER
    )');

    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function seedYiiRbac(): void
{
    $yii = DB::connection('yii_source');

    $yii->table('auth_item')->insert([
        ['name' => 'viewOrder', 'type' => 2, 'description' => 'View Order', 'rule_name' => null],
        ['name' => 'createOrder', 'type' => 2, 'description' => 'Create Order', 'rule_name' => null],
        ['name' => 'deleteOrder', 'type' => 2, 'description' => 'Delete Order', 'rule_name' => null],
        ['name' => 'editOwnNote', 'type' => 2, 'description' => 'Edit Own Note', 'rule_name' => 'NoteAuthorRule'],
        ['name' => 'employee', 'type' => 1, 'description' => 'Employee', 'rule_name' => null],
        ['name' => 'shopManager', 'type' => 1, 'description' => 'Shop Manager', 'rule_name' => null],
        ['name' => 'admin', 'type' => 1, 'description' => 'Admin', 'rule_name' => null],
    ]);

    $yii->table('auth_item_child')->insert([
        ['parent' => 'employee', 'child' => 'viewOrder'],
        ['parent' => 'employee', 'child' => 'editOwnNote'],
        ['parent' => 'shopManager', 'child' => 'employee'],
        ['parent' => 'shopManager', 'child' => 'createOrder'],
        ['parent' => 'admin', 'child' => 'shopManager'],
        ['parent' => 'admin', 'child' => 'deleteOrder'],
    ]);
}

function seedYiiUser(string $username, string $rawPassword, string $role, int $status = 1, ?int $id = null): int
{
    $yii = DB::connection('yii_source');

    $attrs = [
        'username' => $username,
        'first_name' => ucfirst($username),
        'last_name' => 'User',
        'password' => password_hash($rawPassword, PASSWORD_BCRYPT, ['cost' => 13]),
        'auth_key' => 'ak-'.$username,
        'status' => $status,
    ];

    if ($id !== null) {
        $attrs['id'] = $id;
    }

    $insertedId = $yii->table('user')->insertGetId($attrs);

    $yii->table('auth_assignment')->insert([
        'item_name' => $role,
        'user_id' => (string) $insertedId,
    ]);

    return $insertedId;
}

it('syncs roles and permissions from the Yii DB, flattening inheritance', function (): void {
    seedYiiRbac();

    Artisan::call('tuneup:import', ['--users-only' => true]);

    expect(Role::count())->toBe(3)
        ->and(Permission::count())->toBe(4);

    $admin = Role::findByName('admin');
    expect($admin->permissions->pluck('name')->sort()->values()->all())
        ->toEqual(['createOrder', 'deleteOrder', 'editOwnNote', 'viewOrder']);

    $shopManager = Role::findByName('shopManager');
    expect($shopManager->permissions->pluck('name')->sort()->values()->all())
        ->toEqual(['createOrder', 'editOwnNote', 'viewOrder']);

    $employee = Role::findByName('employee');
    expect($employee->permissions->pluck('name')->sort()->values()->all())
        ->toEqual(['editOwnNote', 'viewOrder']);
});

it('imports users with synthesized emails and copies bcrypt hashes verbatim', function (): void {
    seedYiiRbac();
    seedYiiUser('admin', 'admin', 'admin');

    Artisan::call('tuneup:import', ['--users-only' => true]);

    $user = User::where('username', 'admin')->first();

    expect($user)->not->toBeNull()
        ->and($user->email)->toBe('admin@tuneup.local')
        ->and($user->first_name)->toBe('Admin')
        ->and($user->last_name)->toBe('User')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('admin', $user->password))->toBeTrue();
});

it('assigns roles from auth_assignment', function (): void {
    seedYiiRbac();
    seedYiiUser('demo', 'demo', 'employee');
    seedYiiUser('admin', 'admin', 'admin');

    Artisan::call('tuneup:import', ['--users-only' => true]);

    $demo = User::firstWhere('username', 'demo');
    $admin = User::firstWhere('username', 'admin');

    expect($demo->hasRole('employee'))->toBeTrue()
        ->and($demo->can('viewOrder'))->toBeTrue()
        ->and($demo->can('deleteOrder'))->toBeFalse()
        ->and($admin->hasRole('admin'))->toBeTrue()
        ->and($admin->can('deleteOrder'))->toBeTrue();
});

it('warns on rule-tied permissions', function (): void {
    seedYiiRbac();

    $exit = Artisan::call('tuneup:import', ['--users-only' => true]);
    $output = Artisan::output();

    expect($exit)->toBe(0)
        ->and($output)->toContain('editOwnNote')
        ->and($output)->toContain('NoteAuthorRule');
});

it('is idempotent when re-run against the same Yii data', function (): void {
    seedYiiRbac();
    seedYiiUser('admin', 'admin', 'admin');

    Artisan::call('tuneup:import', ['--users-only' => true]);
    Artisan::call('tuneup:import', ['--users-only' => true]);

    expect(User::where('username', 'admin')->count())->toBe(1)
        ->and(DB::table('yii_imports')->where('entity', 'user')->count())->toBe(1)
        ->and(Role::count())->toBe(3)
        ->and(Permission::count())->toBe(4)
        ->and(DB::table('model_has_roles')->count())->toBe(1);
});

it('respects --dry-run by rolling back all writes', function (): void {
    seedYiiRbac();
    seedYiiUser('admin', 'admin', 'admin');

    Artisan::call('tuneup:import', ['--users-only' => true, '--dry-run' => true]);

    expect(User::count())->toBe(0)
        ->and(Role::count())->toBe(0)
        ->and(Permission::count())->toBe(0);
});

it('allows an imported user to log in via Fortify', function (): void {
    seedYiiRbac();
    seedYiiUser('admin', 'admin', 'admin');

    Artisan::call('tuneup:import', ['--users-only' => true]);

    $response = $this->post('/login', [
        'email' => 'admin@tuneup.local',
        'password' => 'admin',
    ]);

    $response->assertRedirect('/dashboard');
    $this->assertAuthenticated();
});
