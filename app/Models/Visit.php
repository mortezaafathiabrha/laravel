<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Visit extends Model
{
    protected $fillable = [
        'path',
        'ip_address',
        'user_agent',
        'message',
    ];
}
