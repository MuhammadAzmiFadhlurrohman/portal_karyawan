<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('attendances')
            ->where('status', 'incomplete')
            ->where('late_minutes', '>', 0)
            ->update(['status' => 'late']);

        DB::table('attendances')
            ->where('status', 'incomplete')
            ->update(['status' => 'present']);
    }

    public function down(): void
    {
        // One-way data cleanup: incomplete records without clock-out remain present/late.
    }
};
