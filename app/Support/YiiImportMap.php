<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class YiiImportMap
{
    public const ENTITY_USER = 'user';

    public const ENTITY_CUSTOMER = 'customer';

    public const ENTITY_AUTOMOBILE = 'automobile';

    public const ENTITY_QUANTITY_TYPE = 'quantity_type';

    public const ENTITY_ORDER = 'order';

    public const ENTITY_PART = 'part';

    public const ENTITY_LABOR = 'labor';

    public const ENTITY_NOTE = 'note';

    public function record(string $entity, int $yiiId, int $laravelId): void
    {
        DB::table('yii_imports')->updateOrInsert(
            ['entity' => $entity, 'yii_id' => $yiiId],
            ['laravel_id' => $laravelId, 'created_at' => now()],
        );
    }

    public function lookup(string $entity, int $yiiId): ?int
    {
        $row = DB::table('yii_imports')
            ->where('entity', $entity)
            ->where('yii_id', $yiiId)
            ->first();

        return $row ? (int) $row->laravel_id : null;
    }

    /**
     * @return array<int, int> [yiiId => laravelId]
     */
    public function forEntity(string $entity): array
    {
        return DB::table('yii_imports')
            ->where('entity', $entity)
            ->pluck('laravel_id', 'yii_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
