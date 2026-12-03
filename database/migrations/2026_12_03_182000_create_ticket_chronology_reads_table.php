<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ticket_chronology_reads')) {
            Schema::create('ticket_chronology_reads', function (Blueprint $table) {
                $table->id();
                $table->foreignId('chronology_id')->constrained('ticket_chronologies')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('read_at')->useCurrent();

                $table->unique(['chronology_id', 'user_id'], 'ticket_chron_reads_unique');
                $table->index('user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_chronology_reads');
    }
};
