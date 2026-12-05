<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odontogram_entries', function (Blueprint $table) {
            $table->dateTime('superseded_at')->nullable()->after('recorded_by_user_id');

            $table->index(['visit_id', 'superseded_at']);
        });
    }

    public function down(): void
    {
        Schema::table('odontogram_entries', function (Blueprint $table) {
            $table->dropIndex(['visit_id', 'superseded_at']);
            $table->dropColumn('superseded_at');
        });
    }
};
