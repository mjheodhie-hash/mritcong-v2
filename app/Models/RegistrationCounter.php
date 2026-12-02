<?php

namespace App\Models;


class RegistrationCounter extends MritcongModel
{
    protected $table = 'registration_counters';

    protected $primaryKey = 'kind';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $visible = ['kind'];

    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
