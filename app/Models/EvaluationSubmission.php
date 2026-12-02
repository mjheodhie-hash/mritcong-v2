<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvaluationSubmission extends MritcongModel
{
    protected $table = 'evaluation_submissions';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'congress_edition_id' => 'integer',
            'registration_id' => 'integer',
            'participant_id' => 'integer',
            'occupant_version' => 'integer',
            'attendance_record_id' => 'integer',
            'evaluation_version_id' => 'integer',
            'participant_access_credential_id' => 'integer',
            'evaluation_access_extension_id' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'voided_by' => 'integer',
        ];
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by', 'id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'registration_id', 'id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'participant_id', 'id');
    }

    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id', 'id');
    }

    public function evaluationVersion(): BelongsTo
    {
        return $this->belongsTo(EvaluationVersion::class, 'evaluation_version_id', 'id');
    }

    public function participantAccessCredential(): BelongsTo
    {
        return $this->belongsTo(ParticipantAccessCredential::class, 'participant_access_credential_id', 'id');
    }

    public function evaluationAccessExtension(): BelongsTo
    {
        return $this->belongsTo(EvaluationAccessExtension::class, 'evaluation_access_extension_id', 'id');
    }

    public function congressEdition(): BelongsTo
    {
        return $this->belongsTo(CongressEdition::class, 'congress_edition_id', 'id');
    }

    public function evaluationAnswers(): HasMany
    {
        return $this->hasMany(EvaluationAnswer::class, 'evaluation_submission_id', 'id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class, 'evaluation_submission_id', 'id');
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
