<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_attendance_active')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_attendance_active')
                    ->default(true)
                    ->after('is_active')
                    ->comment('Apakah karyawan wajib/aktif absen (true = aktif absen, false = bebas absen)');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'is_attendance_active')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_attendance_active');
            });
        }
    }
};
