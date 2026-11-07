<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('consent_texts', function (Blueprint $table) {
            $table->id();
            $table->string('consent_type', 30);
            $table->unsignedInteger('version');
            $table->string('title', 200);
            $table->longText('body');
            $table->boolean('is_active')->default(false);
            $table->foreignId('published_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
            $table->unique(['consent_type', 'version']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('consent_texts');
    }
};
