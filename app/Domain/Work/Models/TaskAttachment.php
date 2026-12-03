<?php

namespace App\Domain\Work\Models;

use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAttachment extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'task_id',
        'uploaded_by',
        'file_path',
        'original_name',
        'mime_type',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'uploaded_by');
    }
}
