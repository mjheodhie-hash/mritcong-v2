<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationPolicyAcknowledgment extends MritcongModel
{
    protected $table = 'registration_policy_acknowledgments';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'registration_id' => 'integer',
            'edition_setting_id' => 'integer',
            'evidence_file_id' => 'integer',
            'recorded_by' => 'integer',
            'acknowledged_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by', 'id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'registration_id', 'id');
    }

    public function evidenceFile(): BelongsTo
    {
        return $this->belongsTo(RegistrationFile::class, 'evidence_file_id', 'id');
    }

    public function editionSetting(): BelongsTo
    {
        return $this->belongsTo(EditionSetting::class, 'edition_setting_id', 'id');
    }
}
