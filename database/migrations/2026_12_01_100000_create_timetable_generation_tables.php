<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The rules the timetable generator works from: the blocks of the school
     * day, when a teacher cannot teach, how much a teacher may teach, which
     * subjects a teacher is cleared for, and a record of each run.
     */
    public function up(): void
    {
        Schema::create('timetable_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_level_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->string('kind', 20)->default('lesson');
            $table->time('start_time');
            $table->time('stop_time');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('teacher_unavailabilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('weekday_id')->constrained()->cascadeOnDelete();
            // Empty means the teacher cannot teach on that weekday at all.
            $table->foreignId('timetable_block_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('teacher_workload_limits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('max_periods_per_day')->nullable();
            $table->unsignedSmallInteger('max_periods_per_week')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'user_id']);
        });

        Schema::create('teacher_eligibilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            // Empty means the teacher can teach the subject at every level.
            $table->foreignId('academic_level_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('timetable_generation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('teacher_mode', 30);
            $table->string('status', 20);
            $table->string('solver_status', 20)->nullable();
            $table->unsignedSmallInteger('time_limit_seconds');
            $table->json('metrics')->nullable();
            $table->json('diagnostics')->nullable();
            $table->json('timetable_ids')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('timetable_generation_runs');
        Schema::dropIfExists('teacher_eligibilities');
        Schema::dropIfExists('teacher_workload_limits');
        Schema::dropIfExists('teacher_unavailabilities');
        Schema::dropIfExists('timetable_blocks');
    }
};
