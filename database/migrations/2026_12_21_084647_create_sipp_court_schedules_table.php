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
        Schema::create('sipp_court_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('sipp_schedule_id', 20);
            $table->string('sipp_case_id', 20);
            $table->date('hearing_date')->index();
            $table->string('case_number', 250)->nullable();
            $table->text('agenda')->nullable();
            $table->string('courtroom', 150)->nullable();
            $table->uuid('sync_batch');
            $table->timestamps();
            $table->unique(['sipp_schedule_id', 'sipp_case_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sipp_court_schedules');
    }
};
