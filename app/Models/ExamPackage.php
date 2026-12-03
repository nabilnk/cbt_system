<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ExamPackage extends Model
{
    protected $guarded = ['*'];
    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function period(): BelongsTo { return $this->belongsTo(ExamPeriod::class, 'exam_period_id'); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function versions(): HasMany { return $this->hasMany(ExamVersion::class); }
    public function latestVersion(): HasOne
    {
        return $this->hasOne(ExamVersion::class)->ofMany('version_number', 'max');
    }
}