<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_orders', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->after('completed_at');
            $table->string('cancelled_by')->nullable()->after('cancelled_at'); // customer, admin
            $table->string('cancel_reason')->nullable()->after('cancelled_by');
            $table->unsignedSmallInteger('reschedule_count')->default(0)->after('cancel_reason');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('provider_payment_id')->nullable()->after('provider_reference');
            $table->timestamp('refunded_at')->nullable()->after('paid_at');
            $table->string('refund_reference')->nullable()->after('refunded_at');
            $table->string('refund_note')->nullable()->after('refund_reference');
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn(['provider_payment_id', 'refunded_at', 'refund_reference', 'refund_note']));
        Schema::table('job_orders', fn (Blueprint $table) => $table->dropColumn(['cancelled_at', 'cancelled_by', 'cancel_reason', 'reschedule_count']));
    }
};
