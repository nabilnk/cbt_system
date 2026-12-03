<?php

namespace App\Models;

use App\Enums\QuestionVersionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionVersion extends Model
{
    protected $guarded = ['*'];

    protected $attributes = [
        'status' => 'draft',
        'draft_revision' => 0,
    ];

    protected $hidden = [
        'scoring_config',
        'response_config',
        'rich_content',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'status' => QuestionVersionStatus::class,
            'tags' => 'array',
            'response_config' => 'array',
            'scoring_config' => 'array',
            'published_at' => 'immutable_datetime',
            'rich_content' => 'array',
            'draft_revision' => 'integer',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stimulus(): BelongsTo
    {
        return $this->belongsTo(
            QuestionStimulus::class,
            'stimulus_id'
        );
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)
            ->orderBy('position');
    }

    public function isDraft(): bool
    {
        return $this->status === QuestionVersionStatus::Draft
            && $this->published_at === null;
    }
}