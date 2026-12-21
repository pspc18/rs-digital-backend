<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationPreference extends Model
{
    protected $fillable = [
        'user_id',
        'push_enabled',
        'generation_alerts',
        'approval_alerts',
        'publishing_alerts',
    ];

    protected function casts(): array
    {
        return [
            'push_enabled' => 'boolean',
            'generation_alerts' => 'boolean',
            'approval_alerts' => 'boolean',
            'publishing_alerts' => 'boolean',
        ];
    }
}
