<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvaluationAnswer extends MritcongModel
{
    protected $table = 'evaluation_answers';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'evaluation_submission_id' => 'integer',
            'evaluation_version_id' => 'integer',
            'evaluation_question_id' => 'integer',
            'answer' => 'array',
        ];
    }

    public function evaluationSubmission(): BelongsTo
    {
        return $this->belongsTo(EvaluationSubmission::class, 'evaluation_submission_id', 'id');
    }

    public function evaluationQuestion(): BelongsTo
    {
        return $this->belongsTo(EvaluationQuestion::class, 'evaluation_question_id', 'id');
    }

    public function evaluationVersion(): BelongsTo
    {
        return $this->belongsTo(EvaluationVersion::class, 'evaluation_version_id', 'id');
    }
}
