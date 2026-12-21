<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Approval extends Model
{
    protected $fillable = [
        'content_item_id',
        'content_version_id',
        'reviewer_user_id',
        'decision',
        'notes',
        'selected_platforms',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'selected_platforms' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }
}
