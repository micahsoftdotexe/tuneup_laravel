<?php

use App\Enums\OrderStage;
use App\Models\Automobile;
use App\Models\Customer;
use App\Models\Labor;
use App\Models\Note;
use App\Models\Order;
use App\Models\Part;
use App\Models\QuantityType;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config()->set('database.connections.yii_source', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]);

    DB::purge('yii_source');

    $yii = DB::connection('yii_source');

    // RBAC + user tables (so `tuneup:import` without flags works end-to-end).
    $yii->statement('CREATE TABLE user (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL,
        first_name TEXT,
        last_name TEXT,
        password TEXT NOT NULL,
        auth_key TEXT,
        status INTEGER DEFAULT 1
    )');
    $yii->statement('CREATE TABLE auth_item (name TEXT PRIMARY KEY, type INTEGER NOT NULL, description TEXT, rule_name TEXT, data TEXT, created_at INTEGER, updated_at INTEGER)');
    $yii->statement('CREATE TABLE auth_item_child (parent TEXT NOT NULL, child TEXT NOT NULL, PRIMARY KEY (parent, child))');
    $yii->statement('CREATE TABLE auth_assignment (item_name TEXT NOT NULL, user_id TEXT NOT NULL, created_at INTEGER)');

    // Shop tables (Yii column shapes).
    $yii->statement('CREATE TABLE customer (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        first_name TEXT, last_name TEXT,
        street_address TEXT, city TEXT, state TEXT, zip TEXT,
        phone_number_1 TEXT, phone_number_2 TEXT
    )');
    $yii->statement('CREATE TABLE automobile (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        vin TEXT NOT NULL, make TEXT NOT NULL, model TEXT NOT NULL,
        year TEXT NOT NULL, motor_number REAL NOT NULL
    )');
    $yii->statement('CREATE TABLE owns (customer_id INTEGER NOT NULL, automobile_id INTEGER NOT NULL)');
    $yii->statement('CREATE TABLE quantity_type (id INTEGER PRIMARY KEY AUTOINCREMENT, description TEXT NOT NULL)');
    $yii->statement('CREATE TABLE "order" (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        customer_id INTEGER NOT NULL, automobile_id INTEGER NOT NULL,
        odometer_reading INTEGER NOT NULL, stage INTEGER NOT NULL,
        date TEXT, tax REAL, amount_paid REAL, paid_in_full INTEGER
    )');
    $yii->statement('CREATE TABLE part (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id INTEGER, quantity_type_id INTEGER,
        price REAL, margin REAL, quantity REAL,
        description TEXT, part_number TEXT
    )');
    $yii->statement('CREATE TABLE labor (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id INTEGER, description TEXT NOT NULL, notes TEXT, price REAL NOT NULL
    )');
    $yii->statement('CREATE TABLE note (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id INTEGER NOT NULL, created_by INTEGER, text TEXT
    )');
});

function seedShop(): void
{
    $yii = DB::connection('yii_source');

    $yii->table('auth_item')->insert([
        ['name' => 'createOrder', 'type' => 2, 'description' => 'Create Order', 'rule_name' => null],
        ['name' => 'admin', 'type' => 1, 'description' => 'Admin', 'rule_name' => null],
    ]);
    $yii->table('auth_item_child')->insert([['parent' => 'admin', 'child' => 'createOrder']]);

    $yii->table('user')->insert([
        'id' => 7,
        'username' => 'tech',
        'first_name' => 'Tech',
        'last_name' => 'McWrench',
        'password' => password_hash('secret', PASSWORD_BCRYPT, ['cost' => 4]),
        'auth_key' => 'k',
        'status' => 1,
    ]);
    $yii->table('auth_assignment')->insert(['item_name' => 'admin', 'user_id' => '7']);

    $yii->table('quantity_type')->insert([
        ['id' => 1, 'description' => 'Gallon'],
        ['id' => 2, 'description' => 'Each'],
    ]);
    $yii->table('customer')->insert([
        'id' => 11, 'first_name' => 'Jane', 'last_name' => 'Doe',
        'street_address' => '1 Main', 'city' => 'Austin', 'state' => 'TX', 'zip' => '73301',
        'phone_number_1' => '5125550100', 'phone_number_2' => null,
    ]);
    $yii->table('automobile')->insert([
        'id' => 22, 'vin' => 'YY'.str_repeat('1', 15), 'make' => 'Ford', 'model' => 'F150', 'year' => '2018', 'motor_number' => 123.45,
    ]);
    $yii->table('owns')->insert(['customer_id' => 11, 'automobile_id' => 22]);
    $yii->table('order')->insert([
        'id' => 33, 'customer_id' => 11, 'automobile_id' => 22,
        'odometer_reading' => 50000, 'stage' => 2, 'date' => '2024-06-01',
        'tax' => 0.0825, 'amount_paid' => 0, 'paid_in_full' => 0,
    ]);
    $yii->table('part')->insert([
        'id' => 44, 'order_id' => 33, 'quantity_type_id' => 1,
        'price' => 50, 'margin' => 20, 'quantity' => 2,
        'description' => 'Oil', 'part_number' => 'OIL-1',
    ]);
    $yii->table('labor')->insert([
        'id' => 55, 'order_id' => 33, 'description' => 'Oil change', 'notes' => null, 'price' => 80,
    ]);
    $yii->table('note')->insert([
        'id' => 66, 'order_id' => 33, 'created_by' => 7, 'text' => 'Customer waited.',
    ]);
}

