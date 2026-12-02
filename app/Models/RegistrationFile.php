<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RegistrationFile extends MritcongModel
{
    protected $table = 'registration_files';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'registration_id' => 'integer',
            'size_bytes' => 'integer',
            'uploaded_by' => 'integer',
            'uploaded_at' => 'immutable_datetime',
        ];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'registration_id', 'id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by', 'id');
    }

    public function participantRevisions(): HasMany
    {
        return $this->hasMany(ParticipantRevision::class, 'evidence_file_id', 'id');
    }

    public function paymentClaims(): HasMany
    {
        return $this->hasMany(PaymentClaim::class, 'receipt_file_id', 'id');
    }

    public function registrationPolicyAcknowledgments(): HasMany
    {
        return $this->hasMany(RegistrationPolicyAcknowledgment::class, 'evidence_file_id', 'id');
    }
}
