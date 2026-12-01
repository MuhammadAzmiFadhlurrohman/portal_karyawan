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
        if (! Schema::hasColumn('attendances', 'manual_deduction')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->decimal('manual_deduction', 15, 2)->nullable()->after('late_minutes');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('attendances', 'manual_deduction')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->dropColumn('manual_deduction');
            });
        }
    }
};
