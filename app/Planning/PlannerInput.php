<?php

namespace App\Planning;

class PlannerInput
{
    /** @return array<string, list<string>> */
    public static function rules(bool $editing): array
    {
        return [
            'enrollment_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:100'],
            'period' => ['required', 'string', 'max:80'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2199-12-31'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:2199-12-31'],
            'weekly_hours' => ['nullable', 'integer', 'between:1,168'],
            'note' => ['nullable', 'string', 'max:2000'],
            'course_ids' => ['required', 'array', 'min:1', 'max:100'],
            'course_ids.*' => ['required', 'integer', 'distinct'],
            'revision' => [$editing ? 'required' : 'nullable', 'integer', 'min:1'],
            'user_id' => ['prohibited'], 'study_plan_id' => ['prohibited'], 'academic_enrollment_id' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return ['course_ids.required' => 'Elegí al menos una materia para tu alternativa.', 'course_ids.max' => 'Podés elegir hasta 100 materias por alternativa.', 'ends_on.after_or_equal' => 'El período debe terminar en la fecha de inicio o después.'];
    }
}
