<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ExamAttemptQuestion extends Model
{
    protected $guarded=['*'];
    protected $hidden=['option_order','answer'];
    protected function casts(): array
    {
        return ['position'=>'integer','weight_points'=>'integer','option_order'=>'array',
            'answer'=>'json','saved_at'=>'immutable_datetime','flagged'=>'boolean'];
    }
    public function questionVersion(): BelongsTo
    { return $this->belongsTo(QuestionVersion::class); }
}