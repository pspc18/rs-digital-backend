<?php

namespace App\Models;

use App\Enums\ContentStatus;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContentItem extends Model
{
    use HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'business_id',
        'created_by',
        'generation_job_id',
        'title',
        'content_type',
        'status',
        'current_version_id',
        'scheduled_at',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ContentStatus::class,
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class, 'current_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ContentVersion::class)->orderByDesc('version_number');
    }

    public function mediaAssets(): BelongsToMany
    {
        return $this->belongsToMany(MediaAsset::class, 'content_media')
            ->withPivot(['role', 'sort_order'])
            ->withTimestamps();
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class)->orderByDesc('decided_at');
    }

    public function platforms(): HasMany
    {
        return $this->hasMany(ContentPlatform::class);
    }
}
