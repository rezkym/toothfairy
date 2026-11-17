<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tabel penghubung Admin–cabang [D-242 butir 1, D-244 butir 1]; melepas kaitan = menghapus baris. */
    public function up(): void
    {
        Schema::create('admin_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['admin_user_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_branches');
    }
};
