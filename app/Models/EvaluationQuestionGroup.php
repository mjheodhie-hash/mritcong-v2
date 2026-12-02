<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvaluationQuestionGroup extends MritcongModel
{
    protected $table = 'evaluation_question_groups';

    protected function casts(): array
    {
        return [
            'evaluation_version_id' => 'integer',
            'sort_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function evaluationVersion(): BelongsTo
    {
        return $this->belongsTo(EvaluationVersion::class, 'evaluation_version_id', 'id');
    }

    public function evaluationQuestions(): HasMany
    {
        return $this->hasMany(EvaluationQuestion::class, 'evaluation_question_group_id', 'id');
    }
}
