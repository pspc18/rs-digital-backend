<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SocialAccount extends Model
{
    use HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'business_id',
        'provider',
        'platform',
        'platform_account_id',
        'account_name',
        'access_token_encrypted',
        'token_expires_at',
        'status',
        'eligibility_notes',
        'metadata',
    ];

    protected $hidden = [
        'access_token_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'token_expires_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(SocialAccountPermission::class);
    }
}
