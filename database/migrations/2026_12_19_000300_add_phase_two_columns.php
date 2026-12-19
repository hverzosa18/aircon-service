<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('admin')->after('email'); // admin, technician
        });

        Schema::table('technicians', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        // Unguessable tokens for the customer's quote and receipt links.
        Schema::table('quotes', function (Blueprint $table) {
            $table->string('token', 40)->nullable()->unique()->after('number');
        });

        Schema::table('job_orders', function (Blueprint $table) {
            $table->string('token', 40)->nullable()->unique()->after('number');
            $table->string('booked_by')->default('admin')->after('status'); // admin, customer
            $table->json('photos')->nullable()->after('checklist');
            $table->timestamp('started_at')->nullable()->after('confirmation_sent_at');
            $table->string('extras_signature_path')->nullable();
            $table->timestamp('extras_approved_at')->nullable();
            $table->string('completion_signature_path')->nullable();
            $table->string('signed_by')->nullable();
            $table->string('receipt_number')->nullable()->unique();
        });

        foreach (['quotes', 'job_orders'] as $tableName) {
            DB::table($tableName)->whereNull('token')->pluck('id')->each(
                fn ($id) => DB::table($tableName)->where('id', $id)->update(['token' => Str::random(32)])
            );
        }
    }

    public function down(): void
    {
        Schema::table('job_orders', function (Blueprint $table) {
            $table->dropColumn(['token', 'booked_by', 'photos', 'started_at', 'extras_signature_path', 'extras_approved_at', 'completion_signature_path', 'signed_by', 'receipt_number']);
        });
        Schema::table('quotes', fn (Blueprint $table) => $table->dropColumn('token'));
        Schema::table('technicians', fn (Blueprint $table) => $table->dropConstrainedForeignId('user_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('role'));
    }
};
