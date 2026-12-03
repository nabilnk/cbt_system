<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamVersionQuestion extends Model
{
    protected $guarded = ['*'];
    protected function casts(): array
    {
        return ['position'=>'integer','weight_points'=>'integer'];
    }
    public function examVersion(): BelongsTo { return $this->belongsTo(ExamVersion::class); }
    public function questionVersion(): BelongsTo { return $this->belongsTo(QuestionVersion::class); }
    public function school(): BelongsTo { return $this->belongsTo(School::class); }
}