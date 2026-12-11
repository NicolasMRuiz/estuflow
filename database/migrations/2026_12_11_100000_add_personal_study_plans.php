<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_plans', function (Blueprint $table): void {
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('entry_cohort_from')->nullable()->change();
        });
        DB::statement('ALTER TABLE plan_courses DROP CONSTRAINT valid_course');
        Schema::table('plan_courses', function (Blueprint $table): void {
            $table->unsignedSmallInteger('hours')->nullable()->change();
            $table->char('field_type', 1)->nullable()->change();
            $table->char('accreditation_instance', 1)->nullable()->change();
            $table->boolean('free_exam_allowed')->nullable()->change();
        });
        DB::statement("ALTER TABLE plan_courses ADD CONSTRAINT valid_course CHECK (academic_year BETWEEN 1 AND 10 AND (hours IS NULL OR hours > 0) AND (field_type IS NULL OR field_type IN ('G','E')) AND (accreditation_instance IS NULL OR accreditation_instance IN ('R','P')))");
        Schema::create('personal_plan_imports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('source_filename');
            $table->char('source_hash', 64);
            $table->unsignedSmallInteger('page_count');
            $table->text('extracted_text');
            $table->jsonb('proposal');
            $table->string('status')->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('study_plan_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
        DB::statement("ALTER TABLE personal_plan_imports ADD CONSTRAINT valid_import_status CHECK (status IN ('draft','confirmed','cancelled'))");
    }

    public function down(): void
    {
        // Never coerce or delete a personal plan to fit the older catalog schema.
        if (DB::table('study_plans')->whereNotNull('owner_user_id')->exists()) {
            throw new RuntimeException('Hay planes personales: el rollback requiere una migración de datos explícita.');
        }
        Schema::dropIfExists('personal_plan_imports');
        DB::statement('ALTER TABLE plan_courses DROP CONSTRAINT valid_course');
        Schema::table('plan_courses', function (Blueprint $table): void {
            $table->unsignedSmallInteger('hours')->nullable(false)->change();
            $table->char('field_type', 1)->nullable(false)->change();
            $table->char('accreditation_instance', 1)->nullable(false)->change();
            $table->boolean('free_exam_allowed')->nullable(false)->change();
        });
        DB::statement("ALTER TABLE plan_courses ADD CONSTRAINT valid_course CHECK (academic_year BETWEEN 1 AND 3 AND hours > 0 AND field_type IN ('G','E') AND accreditation_instance IN ('R','P'))");
        Schema::table('study_plans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('owner_user_id');
            $table->unsignedSmallInteger('entry_cohort_from')->nullable(false)->change();
        });
    }
};
