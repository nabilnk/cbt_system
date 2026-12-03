<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ExamVersion extends Model
{
    protected $guarded = ['*'];
    protected $attributes = ['status' => 'draft', 'draft_revision' => 0];
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'draft_revision' => 'integer',
            'published_at' => 'immutable_datetime',
            'exam_config' => 'array',
            'practice_config' => 'array'
        ];
    }
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
    public function examPackage(): BelongsTo
    {
        return $this->belongsTo(ExamPackage::class);
    }
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
    public function isDraft(): bool
    {
        return $this->status === 'draft' && $this->published_at === null;
    }

    public function targetClasses(): BelongsToMany
    {
        return $this->belongsToMany(
            SchoolClass::class,
            'exam_version_classes',
            'exam_version_id',
            'school_class_id'
        )->withPivot('school_id');
    }

    public function questionAssignments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ExamVersionQuestion::class)->orderBy('position');
    }

    public function practiceAssignments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ExamVersionPracticeQuestion::class)->orderBy('position');
    }
}