it('imports the full shop graph and resolves cross-table references', function (): void {
    seedShop();

    $exit = Artisan::call('tuneup:import');

    expect($exit)->toBe(0)
        ->and(QuantityType::count())->toBe(2)
        ->and(Customer::count())->toBe(1)
        ->and(Automobile::count())->toBe(1)
        ->and(Order::count())->toBe(1)
        ->and(Part::count())->toBe(1)
        ->and(Labor::count())->toBe(1)
        ->and(Note::count())->toBe(1);

    $order = Order::first();
    expect($order->stage)->toBe(OrderStage::InProgress)
        ->and((float) $order->tax_rate)->toBe(0.0825)
        ->and($order->date->toDateString())->toBe('2024-06-01');

    $customer = Customer::first();
    expect($customer->automobiles)->toHaveCount(1);

    $note = Note::first();
    $tech = User::firstWhere('username', 'tech');
    expect($note->created_by)->toBe($tech->id);
});

it('records every imported row in yii_imports', function (): void {
    seedShop();

    Artisan::call('tuneup:import');

    expect(DB::table('yii_imports')->where('entity', 'user')->count())->toBe(1)
        ->and(DB::table('yii_imports')->where('entity', 'customer')->count())->toBe(1)
        ->and(DB::table('yii_imports')->where('entity', 'automobile')->count())->toBe(1)
        ->and(DB::table('yii_imports')->where('entity', 'order')->count())->toBe(1)
        ->and(DB::table('yii_imports')->where('entity', 'part')->count())->toBe(1)
        ->and(DB::table('yii_imports')->where('entity', 'labor')->count())->toBe(1)
        ->and(DB::table('yii_imports')->where('entity', 'note')->count())->toBe(1)
        ->and(DB::table('yii_imports')->where(['entity' => 'order', 'yii_id' => 33])->value('laravel_id'))
        ->toBe(Order::first()->id);
});

it('is idempotent on a second run', function (): void {
    seedShop();

    Artisan::call('tuneup:import');
    Artisan::call('tuneup:import');

    expect(Customer::count())->toBe(1)
        ->and(Order::count())->toBe(1)
        ->and(Part::count())->toBe(1)
        ->and(DB::table('yii_imports')->count())->toBe(9); // user+2 qty_types+customer+auto+order+part+labor+note
});

it('rolls back shop writes on --dry-run', function (): void {
    seedShop();

    Artisan::call('tuneup:import', ['--dry-run' => true]);

    expect(Customer::count())->toBe(0)
        ->and(Order::count())->toBe(0)
        ->and(DB::table('yii_imports')->count())->toBe(0);
});

it('--shop-only skips users and RBAC but still imports shop data', function (): void {
    seedShop();

    Artisan::call('tuneup:import', ['--shop-only' => true]);

    expect(User::count())->toBe(0)
        ->and(Customer::count())->toBe(1);

    $note = Note::first();
    // user wasn't imported, so created_by stays null.
    expect($note->created_by)->toBeNull();
});

it('rejects mutually exclusive --users-only and --shop-only', function (): void {
    $exit = Artisan::call('tuneup:import', ['--users-only' => true, '--shop-only' => true]);

    expect($exit)->toBe(1);
});
