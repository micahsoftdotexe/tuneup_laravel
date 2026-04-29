<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('first_name', 50);
            $table->string('last_name', 50);
            $table->string('street_address', 256)->nullable();
            $table->string('city', 128)->nullable();
            $table->char('state', 2)->nullable();
            $table->string('zip', 10)->nullable();
            $table->string('phone_number_1', 15)->nullable();
            $table->string('phone_number_2', 15)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('automobiles', function (Blueprint $table): void {
            $table->id();
            $table->char('vin', 17)->unique();
            $table->string('make', 128);
            $table->string('model', 128);
            $table->unsignedSmallInteger('year');
            $table->string('motor_number')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_automobile', function (Blueprint $table): void {
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('automobile_id')->constrained('automobiles')->cascadeOnDelete();

            $table->primary(['customer_id', 'automobile_id']);
        });

        Schema::create('quantity_types', function (Blueprint $table): void {
            $table->id();
            $table->string('description');
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('automobile_id')->constrained('automobiles')->cascadeOnDelete();
            $table->unsignedInteger('odometer_reading');
            $table->unsignedTinyInteger('stage');
            $table->date('date');
            $table->decimal('tax_rate', 5, 4)->default(0);
            $table->decimal('amount_paid', 10, 2)->default(0);
            $table->boolean('paid_in_full')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('quantity_type_id')->constrained('quantity_types')->restrictOnDelete();
            $table->decimal('price', 10, 2);
            $table->decimal('margin', 10, 2);
            $table->decimal('quantity', 10, 2);
            $table->text('description');
            $table->string('part_number', 100);
            $table->timestamps();
        });

        Schema::create('labors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->text('description');
            $table->text('notes')->nullable();
            $table->decimal('price', 10, 2);
            $table->timestamps();
        });

        Schema::create('notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('text')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notes');
        Schema::dropIfExists('labors');
        Schema::dropIfExists('parts');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('quantity_types');
        Schema::dropIfExists('customer_automobile');
        Schema::dropIfExists('automobiles');
        Schema::dropIfExists('customers');
    }
};
