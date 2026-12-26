<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsLog extends Model
{
    protected $fillable = [
        'provider',
        'phone_masked',
        'purpose',
        'status',
        'provider_message_id',
        'error_message',
    ];
}
