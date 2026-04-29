<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    DB::table('yii_imports')->insert([
        ['entity' => 'user', 'yii_id' => 1, 'laravel_id' => 1, 'created_at' => now()],
        ['entity' => 'customer', 'yii_id' => 1, 'laravel_id' => 1, 'created_at' => now()],
    ]);
});

it('truncates yii_imports without dropping the table', function (): void {
    Artisan::call('tuneup:finalize', ['--force' => true]);

    expect(Schema::hasTable('yii_imports'))->toBeTrue()
        ->and(DB::table('yii_imports')->count())->toBe(0);
});

it('drops the yii_imports table when --drop is set', function (): void {
    Artisan::call('tuneup:finalize', ['--force' => true, '--drop' => true]);

    expect(Schema::hasTable('yii_imports'))->toBeFalse();
});

it('exits cleanly when the table is already gone', function (): void {
    Schema::drop('yii_imports');

    $exit = Artisan::call('tuneup:finalize', ['--force' => true]);

    expect($exit)->toBe(0);
});
