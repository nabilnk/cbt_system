<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamAttemptQuestion extends Model
{
    protected $guarded = ['*'];

    protected $hidden = [
        'option_order',
        'answer',
        'evaluation_status',
        'normalized_credit',
        'evaluated_at',
    ];

    public const EVALUATED = 'evaluated';
    public const PENDING_MANUAL = 'pending_manual';

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'weight_points' => 'integer',
            'option_order' => 'array',
            'answer' => 'json',
            'saved_at' => 'immutable_datetime',
            'flagged' => 'boolean',
            'normalized_credit' => 'decimal:10',
            'evaluated_at' => 'immutable_datetime',
        ];
    }

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class);
    }
}