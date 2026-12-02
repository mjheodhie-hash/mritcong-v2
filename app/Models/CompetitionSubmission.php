<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitionSubmission extends MritcongModel
{
    protected $table = 'competition_submissions';

    protected function casts(): array
    {
        return [
            'competition_registration_id' => 'integer',
            'revision' => 'integer',
            'size_bytes' => 'integer',
            'sharing_confirmed_at' => 'immutable_datetime',
            'permissions_confirmed_at' => 'immutable_datetime',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'immutable_datetime',
            'uploaded_by' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'superseded_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function competitionRegistration(): BelongsTo
    {
        return $this->belongsTo(CompetitionRegistration::class, 'competition_registration_id', 'id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by', 'id');
    }

    public function competitionPaymentClaims(): HasMany
    {
        return $this->hasMany(CompetitionPaymentClaim::class, 'receipt_submission_id', 'id');
    }

    public function competitionPolicyAcknowledgments(): HasMany
    {
        return $this->hasMany(CompetitionPolicyAcknowledgment::class, 'evidence_submission_id', 'id');
    }

    public function scopeNotSuperseded(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('superseded_at'));
    }
}
