<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

class AppNotification extends Model
{
    use HasUuid;

    protected $table = 'notifications';

    protected $fillable = [
        'uuid',
        'user_id',
        'business_id',
        'type',
        'title',
        'body',
        'data',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
        ];
    }
}
