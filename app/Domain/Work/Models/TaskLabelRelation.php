<?php

namespace App\Domain\Work\Models;

use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Relations\Pivot;

class TaskLabelRelation extends Pivot
{
    use BelongsToCompany;

    protected $table = 'task_label_relations';

    public $timestamps = false;

    public $incrementing = false;
}
