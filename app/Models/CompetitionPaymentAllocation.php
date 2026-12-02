<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitionPaymentAllocation extends MritcongModel
{
    protected $table = 'competition_payment_allocations';

    protected function casts(): array
    {
        return [
            'payment_transaction_id' => 'integer',
            'competition_registration_id' => 'integer',
            'congress_edition_id' => 'integer',
            'competition_payment_claim_id' => 'integer',
            'amount_centavos' => 'integer',
            'allocated_by' => 'integer',
            'allocated_at' => 'immutable_datetime',
            'reversed_by' => 'integer',
            'reversed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function congressEdition(): BelongsTo
    {
        return $this->belongsTo(CongressEdition::class, 'congress_edition_id', 'id');
    }

    public function allocatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_by', 'id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by', 'id');
    }

    public function paymentTransaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class, 'payment_transaction_id', 'id');
    }

    public function competitionRegistration(): BelongsTo
    {
        return $this->belongsTo(CompetitionRegistration::class, 'competition_registration_id', 'id');
    }

    public function competitionPaymentClaim(): BelongsTo
    {
        return $this->belongsTo(CompetitionPaymentClaim::class, 'competition_payment_claim_id', 'id');
    }

    public function scopeForEdition(Builder $query, int $editionId): Builder
    {
        return $query->where($this->qualifyColumn('congress_edition_id'), $editionId);
    }

    public function scopeNotReversed(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('reversed_at'));
    }
}
