<?php

namespace App\Models\Concerns;

use App\Enums\AccountType;
use App\Models\EditionMembership;
use App\Models\PrivacyAcknowledgment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasMritcongPersonnel
{
    public function editionMemberships(): HasMany
    {
        return $this->hasMany(EditionMembership::class, 'user_id', 'id');
    }

    public function privacyAcknowledgments(): HasMany
    {
        return $this->hasMany(PrivacyAcknowledgment::class, 'user_id', 'id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_active'), true);
    }

    public function isActiveSuperAdmin(): bool
    {
        return $this->is_active === true && $this->account_type === AccountType::SuperAdmin;
    }
}
