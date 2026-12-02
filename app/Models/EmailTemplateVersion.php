<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailTemplateVersion extends MritcongModel
{
    protected $table = 'email_template_versions';

    protected function casts(): array
    {
        return [
            'congress_edition_id' => 'integer',
            'version' => 'integer',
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

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'email_template_version_id', 'id');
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
