<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvaluationAccessExtension extends MritcongModel
{
    protected $table = 'evaluation_access_extensions';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'congress_edition_id' => 'integer',
            'registration_id' => 'integer',
            'participant_id' => 'integer',
            'occupant_version' => 'integer',
            'evaluation_version_id' => 'integer',
            'granted_by' => 'integer',
            'granted_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'revoked_by' => 'integer',
        ];
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by', 'id');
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

    public function evaluationVersion(): BelongsTo
    {
        return $this->belongsTo(EvaluationVersion::class, 'evaluation_version_id', 'id');
    }

    public function congressEdition(): BelongsTo
    {
        return $this->belongsTo(CongressEdition::class, 'congress_edition_id', 'id');
    }

    public function evaluationSubmissions(): HasMany
    {
        return $this->hasMany(EvaluationSubmission::class, 'evaluation_access_extension_id', 'id');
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
