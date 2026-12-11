<?php

namespace App\Planning;

use App\Academic\AcademicProgress;
use App\Academic\Advisory;
use App\Models\AcademicEnrollment;
use App\Models\PlanCourse;
use App\Models\PlannerAlternative;
use Illuminate\Support\Collection;

class PlannerOverview
{
    /**
     * @param  Collection<int, PlanCourse>  $courses
     * @return array<string, mixed>
     */
    public function forCourses(AcademicEnrollment $enrollment, Collection $courses, ?int $weeklyHours = null): array
    {
        $advisory = new Advisory($enrollment);
        $rows = $enrollment->progress->keyBy('plan_course_id');
        $known = $courses->filter(fn (PlanCourse $course): bool => $course->hours !== null);
        $hours = (int) $known->sum('hours');
        $missing = $courses->count() - $known->count();
        $guidance = $courses->mapWithKeys(fn (PlanCourse $course): array => [$course->id => $advisory->course($course)]);

        return ['hours' => $hours, 'unknown_hours' => $missing, 'weeks' => $weeklyHours && ! $missing && $hours ? (int) ceil($hours / $weeklyHours) : null, 'guidance' => $guidance, 'progressRows' => $rows, 'statuses' => AcademicProgress::STATUSES];
    }

    /** @return array<string, mixed> */
    public function forAlternative(PlannerAlternative $alternative, AcademicEnrollment $enrollment): array
    {
        return $this->forCourses($enrollment, $enrollment->plan->courses->whereIn('id', $alternative->courses->modelKeys()), $alternative->weekly_hours);
    }
}
