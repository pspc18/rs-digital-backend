<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublishedPost extends Model
{
    protected $fillable = [
        'publishing_job_id',
        'social_account_id',
        'content_item_id',
        'platform_post_id',
        'permalink',
        'metrics',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'metrics' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }
}
