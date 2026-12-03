<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamVersion extends Model
{
    protected $guarded = ['*'];
    protected $attributes = ['status' => 'draft', 'draft_revision' => 0];
    protected function casts(): array
    {
        return ['version_number' => 'integer', 'draft_revision' => 'integer',
            'published_at' => 'immutable_datetime'];
    }
    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function examPackage(): BelongsTo { return $this->belongsTo(ExamPackage::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function isDraft(): bool { return $this->status === 'draft' && $this->published_at === null; }
}