<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EditionPaymentMethod extends MritcongModel
{
    protected $table = 'edition_payment_methods';

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'edition_setting_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function editionSetting(): BelongsTo
    {
        return $this->belongsTo(EditionSetting::class, 'edition_setting_id', 'id');
    }

    public function paymentClaims(): HasMany
    {
        return $this->hasMany(PaymentClaim::class, 'edition_payment_method_id', 'id');
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'edition_payment_method_id', 'id');
    }

    public function competitionPaymentClaims(): HasMany
    {
        return $this->hasMany(CompetitionPaymentClaim::class, 'edition_payment_method_id', 'id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_active'), true);
    }
}
