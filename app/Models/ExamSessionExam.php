<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ExamSessionExam extends Model
{
    protected $guarded = ['*'];
    public $timestamps = false;
    protected function casts(): array
    { return ['planned_revision'=>'integer','position'=>'integer','main_minutes'=>'integer','practice_minutes'=>'integer']; }
    public function session(): BelongsTo { return $this->belongsTo(ExamSession::class,'exam_session_id'); }
    public function examVersion(): BelongsTo { return $this->belongsTo(ExamVersion::class); }
}