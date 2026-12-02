<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParticipantRevision extends MritcongModel
{
    protected $table = 'participant_revisions';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'participant_id' => 'integer',
            'registration_id' => 'integer',
            'revision_number' => 'integer',
            'previous_occupant_version' => 'integer',
            'new_occupant_version' => 'integer',
            'before_values' => 'array',
            'after_values' => 'array',
            'changed_by' => 'integer',
            'evidence_file_id' => 'integer',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by', 'id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'participant_id', 'id');
    }

    public function evidenceFile(): BelongsTo
    {
        return $this->belongsTo(RegistrationFile::class, 'evidence_file_id', 'id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'registration_id', 'id');
    }
}
