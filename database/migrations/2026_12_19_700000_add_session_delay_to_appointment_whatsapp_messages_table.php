<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string DELAY_HISTORY_INDEX = 'appointment_whatsapp_messages_delay_history_appointment_index';

    public function up(): void
    {
        Schema::table('appointment_whatsapp_messages', function (Blueprint $table) {
            $table->unsignedSmallInteger('delay_minutes')->nullable()->after('reason');
            $historyId = $table->foreignId('session_delay_history_id')->nullable()->after('delay_minutes');
            $table->index(['session_delay_history_id', 'appointment_id'], self::DELAY_HISTORY_INDEX);
            $historyId->constrained('session_delay_histories')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointment_whatsapp_messages', function (Blueprint $table) {
            $table->dropForeign(['session_delay_history_id']);
            $table->dropIndex(self::DELAY_HISTORY_INDEX);
            $table->dropColumn(['session_delay_history_id', 'delay_minutes']);
        });
    }
};
