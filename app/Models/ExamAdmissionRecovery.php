<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamAdmissionRecovery extends Model
{
    protected $guarded = ['*'];
    protected $hidden = ['from_browser_hash','to_browser_hash'];
    protected $attributes = ['status'=>'pending'];
    protected function casts(): array
    { return ['expires_at'=>'immutable_datetime','decided_at'=>'immutable_datetime']; }
    public function admission(): BelongsTo
    { return $this->belongsTo(ExamSessionAdmission::class,'exam_session_admission_id'); }
    public function decider(): BelongsTo { return $this->belongsTo(User::class,'decided_by'); }
    public function effectiveStatus(): string
    { return $this->status === 'pending' && now('UTC') >= $this->expires_at ? 'expired' : $this->status; }
}