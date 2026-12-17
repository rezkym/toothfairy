<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Penanda sesi berpasien yang tidak lagi sesuai jadwal atau jam buka (domains/03-schedule-sessions/data.md §appointment_sessions). */
    public function up(): void
    {
        Schema::table('appointment_sessions', function (Blueprint $table) {
            $table->string('attention_reason')->nullable()->after('state');
        });
    }

    public function down(): void
    {
        Schema::table('appointment_sessions', function (Blueprint $table) {
            $table->dropColumn('attention_reason');
        });
    }
};
