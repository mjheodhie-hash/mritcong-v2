<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAllocation extends MritcongModel
{
    protected $table = 'payment_allocations';

    protected function casts(): array
    {
        return [
            'payment_transaction_id' => 'integer',
            'registration_id' => 'integer',
            'congress_edition_id' => 'integer',
            'payment_claim_id' => 'integer',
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

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'registration_id', 'id');
    }

    public function paymentClaim(): BelongsTo
    {
        return $this->belongsTo(PaymentClaim::class, 'payment_claim_id', 'id');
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
