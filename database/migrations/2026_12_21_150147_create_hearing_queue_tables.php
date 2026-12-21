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
        Schema::create('hearing_queues', function (Blueprint $table) {
            $table->id();
            $table->string('sipp_schedule_id', 20);
            $table->string('sipp_case_id', 20);
            $table->date('hearing_date');
            $table->string('case_number', 250);
            $table->string('courtroom', 150);
            $table->unsignedBigInteger('counter_id')->nullable();
            $table->unsignedInteger('queue_number')->nullable();
            $table->string('status', 20)->default('registered');
            $table->timestamps();
            $table->unique(['sipp_schedule_id', 'sipp_case_id']);
            $table->index(['hearing_date', 'courtroom']);
        });
        Schema::create('hearing_queue_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hearing_queue_id')->constrained('hearing_queues');
            $table->string('token_hash', 64)->unique();
            $table->unsignedTinyInteger('claimed_party');
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamps();
        });
        Schema::create('hearing_queue_counters', function (Blueprint $table) {
            $table->id();
            $table->date('hearing_date');
            $table->string('courtroom', 150);
            $table->unsignedInteger('last_number')->default(0);
            $table->unique(['hearing_date', 'courtroom']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hearing_queue_registrations');
        Schema::dropIfExists('hearing_queue_counters');
        Schema::dropIfExists('hearing_queues');
    }
};
