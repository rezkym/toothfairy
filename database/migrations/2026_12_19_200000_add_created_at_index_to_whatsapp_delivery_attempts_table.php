<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Perkiraan jumlah di layar masa simpan dan pembersihan harian sama-sama menyaring `created_at` [D-828].
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_delivery_attempts', function (Blueprint $table) {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_delivery_attempts', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
    }
};
