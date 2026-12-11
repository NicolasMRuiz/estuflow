<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_plans', fn (Blueprint $table) => $table->index('owner_user_id'));
        Schema::table('personal_plan_imports', fn (Blueprint $table) => $table->index(['status', 'expires_at']));
        Schema::table('planner_alternatives', fn (Blueprint $table) => $table->index('academic_enrollment_id'));
    }

    public function down(): void
    {
        Schema::table('study_plans', fn (Blueprint $table) => $table->dropIndex(['owner_user_id']));
        Schema::table('personal_plan_imports', fn (Blueprint $table) => $table->dropIndex(['status', 'expires_at']));
        Schema::table('planner_alternatives', fn (Blueprint $table) => $table->dropIndex(['academic_enrollment_id']));
    }
};
