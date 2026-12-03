<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `planned_periods_per_week` already says how many lessons an offering
     * needs. These two say how they may be spread over the week.
     */
    public function up(): void
    {
        Schema::table('course_offerings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('max_periods_per_day')->default(2)->after('planned_periods_per_week');
            $table->unsignedTinyInteger('double_periods')->default(0)->after('max_periods_per_day');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_offerings', function (Blueprint $table): void {
            $table->dropColumn(['max_periods_per_day', 'double_periods']);
        });
    }
};
