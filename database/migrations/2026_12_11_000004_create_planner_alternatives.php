<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planner_alternatives', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('academic_enrollment_id');
            $table->unsignedBigInteger('study_plan_id');
            $table->string('name', 100);
            $table->string('period', 80);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('weekly_hours')->nullable();
            $table->text('note')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestampsTz();
            $table->foreign(['academic_enrollment_id', 'study_plan_id'])->references(['id', 'study_plan_id'])->on('academic_enrollments')->restrictOnDelete();
            $table->unique(['id', 'study_plan_id']);
            $table->index(['user_id', 'updated_at']);
        });
        Schema::create('planner_courses', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('planner_alternative_id');
            $table->unsignedBigInteger('study_plan_id');
            $table->unsignedBigInteger('plan_course_id');
            $table->foreign(['planner_alternative_id', 'study_plan_id'])->references(['id', 'study_plan_id'])->on('planner_alternatives')->cascadeOnDelete();
            $table->foreign(['plan_course_id', 'study_plan_id'])->references(['id', 'study_plan_id'])->on('plan_courses')->restrictOnDelete();
            $table->unique(['planner_alternative_id', 'plan_course_id']);
        });
        Schema::create('planner_calendar_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('planner_alternative_id')->constrained()->cascadeOnDelete();
            $table->uuid('submission_key');
            $table->char('payload_hash', 64);
            $table->foreignId('calendar_event_id')->constrained()->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['planner_alternative_id', 'submission_key']);
            $table->unique('calendar_event_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planner_calendar_links');
        Schema::dropIfExists('planner_courses');
        Schema::dropIfExists('planner_alternatives');
    }
};
