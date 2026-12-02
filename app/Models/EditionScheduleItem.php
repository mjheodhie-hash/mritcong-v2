<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EditionScheduleItem extends MritcongModel
{
    protected $table = 'edition_schedule_items';

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_visible' => 'boolean',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'edition_setting_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function editionSetting(): BelongsTo
    {
        return $this->belongsTo(EditionSetting::class, 'edition_setting_id', 'id');
    }
}
