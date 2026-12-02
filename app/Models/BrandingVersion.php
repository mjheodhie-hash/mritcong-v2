<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BrandingVersion extends MritcongModel
{
    protected $table = 'branding_versions';

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'published_at' => 'immutable_datetime',
            'retired_at' => 'immutable_datetime',
            'component_settings' => 'array',
            'email_branding' => 'array',
            'report_branding' => 'array',
            'public_content' => 'array',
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

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'branding_version_id', 'id');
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
