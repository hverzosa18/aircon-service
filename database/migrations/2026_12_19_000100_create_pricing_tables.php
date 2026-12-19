<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            // Repairs are quoted in two stages: the base price is the diagnostic fee.
            $table->boolean('is_diagnostic')->default(false);
            // Cleaning jobs trigger the follow-up reminder cycle.
            $table->boolean('is_cleaning')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('unit_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        // Base price = service x unit type x HP.
        Schema::create('base_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_type_id')->constrained()->cascadeOnDelete();
            $table->decimal('horsepower', 4, 2);
            $table->decimal('amount', 10, 2);
            $table->timestamps();
            $table->unique(['service_type_id', 'unit_type_id', 'horsepower']);
        });

        Schema::create('add_ons', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('unit_label')->default('each'); // each, ft, set
            $table->decimal('unit_price', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('travel_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('areas')->nullable();
            $table->decimal('fee', 10, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind'); // multi_unit, promo, repeat_customer
            $table->string('code')->nullable()->unique();
            $table->string('value_type')->default('percent'); // percent, fixed
            $table->decimal('value', 10, 2);
            $table->unsignedSmallInteger('min_units')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discounts');
        Schema::dropIfExists('travel_zones');
        Schema::dropIfExists('add_ons');
        Schema::dropIfExists('base_prices');
        Schema::dropIfExists('unit_types');
        Schema::dropIfExists('service_types');
    }
};
