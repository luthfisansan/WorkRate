<?php

namespace App\Domain\Work\Models;

use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\TaskLabelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TaskLabel extends Model
{
    /** @use HasFactory<TaskLabelFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'name',
        'color',
    ];

    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_label_relations', 'task_label_id', 'task_id')
            ->using(TaskLabelRelation::class);
    }

    protected static function newFactory(): TaskLabelFactory
    {
        return TaskLabelFactory::new();
    }
}
