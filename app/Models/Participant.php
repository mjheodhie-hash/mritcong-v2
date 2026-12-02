<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Participant extends MritcongModel
{
    protected $table = 'participants';

    protected function casts(): array
    {
        return [
            'registration_id' => 'integer',
            'slot_number' => 'integer',
            'occupant_version' => 'integer',
            'role' => \App\Enums\ParticipantRole::class,
            'additional_fields' => 'array',
            'fee_class' => \App\Enums\FeeClass::class,
            'slot_fee_centavos' => 'integer',
            'status' => \App\Enums\ParticipantStatus::class,
            'withdrawn_at' => 'immutable_datetime',
            'withdrawn_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'registration_id', 'id');
    }

    public function withdrawnBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'withdrawn_by', 'id');
    }

    public function participantRevisions(): HasMany
    {
        return $this->hasMany(ParticipantRevision::class, 'participant_id', 'id');
    }

    public function evaluationAccessExtensions(): HasMany
    {
        return $this->hasMany(EvaluationAccessExtension::class, 'participant_id', 'id');
    }

    public function evaluationSubmissions(): HasMany
    {
        return $this->hasMany(EvaluationSubmission::class, 'participant_id', 'id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class, 'participant_id', 'id');
    }

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'participant_id', 'id');
    }

    public function competitionMembers(): HasMany
    {
        return $this->hasMany(CompetitionMember::class, 'participant_id', 'id');
    }

    public function qrCredentials(): HasMany
    {
        return $this->hasMany(QrCredential::class, 'participant_id', 'id');
    }

    public function participantAccessCredentials(): HasMany
    {
        return $this->hasMany(ParticipantAccessCredential::class, 'participant_id', 'id');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'participant_id', 'id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), 'active');
    }
}
