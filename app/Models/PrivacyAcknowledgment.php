<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrivacyAcknowledgment extends MritcongModel
{
    protected $table = 'privacy_acknowledgments';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'acknowledged_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'privacy_policy_id' => 'integer',
            'user_id' => 'integer',
            'congress_edition_id' => 'integer',
            'recorded_by' => 'integer',
        ];
    }

    public function privacyPolicy(): BelongsTo
    {
        return $this->belongsTo(PrivacyPolicy::class, 'privacy_policy_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function congressEdition(): BelongsTo
    {
        return $this->belongsTo(CongressEdition::class, 'congress_edition_id', 'id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by', 'id');
    }

    public function scopeForEdition(Builder $query, int $editionId): Builder
    {
        return $query->where($this->qualifyColumn('congress_edition_id'), $editionId);
    }
}
