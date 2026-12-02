<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends MritcongModel
{
    protected $table = 'attendance_records';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'congress_edition_id' => 'integer',
            'registration_id' => 'integer',
            'participant_id' => 'integer',
            'occupant_version' => 'integer',
            'qr_credential_id' => 'integer',
            'scan_request_id' => 'integer',
            'recorded_by' => 'integer',
            'checked_in_at' => 'immutable_datetime',
            'recorded_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'voided_by' => 'integer',
        ];
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by', 'id');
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

    public function qrCredential(): BelongsTo
    {
        return $this->belongsTo(QrCredential::class, 'qr_credential_id', 'id');
    }

    public function scanRequest(): BelongsTo
    {
        return $this->belongsTo(AttendanceScanRequest::class, 'scan_request_id', 'id');
    }

    public function congressEdition(): BelongsTo
    {
        return $this->belongsTo(CongressEdition::class, 'congress_edition_id', 'id');
    }

    public function evaluationSubmissions(): HasMany
    {
        return $this->hasMany(EvaluationSubmission::class, 'attendance_record_id', 'id');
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
