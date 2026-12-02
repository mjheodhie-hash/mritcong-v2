<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EditionSetting extends MritcongModel
{
    protected $table = 'edition_settings';

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'regular_fee_centavos' => 'integer',
            'early_bird_fee_centavos' => 'integer',
            'minimum_bulk_size' => 'integer',
            'maximum_bulk_size' => 'integer',
            'promo_paid_slots' => 'integer',
            'promo_free_slots' => 'integer',
            'roster_max_bytes' => 'integer',
            'receipt_max_bytes' => 'integer',
            'supporting_document_max_bytes' => 'integer',
            'image_max_bytes' => 'integer',
            'roster_max_rows' => 'integer',
            'public_individual_enabled' => 'boolean',
            'public_bulk_enabled' => 'boolean',
            'public_competition_enabled' => 'boolean',
            'internal_participant_enabled' => 'boolean',
            'internal_competition_enabled' => 'boolean',
            'walk_in_enabled' => 'boolean',
            'allow_other_institutions' => 'boolean',
            'early_bird_enabled' => 'boolean',
            'bulk_promo_enabled' => 'boolean',
            'early_bird_bulk_promo_stackable' => 'boolean',
            'individual_substitution_enabled' => 'boolean',
            'bulk_substitution_enabled' => 'boolean',
            'payment_resubmission_enabled' => 'boolean',
            'attendance_enabled' => 'boolean',
            'evaluation_enabled' => 'boolean',
            'certificate_generation_enabled' => 'boolean',
            'certificate_delivery_enabled' => 'boolean',
            'approval_email_enabled' => 'boolean',
            'individual_opens_at' => 'immutable_datetime',
            'individual_closes_at' => 'immutable_datetime',
            'bulk_opens_at' => 'immutable_datetime',
            'bulk_closes_at' => 'immutable_datetime',
            'competition_opens_at' => 'immutable_datetime',
            'competition_closes_at' => 'immutable_datetime',
            'early_bird_starts_at' => 'immutable_datetime',
            'early_bird_ends_at' => 'immutable_datetime',
            'substitution_closes_at' => 'immutable_datetime',
            'attendance_opens_at' => 'immutable_datetime',
            'attendance_closes_at' => 'immutable_datetime',
            'evaluation_opens_at' => 'immutable_datetime',
            'evaluation_closes_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'retired_at' => 'immutable_datetime',
            'participant_fields' => 'array',
            'bulk_registration_options' => 'array',
            'competition_options' => 'array',
            'attendance_options' => 'array',
            'evaluation_options' => 'array',
            'certificate_options' => 'array',
            'email_options' => 'array',
            'status' => \App\Enums\PublicationStatus::class,
            'congress_edition_id' => 'integer',
            'created_by' => 'integer',
            'published_by' => 'integer',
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

    public function editionPaymentMethods(): HasMany
    {
        return $this->hasMany(EditionPaymentMethod::class, 'edition_setting_id', 'id');
    }

    public function editionScheduleItems(): HasMany
    {
        return $this->hasMany(EditionScheduleItem::class, 'edition_setting_id', 'id');
    }

    public function editionInstitutions(): HasMany
    {
        return $this->hasMany(EditionInstitution::class, 'edition_setting_id', 'id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class, 'edition_setting_id', 'id');
    }

    public function registrationPolicyAcknowledgments(): HasMany
    {
        return $this->hasMany(RegistrationPolicyAcknowledgment::class, 'edition_setting_id', 'id');
    }

    public function competitionRegistrations(): HasMany
    {
        return $this->hasMany(CompetitionRegistration::class, 'edition_setting_id', 'id');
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
