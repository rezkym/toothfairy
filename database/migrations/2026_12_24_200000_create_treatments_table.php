<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Bank tindakan (domains/06-clinical-records/data.md §6). */
    public function up(): void
    {
        Schema::create('treatments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->nullable()->unique();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order');
            $table->boolean('is_active')->default(true);
            // Lingkup nama aktif: 0 = semua cabang, selain itu id cabang; NULL (nonaktif) boleh kembar.
            $table->unsignedBigInteger('active_scope')->nullable()->virtualAs('case when is_active then coalesce(branch_id, 0) end');
            $table->timestamps();

            $table->unique(['active_scope', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treatments');
    }
};
