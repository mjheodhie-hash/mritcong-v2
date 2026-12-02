<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EditionInstitution extends MritcongModel
{
    protected $table = 'edition_institutions';

    protected function casts(): array
    {
        return [
            'is_eligible' => 'boolean',
            'edition_setting_id' => 'integer',
            'institution_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function editionSetting(): BelongsTo
    {
        return $this->belongsTo(EditionSetting::class, 'edition_setting_id', 'id');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id', 'id');
    }
}
