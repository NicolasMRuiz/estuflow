<?php

namespace App\Http\Requests;

use App\Planning\PlannerInput;
use Illuminate\Foundation\Http\FormRequest;

class PlannerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() === true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return PlannerInput::rules($this->route('planner') !== null);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return PlannerInput::messages();
    }
}
