<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentVersion extends Model
{
    protected $fillable = [
        'content_item_id',
        'version_number',
        'caption',
        'hashtags',
        'script_text',
        'metadata',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'hashtags' => 'array',
            'metadata' => 'array',
        ];
    }

    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class);
    }
}
