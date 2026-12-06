<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamAttempt extends Model
{
    protected $guarded = ['*'];

    protected $attributes = [
        'status' => 'prepared',
    ];

    protected $hidden = [
        'evaluation_status',
        'evaluated_at',
        'evaluation_error_code',
    ];

    public const PREPARED = 'prepared';
    public const PRACTICE = 'practice';
    public const PRACTICE_COMPLETED = 'practice_completed';
    public const IN_PROGRESS = 'in_progress';
    public const SUBMITTED = 'submitted';
    public const AUTO_SUBMITTED = 'auto_submitted';

    public const EVALUATION_PENDING = 'pending';
    public const EVALUATION_COMPLETED = 'automatic_completed';
    public const EVALUATION_FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'planned_revision' => 'integer',
            'prepared_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'practice_revision' => 'integer',
            'practice_started_at' => 'immutable_datetime',
            'practice_deadline_at' => 'immutable_datetime',
            'practice_finished_at' => 'immutable_datetime',
            'main_started_at' => 'immutable_datetime',
            'main_deadline_at' => 'immutable_datetime',
            'main_revision' => 'integer',
            'current_position' => 'integer',
            'violation_total' => 'integer',
            'violation_cycle' => 'integer',
            'security_epoch' => 'integer',
            'blocked_at' => 'immutable_datetime',
            'last_violation_at' => 'immutable_datetime',
            'evaluated_at' => 'immutable_datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(
            ExamSession::class,
            'exam_session_id'
        );
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'student_id'
        );
    }

    public function examVersion(): BelongsTo
    {
        return $this->belongsTo(ExamVersion::class);
    }

    public function isSubmitted(): bool
    {
        return in_array(
            $this->status,
            [self::SUBMITTED, self::AUTO_SUBMITTED],
            true
        ) && $this->submitted_at !== null;
    }
}