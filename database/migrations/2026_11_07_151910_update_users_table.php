<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name', 150)->change();
            $table->string('email', 255)->nullable()->change();
            $table->string('phone', 20)->unique();
            $table->boolean('must_change_password')->default(false);
            $table->string('account_status', 20)->default('active');
            $table->timestamp('last_login_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropColumn(['phone', 'must_change_password', 'account_status', 'last_login_at']);
            $table->string('name', 255)->change();
            $table->string('email', 255)->nullable(false)->change();
        });
    }
};
