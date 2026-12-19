<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone');
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->foreignId('travel_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('phone');
        });

        Schema::create('technicians', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('travel_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel')->default('web'); // web, messenger, phone, walk_in
            $table->string('status')->default('new'); // new, quoted, booked, closed
            $table->text('problem')->nullable();
            $table->string('address')->nullable();
            $table->date('preferred_date')->nullable();
            $table->string('preferred_slot')->nullable(); // morning, afternoon
            $table->string('promo_code')->nullable();
            $table->json('photos')->nullable();
            $table->decimal('estimate_total', 10, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('inquiry_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_type_id')->constrained();
            $table->foreignId('unit_type_id')->constrained();
            $table->decimal('horsepower', 4, 2);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('brand')->nullable();
            $table->timestamps();
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('inquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('travel_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('draft'); // draft, sent, accepted, declined
            $table->string('promo_code')->nullable();
            // Snapshot totals: prices are frozen once the quote is computed.
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('travel_fee', 10, 2)->default(0);
            $table->decimal('discount_total', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->boolean('has_diagnostic')->default(false);
            $table->text('notes')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('quote_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // service, add_on, travel, discount
            $table->string('description');
            $table->decimal('quantity', 8, 2)->default(1);
            $table->decimal('unit_price', 10, 2);
            $table->decimal('amount', 10, 2);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('job_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('quote_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('technician_id')->nullable()->constrained()->nullOnDelete();
            $table->date('scheduled_date');
            $table->string('slot'); // morning, afternoon
            $table->string('address')->nullable();
            $table->string('status')->default('scheduled'); // scheduled, in_progress, completed, cancelled
            $table->json('checklist')->nullable();
            $table->decimal('quoted_total', 10, 2)->default(0);
            $table->decimal('extra_total', 10, 2)->default(0);
            $table->string('payment_method')->nullable(); // cash, gcash, maya
            $table->decimal('amount_paid', 10, 2)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('confirmation_sent_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // On-site charges: repair parts and labor added by the technician,
        // billed only once the customer approves them.
        Schema::create('job_order_extras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_order_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('quantity', 8, 2)->default(1);
            $table->decimal('unit_price', 10, 2);
            $table->decimal('amount', 10, 2);
            $table->boolean('approved')->default(false);
            $table->timestamps();
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->string('to');
            $table->text('body');
            $table->string('driver');
            $table->string('status'); // sent, failed
            $table->text('error')->nullable();
            $table->nullableMorphs('related');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
        Schema::dropIfExists('job_order_extras');
        Schema::dropIfExists('job_orders');
        Schema::dropIfExists('quote_lines');
        Schema::dropIfExists('quotes');
        Schema::dropIfExists('inquiry_items');
        Schema::dropIfExists('inquiries');
        Schema::dropIfExists('technicians');
        Schema::dropIfExists('customers');
    }
};
