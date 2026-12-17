<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jam mulai praktik sebenarnya dan penanda jadwal mundur aktif pada sesi (domains/03-schedule-sessions/data.md §appointment_sessions,
     * D-705, D-713). Sesi lama tidak diisi.
     */
    public function up(): void
    {
        Schema::table('appointment_sessions', function (Blueprint $table) {
            $table->dateTime('actual_started_at')->nullable()->after('ends_at');
            $table->unsignedSmallInteger('delay_minutes')->nullable()->after('attention_reason');
            $table->string('delay_reason', 40)->nullable()->after('delay_minutes');
            $table->string('delay_note', 255)->nullable()->after('delay_reason');
            $table->dateTime('delay_set_at')->nullable()->after('delay_note');
            $table->foreignId('delay_set_by_user_id')->nullable()->after('delay_set_at')->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointment_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delay_set_by_user_id');
            $table->dropColumn(['actual_started_at', 'delay_minutes', 'delay_reason', 'delay_note', 'delay_set_at']);
        });
    }
};
