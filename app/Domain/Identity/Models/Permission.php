<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Permission extends Model
{
    public const PLATFORM_ACCESS_ALL_COMPANIES = 'platform.access_all_companies';

    protected $fillable = [
        'name',
        'code',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions');
    }

    public function moduleKey(): string
    {
        return Str::before($this->code, '.');
    }
}
