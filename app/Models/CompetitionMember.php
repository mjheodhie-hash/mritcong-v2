<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitionMember extends MritcongModel
{
    protected $table = 'competition_members';

    protected function casts(): array
    {
        return [
            'competition_registration_id' => 'integer',
            'congress_edition_id' => 'integer',
            'participant_id' => 'integer',
            'registration_id' => 'integer',
            'occupant_version' => 'integer',
            'attendee_identity_id' => 'integer',
            'identity_linked_at' => 'immutable_datetime',
            'legacy_competition_identity_id' => 'integer',
            'position' => 'integer',
            'added_by' => 'integer',
            'added_at' => 'immutable_datetime',
            'removed_by' => 'integer',
            'removed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by', 'id');
    }

    public function removedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removed_by', 'id');
    }

    public function competitionRegistration(): BelongsTo
    {
        return $this->belongsTo(CompetitionRegistration::class, 'competition_registration_id', 'id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'participant_id', 'id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'registration_id', 'id');
    }

    public function congressEdition(): BelongsTo
    {
        return $this->belongsTo(CongressEdition::class, 'congress_edition_id', 'id');
    }

    public function scopeForEdition(Builder $query, int $editionId): Builder
    {
        return $query->where($this->qualifyColumn('congress_edition_id'), $editionId);
    }

    public function scopeNotRemoved(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('removed_at'));
    }
}
