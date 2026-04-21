<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TapLog extends Model
{
    protected $fillable = [
        'uid_rfid',
        'device_id',
        'result',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uid_rfid', 'uid_rfid');
    }
}
