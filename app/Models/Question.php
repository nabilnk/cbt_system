<?php

namespace App\Models;

use App\Enums\QuestionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Question extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'type' => QuestionType::class,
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(QuestionVersion::class);
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(QuestionVersion::class)
            ->ofMany('version_number', 'max');
    }

    public function publishedVersions(): HasMany
    {
        return $this->versions()->where('status', 'published')->whereNotNull('published_at');
    }
}