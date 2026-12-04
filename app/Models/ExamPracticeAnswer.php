<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ExamPracticeAnswer extends Model
{
    protected $guarded = ['*'];
    protected $hidden = ['answer'];
    protected function casts(): array { return ['answer'=>'json','saved_at'=>'immutable_datetime']; }
}