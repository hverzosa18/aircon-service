<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::table('sms_messages', function (Blueprint $table) {
            $table->unsignedTinyInteger('attempts')->default(0)->after('status');
            $table->timestamp('sent_at')->nullable()->after('attempts');
        });
    }

    public function down(): void
    {
        Schema::table('sms_messages', fn (Blueprint $table) => $table->dropColumn(['attempts', 'sent_at']));
        Schema::dropIfExists('settings');
    }
};
