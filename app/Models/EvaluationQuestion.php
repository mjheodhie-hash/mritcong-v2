<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvaluationQuestion extends MritcongModel
{
    protected $table = 'evaluation_questions';

    protected function casts(): array
    {
        return [
            'evaluation_version_id' => 'integer',
            'evaluation_question_group_id' => 'integer',
            'is_required' => 'boolean',
            'configuration' => 'array',
            'sort_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function evaluationVersion(): BelongsTo
    {
        return $this->belongsTo(EvaluationVersion::class, 'evaluation_version_id', 'id');
    }

    public function evaluationQuestionGroup(): BelongsTo
    {
        return $this->belongsTo(EvaluationQuestionGroup::class, 'evaluation_question_group_id', 'id');
    }

    public function evaluationAnswers(): HasMany
    {
        return $this->hasMany(EvaluationAnswer::class, 'evaluation_question_id', 'id');
    }
}
