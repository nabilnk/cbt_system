<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ExamSecurityEvent extends Model
{
    protected $guarded=['*'];
    protected function casts(): array
    { return ['security_epoch'=>'integer','counted'=>'boolean','blocked_after'=>'boolean','total_after'=>'integer','cycle_after'=>'integer','occurred_at'=>'immutable_datetime']; }
    public function actor(): BelongsTo { return $this->belongsTo(User::class,'actor_id'); }
    public function attempt(): BelongsTo { return $this->belongsTo(ExamAttempt::class,'exam_attempt_id'); }
}