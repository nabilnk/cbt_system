<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ExamMainSyncReceipt extends Model
{
    protected $guarded=['*'];
    protected $hidden=['fingerprint','ack'];
    protected function casts(): array { return ['ack'=>'array']; }
}