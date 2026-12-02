<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentTransaction extends MritcongModel
{
    protected $table = 'payment_transactions';

    protected function casts(): array
    {
        return [
            'congress_edition_id' => 'integer',
            'edition_payment_method_id' => 'integer',
            'verified_amount_centavos' => 'integer',
            'paid_at' => 'immutable_datetime',
            'verified_by' => 'integer',
            'verified_at' => 'immutable_datetime',
            'evidence_references' => 'array',
            'voided_by' => 'integer',
            'voided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function congressEdition(): BelongsTo
    {
        return $this->belongsTo(CongressEdition::class, 'congress_edition_id', 'id');
    }

    public function editionPaymentMethod(): BelongsTo
    {
        return $this->belongsTo(EditionPaymentMethod::class, 'edition_payment_method_id', 'id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by', 'id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by', 'id');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'payment_transaction_id', 'id');
    }

    public function competitionPaymentAllocations(): HasMany
    {
        return $this->hasMany(CompetitionPaymentAllocation::class, 'payment_transaction_id', 'id');
    }

    public function scopeForEdition(Builder $query, int $editionId): Builder
    {
        return $query->where($this->qualifyColumn('congress_edition_id'), $editionId);
    }

    public function scopeNotVoided(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('voided_at'));
    }
}
