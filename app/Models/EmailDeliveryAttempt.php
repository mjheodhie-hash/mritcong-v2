<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailDeliveryAttempt extends MritcongModel
{
    protected $table = 'email_delivery_attempts';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'email_message_id' => 'integer',
            'attempt_number' => 'integer',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'retryable' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function emailMessage(): BelongsTo
    {
        return $this->belongsTo(EmailMessage::class, 'email_message_id', 'id');
    }
}
