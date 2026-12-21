<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MediaAsset extends Model
{
    use HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'business_id',
        'uploaded_by',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size_bytes',
        'width',
        'height',
        'duration_seconds',
        'type',
        'visibility',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
