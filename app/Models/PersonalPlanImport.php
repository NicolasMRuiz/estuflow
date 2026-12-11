<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property array<string, mixed> $proposal
 * @property Carbon $expires_at
 */
class PersonalPlanImport extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'revision' => 1];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['proposal' => 'array', 'expires_at' => 'datetime', 'revision' => 'integer', 'page_count' => 'integer'];
    }
}
