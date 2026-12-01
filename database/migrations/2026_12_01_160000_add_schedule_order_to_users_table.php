<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'schedule_order')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedInteger('schedule_order')->nullable()->after('division');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'schedule_order')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('schedule_order');
            });
        }
    }
};
