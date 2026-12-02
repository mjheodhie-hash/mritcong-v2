<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QrCredential extends MritcongModel
{
    protected $table = 'qr_credentials';

    public $timestamps = false;

    protected $hidden = ['token_hash', 'token_ciphertext'];

    protected function casts(): array
    {
        return [
            'registration_id' => 'integer',
            'congress_edition_id' => 'integer',
            'participant_id' => 'integer',
            'occupant_version' => 'integer',
            'token_ciphertext' => 'encrypted',
            'issued_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'issued_by' => 'integer',
            'revoked_at' => 'immutable_datetime',
            'revoked_by' => 'integer',
        ];
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by', 'id');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by', 'id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'registration_id', 'id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'participant_id', 'id');
    }

    public function congressEdition(): BelongsTo
    {
        return $this->belongsTo(CongressEdition::class, 'congress_edition_id', 'id');
    }

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'qr_credential_id', 'id');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'qr_credential_id', 'id');
    }

    public function scopeForEdition(Builder $query, int $editionId): Builder
    {
        return $query->where($this->qualifyColumn('congress_edition_id'), $editionId);
    }

    public function scopeNotRevoked(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('revoked_at'));
    }
}
