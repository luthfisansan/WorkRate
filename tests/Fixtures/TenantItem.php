<?php

namespace Tests\Fixtures;

use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class TenantItem extends Model
{
    use BelongsToCompany;

    protected $table = 'test_tenant_items';

    protected $fillable = [
        'name',
    ];
}
