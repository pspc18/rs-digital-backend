<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessProfile extends Model
{
    protected $fillable = [
        'business_id',
        'description',
        'target_audience',
        'location',
        'market',
        'brand_tone',
        'primary_language',
        'website_url',
        'brand_colors',
        'guidelines',
    ];

    protected function casts(): array
    {
        return [
            'brand_colors' => 'array',
            'guidelines' => 'array',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
