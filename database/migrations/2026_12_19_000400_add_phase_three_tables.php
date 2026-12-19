<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lets a job know which services it covered (e.g. cleaning, for reminders and reports).
        Schema::table('quote_lines', function (Blueprint $table) {
            $table->foreignId('service_type_id')->nullable()->after('quote_id')->constrained()->nullOnDelete();
        });

        // Older service lines only carry the service name in their description ("General cleaning - ...").
        foreach (DB::table('service_types')->get(['id', 'name']) as $service) {
            DB::table('quote_lines')->where('type', 'service')->whereNull('service_type_id')
                ->where(fn ($q) => $q->where('description', 'like', $service->name.' -%')
                    ->orWhere('description', 'like', $service->name.' (diagnostic fee) -%'))
                ->update(['service_type_id' => $service->id]);
        }

        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedTinyInteger('reminder_interval_months')->nullable()->after('notes');
            $table->boolean('reminders_opt_out')->default(false)->after('reminder_interval_months');
        });

        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_order_id')->nullable()->constrained()->nullOnDelete();
            $table->date('due_on');
            $table->string('status')->default('pending'); // pending, sent, booked, cancelled
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'due_on']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40)->unique();
            $table->foreignId('job_order_id')->constrained()->cascadeOnDelete();
            $table->string('kind')->default('deposit');
            $table->decimal('amount', 10, 2);
            $table->string('provider'); // fake, paymongo
            $table->string('provider_reference')->nullable()->index();
            $table->text('checkout_url')->nullable();
            $table->string('method')->nullable(); // gcash, paymaya, card...
            $table->string('status')->default('pending'); // pending, paid, failed, cancelled
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('reminders');
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['reminder_interval_months', 'reminders_opt_out']));
        Schema::table('quote_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('service_type_id'));
    }
};
