<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ExamSessionParticipant extends Model
{
    protected $guarded = ['*'];
    public $timestamps = false;
    public function session(): BelongsTo { return $this->belongsTo(ExamSession::class,'exam_session_id'); }
    public function student(): BelongsTo { return $this->belongsTo(User::class,'student_id'); }
    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class); }
}