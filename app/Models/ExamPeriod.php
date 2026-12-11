<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamPeriod extends Model
{
    protected $guarded = ['*'];
    protected $attributes = ['revision' => 0, 'calendar_mode' => 'academic'];
    protected $hidden = ['independent_code'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date',
            'archived_at' => 'immutable_datetime', 'revision' => 'integer'];
    }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function academicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class); }
    public function semester(): BelongsTo { return $this->belongsTo(Semester::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function packages(): HasMany { return $this->hasMany(ExamPackage::class); }
    public function isArchived(): bool { return $this->archived_at !== null; }
    public function isIndependent(): bool { return $this->calendar_mode === 'independent'; }

    public function datesFitCalendar(string $start, string $end): bool
    {
        if ($this->isIndependent()) {
            return $this->semester_id === null && $this->academic_year_id === null;
        }

        $semester = $this->semester;
        return $semester !== null && $start >= $semester->starts_on->format('Y-m-d')
            && $end <= $semester->ends_on->format('Y-m-d');
    }
}
