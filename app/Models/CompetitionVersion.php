<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitionVersion extends MritcongModel
{
    protected $table = 'competition_versions';

    protected function casts(): array
    {
        return [
            'competition_id' => 'integer',
            'congress_edition_id' => 'integer',
            'version' => 'integer',
            'min_members' => 'integer',
            'max_members' => 'integer',
            'coach_required' => 'boolean',
            'fee_centavos' => 'integer',
            'entry_capacity' => 'integer',
            'registration_opens_at' => 'immutable_datetime',
            'registration_closes_at' => 'immutable_datetime',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'substitution_enabled' => 'boolean',
            'substitution_closes_at' => 'immutable_datetime',
            'eligibility_rules' => 'array',
            'form_fields' => 'array',
            'submission_requirements' => 'array',
            'status' => \App\Enums\PublicationStatus::class,
            'created_by' => 'integer',
            'published_by' => 'integer',
            'published_at' => 'immutable_datetime',
            'retired_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function congressEdition(): BelongsTo
    {
        return $this->belongsTo(CongressEdition::class, 'congress_edition_id', 'id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by', 'id');
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class, 'competition_id', 'id');
    }

    public function competitionRegistrations(): HasMany
    {
        return $this->hasMany(CompetitionRegistration::class, 'competition_version_id', 'id');
    }

    public function competitionPolicyAcknowledgments(): HasMany
    {
        return $this->hasMany(CompetitionPolicyAcknowledgment::class, 'competition_version_id', 'id');
    }

    public function scopeForEdition(Builder $query, int $editionId): Builder
    {
        return $query->where($this->qualifyColumn('congress_edition_id'), $editionId);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), 'published');
    }
}
