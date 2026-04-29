<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('yii_imports', function (Blueprint $table): void {
            $table->id();
            $table->string('entity');
            $table->unsignedInteger('yii_id');
            $table->unsignedBigInteger('laravel_id');
            $table->timestamp('created_at')->nullable();

            $table->unique(['entity', 'yii_id']);
            $table->index(['entity', 'laravel_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('yii_imports');
    }
};
