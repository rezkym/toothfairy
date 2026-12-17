<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_delivery_attempts', function (Blueprint $table) {
            $table->string('kind', 20)->default('otp')->after('otp_challenge_id');
            $table->string('sender', 40)->default('main')->after('kind');
            $table->string('destination_masked', 20)->nullable()->after('sender');
            $table->unsignedBigInteger('otp_challenge_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('whatsapp_delivery_attempts')->whereNull('otp_challenge_id')->exists()) {
            throw new RuntimeException('Kolom otp_challenge_id tidak bisa dikembalikan wajib: masih ada baris tanpa tantangan OTP (laporan dari layanan WhatsApp). Tabel tidak diubah.');
        }

        Schema::table('whatsapp_delivery_attempts', function (Blueprint $table) {
            $table->dropColumn(['kind', 'sender', 'destination_masked']);
            $table->unsignedBigInteger('otp_challenge_id')->nullable(false)->change();
        });
    }
};
