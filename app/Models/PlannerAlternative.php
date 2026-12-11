<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 */
class PlannerAlternative extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'revision' => 'integer', 'weekly_hours' => 'integer'];
    }

    /** @return BelongsTo<AcademicEnrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(AcademicEnrollment::class, 'academic_enrollment_id');
    }

    /** @return BelongsTo<StudyPlan, $this> */
    public function studyPlan(): BelongsTo
    {
        return $this->belongsTo(StudyPlan::class);
    }

    /** @return BelongsToMany<PlanCourse, $this> */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(PlanCourse::class, 'planner_courses')->withPivot('study_plan_id')->orderBy('catalog_order');
    }

    /** @return HasMany<PlannerCalendarLink, $this> */
    public function calendarLinks(): HasMany
    {
        return $this->hasMany(PlannerCalendarLink::class);
    }
}
