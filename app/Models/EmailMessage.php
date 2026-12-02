<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailMessage extends MritcongModel
{
    protected $table = 'email_messages';

    protected $hidden = ['idempotency_key', 'payload_ciphertext', 'lease_token'];

    protected function casts(): array
    {
        return [
            'congress_edition_id' => 'integer',
            'email_template_version_id' => 'integer',
            'branding_version_id' => 'integer',
            'registration_id' => 'integer',
            'participant_id' => 'integer',
            'occupant_version' => 'integer',
            'competition_registration_id' => 'integer',
            'committee_invitation_id' => 'integer',
            'recipient_user_id' => 'integer',
            'certificate_id' => 'integer',
            'qr_credential_id' => 'integer',
            'participant_access_credential_id' => 'integer',
            'representative_access_credential_id' => 'integer',
            'payload_ciphertext' => 'encrypted:array',
            'payload_purged_at' => 'immutable_datetime',
            'status' => \App\Enums\EmailStatus::class,
            'available_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'lease_expires_at' => 'immutable_datetime',
            'attempt_count' => 'integer',
            'max_attempts' => 'integer',
            'accepted_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'bounced_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'requested_by' => 'integer',
            'resend_of_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function congressEdition(): BelongsTo
    {
        return $this->belongsTo(CongressEdition::class, 'congress_edition_id', 'id');
    }

    public function emailTemplateVersion(): BelongsTo
    {
        return $this->belongsTo(EmailTemplateVersion::class, 'email_template_version_id', 'id');
    }

    public function brandingVersion(): BelongsTo
    {
        return $this->belongsTo(BrandingVersion::class, 'branding_version_id', 'id');
    }

    public function committeeInvitation(): BelongsTo
    {
        return $this->belongsTo(CommitteeInvitation::class, 'committee_invitation_id', 'id');
    }

    public function recipientUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id', 'id');
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class, 'certificate_id', 'id');
    }

    public function qrCredential(): BelongsTo
    {
        return $this->belongsTo(QrCredential::class, 'qr_credential_id', 'id');
    }

    public function participantAccessCredential(): BelongsTo
    {
        return $this->belongsTo(ParticipantAccessCredential::class, 'participant_access_credential_id', 'id');
    }

    public function representativeAccessCredential(): BelongsTo
    {
        return $this->belongsTo(RepresentativeAccessCredential::class, 'representative_access_credential_id', 'id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by', 'id');
    }

    public function resendOf(): BelongsTo
    {
        return $this->belongsTo(EmailMessage::class, 'resend_of_id', 'id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'registration_id', 'id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'participant_id', 'id');
    }

    public function competitionRegistration(): BelongsTo
    {
        return $this->belongsTo(CompetitionRegistration::class, 'competition_registration_id', 'id');
    }

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'resend_of_id', 'id');
    }

    public function emailAttachments(): HasMany
    {
        return $this->hasMany(EmailAttachment::class, 'email_message_id', 'id');
    }

    public function emailDeliveryAttempts(): HasMany
    {
        return $this->hasMany(EmailDeliveryAttempt::class, 'email_message_id', 'id');
    }

    public function scopeForEdition(Builder $query, int $editionId): Builder
    {
        return $query->where($this->qualifyColumn('congress_edition_id'), $editionId);
    }
}
