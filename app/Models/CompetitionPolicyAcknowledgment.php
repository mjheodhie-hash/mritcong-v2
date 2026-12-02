<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitionPolicyAcknowledgment extends MritcongModel
{
    protected $table = 'competition_policy_acknowledgments';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'competition_registration_id' => 'integer',
            'competition_version_id' => 'integer',
            'evidence_submission_id' => 'integer',
            'recorded_by' => 'integer',
            'acknowledged_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by', 'id');
    }

    public function competitionRegistration(): BelongsTo
    {
        return $this->belongsTo(CompetitionRegistration::class, 'competition_registration_id', 'id');
    }

    public function evidenceSubmission(): BelongsTo
    {
        return $this->belongsTo(CompetitionSubmission::class, 'evidence_submission_id', 'id');
    }

    public function competitionVersion(): BelongsTo
    {
        return $this->belongsTo(CompetitionVersion::class, 'competition_version_id', 'id');
    }
}
