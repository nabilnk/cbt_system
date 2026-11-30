<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolLicense extends Model
{
    protected $fillable = [
        'expires_on',
        'student_limit',
    ];

    protected function casts(): array
    {
        return [
            'expires_on' => 'immutable_date',
            'student_limit' => 'integer',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}