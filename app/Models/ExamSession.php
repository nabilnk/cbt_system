<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, HasMany};

class ExamSession extends Model
{
    protected $guarded = ['*'];
    protected $attributes = ['status'=>'draft','revision'=>0,'enrollment_mode'=>'all','token_ttl_minutes'=>15,'timing_mode'=>'scheduled'];
    protected $hidden = ['token_hash', 'token_ciphertext'];
    protected function casts(): array
    {
        return ['starts_at'=>'immutable_datetime','ends_at'=>'immutable_datetime',
            'token_valid_from'=>'immutable_datetime','token_expires_at'=>'immutable_datetime',
            'revision'=>'integer','token_ttl_minutes'=>'integer'];
    }
    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function period(): BelongsTo { return $this->belongsTo(ExamPeriod::class,'exam_period_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class,'created_by'); }
    public function exams(): HasMany { return $this->hasMany(ExamSessionExam::class)->orderBy('position'); }
    public function participants(): HasMany { return $this->hasMany(ExamSessionParticipant::class)->whereNull('withdrawn_at'); }
    public function targetClasses(): BelongsToMany
    { return $this->belongsToMany(SchoolClass::class,'exam_session_classes','exam_session_id','school_class_id')->withPivot('school_id'); }
    public function supervisors(): BelongsToMany
    { return $this->belongsToMany(User::class,'exam_session_supervisors','exam_session_id','teacher_id')->withPivot('school_id'); }
    public function isDraft(): bool { return $this->status === 'draft'; }
    public function isFlexible(): bool { return $this->timing_mode === 'flexible'; }
}
