<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitionPaymentClaim extends MritcongModel
{
    protected $table = 'competition_payment_claims';

    protected function casts(): array
    {
        return [
            'competition_registration_id' => 'integer',
            'edition_payment_method_id' => 'integer',
            'receipt_submission_id' => 'integer',
            'submitted_amount_centavos' => 'integer',
            'reported_paid_at' => 'immutable_datetime',
            'previous_claim_id' => 'integer',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function competitionRegistration(): BelongsTo
    {
        return $this->belongsTo(CompetitionRegistration::class, 'competition_registration_id', 'id');
    }

    public function editionPaymentMethod(): BelongsTo
    {
        return $this->belongsTo(EditionPaymentMethod::class, 'edition_payment_method_id', 'id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'id');
    }

    public function receiptSubmission(): BelongsTo
    {
        return $this->belongsTo(CompetitionSubmission::class, 'receipt_submission_id', 'id');
    }

    public function previousClaim(): BelongsTo
    {
        return $this->belongsTo(CompetitionPaymentClaim::class, 'previous_claim_id', 'id');
    }

    public function competitionPaymentClaims(): HasMany
    {
        return $this->hasMany(CompetitionPaymentClaim::class, 'previous_claim_id', 'id');
    }

    public function competitionPaymentAllocations(): HasMany
    {
        return $this->hasMany(CompetitionPaymentAllocation::class, 'competition_payment_claim_id', 'id');
    }
}
