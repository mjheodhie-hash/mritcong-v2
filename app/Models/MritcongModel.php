<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Internal models. Use explicit authorized resources for HTTP output. */
abstract class MritcongModel extends Model
{
    protected $guarded = ['*'];

    protected $visible = ['id'];
}
