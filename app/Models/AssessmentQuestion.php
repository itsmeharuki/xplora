<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['assessment_id', 'question_id', 'topic_id', 'order', 'points'])]
class AssessmentQuestion extends Model
{
    protected $table = 'assessment_questions';

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'points' => 'integer',
        ];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
