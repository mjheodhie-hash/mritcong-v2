<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitionRegistration extends MritcongModel
{
    protected $table = 'competition_registrations';

    protected function casts(): array
    {
        return [
            'competition_id' => 'integer',
            'competition_version_id' => 'integer',
            'congress_edition_id' => 'integer',
            'edition_setting_id' => 'integer',
            'institution_id' => 'integer',
            'additional_fields' => 'array',
            'amount_due_centavos' => 'integer',
            'pricing_snapshot' => 'array',
            'encoded_by' => 'integer',
            'status' => \App\Enums\RegistrationStatus::class,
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

    public function competitionVersion(): BelongsTo
    {
        return $this->belongsTo(CompetitionVersion::class, 'competition_version_id', 'id');
    }

    public function editionSetting(): BelongsTo
    {
        return $this->belongsTo(EditionSetting::class, 'edition_setting_id', 'id');
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class, 'competition_id', 'id');
    }

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'competition_registration_id', 'id');
    }

    public function competitionMembers(): HasMany
    {
        return $this->hasMany(CompetitionMember::class, 'competition_registration_id', 'id');
    }

    public function competitionSubmissions(): HasMany
    {
        return $this->hasMany(CompetitionSubmission::class, 'competition_registration_id', 'id');
    }

    public function competitionPaymentClaims(): HasMany
    {
        return $this->hasMany(CompetitionPaymentClaim::class, 'competition_registration_id', 'id');
    }

    public function competitionPaymentAllocations(): HasMany
    {
        return $this->hasMany(CompetitionPaymentAllocation::class, 'competition_registration_id', 'id');
    }

    public function competitionPolicyAcknowledgments(): HasMany
    {
        return $this->hasMany(CompetitionPolicyAcknowledgment::class, 'competition_registration_id', 'id');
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
