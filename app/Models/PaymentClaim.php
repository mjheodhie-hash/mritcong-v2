<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentClaim extends MritcongModel
{
    protected $table = 'payment_claims';

    protected function casts(): array
    {
        return [
            'registration_id' => 'integer',
            'edition_payment_method_id' => 'integer',
            'receipt_file_id' => 'integer',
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

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'registration_id', 'id');
    }

    public function editionPaymentMethod(): BelongsTo
    {
        return $this->belongsTo(EditionPaymentMethod::class, 'edition_payment_method_id', 'id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'id');
    }

    public function receiptFile(): BelongsTo
    {
        return $this->belongsTo(RegistrationFile::class, 'receipt_file_id', 'id');
    }

    public function previousClaim(): BelongsTo
    {
        return $this->belongsTo(PaymentClaim::class, 'previous_claim_id', 'id');
    }

    public function paymentClaims(): HasMany
    {
        return $this->hasMany(PaymentClaim::class, 'previous_claim_id', 'id');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'payment_claim_id', 'id');
    }
}
