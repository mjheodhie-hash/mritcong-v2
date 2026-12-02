<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Certificate extends MritcongModel
{
    protected $table = 'certificates';

    protected $hidden = ['verification_token_hash', 'verification_token_ciphertext'];

    protected function casts(): array
    {
        return [
            'congress_edition_id' => 'integer',
            'registration_id' => 'integer',
            'participant_id' => 'integer',
            'occupant_version' => 'integer',
            'evaluation_submission_id' => 'integer',
            'certificate_template_id' => 'integer',
            'version' => 'integer',
            'render_snapshot' => 'array',
            'verification_token_ciphertext' => 'encrypted',
            'status' => \App\Enums\CertificateStatus::class,
            'file_size_bytes' => 'integer',
            'generation_attempts' => 'integer',
            'last_attempt_at' => 'immutable_datetime',
            'issued_at' => 'immutable_datetime',
            'requested_by' => 'integer',
            'revoked_at' => 'immutable_datetime',
            'revoked_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by', 'id');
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

    public function evaluationSubmission(): BelongsTo
    {
        return $this->belongsTo(EvaluationSubmission::class, 'evaluation_submission_id', 'id');
    }

    public function certificateTemplate(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'certificate_template_id', 'id');
    }

    public function congressEdition(): BelongsTo
    {
        return $this->belongsTo(CongressEdition::class, 'congress_edition_id', 'id');
    }

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'certificate_id', 'id');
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
