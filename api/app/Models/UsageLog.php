<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsageLog extends Model
{
    protected $fillable = [
        'business_id',
        'user_id',
        'resource_type',
        'units',
        'generation_job_id',
    ];
}
