<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Registration extends MritcongModel
{
    protected $table = 'registrations';

    protected function casts(): array
    {
        return [
            'congress_edition_id' => 'integer',
            'edition_setting_id' => 'integer',
            'institution_id' => 'integer',
            'kind' => \App\Enums\RegistrationKind::class,
            'status' => \App\Enums\RegistrationStatus::class,
            'additional_fields' => 'array',
            'representative_is_authorized' => 'boolean',
            'participant_count' => 'integer',
            'paid_slots' => 'integer',
            'free_slots' => 'integer',
            'declared_faculty_count' => 'integer',
            'unit_fee_centavos' => 'integer',
            'gross_centavos' => 'integer',
            'discount_centavos' => 'integer',
            'amount_due_centavos' => 'integer',
            'pricing_snapshot' => 'array',
            'encoded_by' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function congressEdition(): BelongsTo
    {
        return $this->belongsTo(CongressEdition::class, 'congress_edition_id', 'id');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id', 'id');
    }

    public function encodedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'encoded_by', 'id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'id');
    }

    public function editionSetting(): BelongsTo
    {
        return $this->belongsTo(EditionSetting::class, 'edition_setting_id', 'id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class, 'registration_id', 'id');
    }

    public function registrationFiles(): HasMany
    {
        return $this->hasMany(RegistrationFile::class, 'registration_id', 'id');
    }

    public function participantRevisions(): HasMany
    {
        return $this->hasMany(ParticipantRevision::class, 'registration_id', 'id');
    }

    public function paymentClaims(): HasMany
    {
        return $this->hasMany(PaymentClaim::class, 'registration_id', 'id');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'registration_id', 'id');
    }

    public function registrationPolicyAcknowledgments(): HasMany
    {
        return $this->hasMany(RegistrationPolicyAcknowledgment::class, 'registration_id', 'id');
    }

    public function evaluationAccessExtensions(): HasMany
    {
        return $this->hasMany(EvaluationAccessExtension::class, 'registration_id', 'id');
    }

    public function evaluationSubmissions(): HasMany
    {
        return $this->hasMany(EvaluationSubmission::class, 'registration_id', 'id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class, 'registration_id', 'id');
    }

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'registration_id', 'id');
    }

    public function competitionMembers(): HasMany
    {
        return $this->hasMany(CompetitionMember::class, 'registration_id', 'id');
    }

    public function qrCredentials(): HasMany
    {
        return $this->hasMany(QrCredential::class, 'registration_id', 'id');
    }

    public function participantAccessCredentials(): HasMany
    {
        return $this->hasMany(ParticipantAccessCredential::class, 'registration_id', 'id');
    }

    public function representativeAccessCredentials(): HasMany
    {
        return $this->hasMany(RepresentativeAccessCredential::class, 'registration_id', 'id');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'registration_id', 'id');
    }

    public function scopeForEdition(Builder $query, int $editionId): Builder
    {
        return $query->where($this->qualifyColumn('congress_edition_id'), $editionId);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), 'approved');
    }
}
