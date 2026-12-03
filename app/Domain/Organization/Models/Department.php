<?php

namespace App\Domain\Organization\Models;

use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\DepartmentFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Department extends Model
{
    /** @use HasFactory<DepartmentFactory> */
    use BelongsToCompany, HasFactory, SoftDeletes;

    protected $fillable = [
        'parent_id',
        'name',
        'code',
    ];

    protected static function booted(): void
    {
        static::saving(function (Department $department): void {
            if ($department->parent_id === null) {
                return;
            }

            if ($department->exists && (int) $department->parent_id === (int) $department->id) {
                throw new DomainException('Departemen tidak dapat menjadi induk bagi dirinya sendiri.');
            }

            if ($department->exists && in_array((int) $department->parent_id, $department->descendantIds(), true)) {
                throw new DomainException('Departemen induk tidak boleh berasal dari turunan departemen ini (siklus hierarki).');
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /**
     * @return list<int>
     */
    public function descendantIds(): array
    {
        if (! $this->exists) {
            return [];
        }

        $all = self::query()->get(['id', 'parent_id'])->groupBy('parent_id');
        $descendants = [];
        $queue = [(int) $this->id];

        while ($queue !== []) {
            $currentId = array_shift($queue);

            foreach ($all->get($currentId, collect()) as $child) {
                $childId = (int) $child->id;
                if (! in_array($childId, $descendants, true)) {
                    $descendants[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $descendants;
    }

    /**
     * Bangun daftar pohon departemen (flat ordered list dengan depth) untuk perusahaan aktif.
     *
     * @return Collection<int, array{department: Department, depth: int}>
     */
    public static function treeForActiveCompany(?string $search = null): Collection
    {
        $departments = self::query()
            ->with('parent:id,name,code')
            ->withCount('employees')
            ->orderBy('name')
            ->get();

        $searchNeedle = Str::lower(trim((string) $search));

        if ($searchNeedle !== '') {
            return $departments
                ->filter(static fn (Department $dept): bool => Str::contains(Str::lower($dept->name), $searchNeedle)
                    || Str::contains(Str::lower($dept->code), $searchNeedle))
                ->values()
                ->map(static fn (Department $dept): array => [
                    'department' => $dept,
                    'depth' => 0,
                ]);
        }

        $byParent = $departments->groupBy(static fn (Department $dept): int => (int) ($dept->parent_id ?? 0));
        $existingIds = $departments->pluck('id')->all();

        $rows = collect();

        $walk = function (int $parentId, int $depth) use (&$walk, $byParent, $rows): void {
            foreach ($byParent->get($parentId, collect()) as $department) {
                $rows->push([
                    'department' => $department,
                    'depth' => $depth,
                ]);
                $walk((int) $department->id, $depth + 1);
            }
        };

        $walk(0, 0);

        // Sertakan node yatim bila induknya sudah di-soft-delete
        foreach ($departments as $department) {
            if ($department->parent_id !== null && ! in_array($department->parent_id, $existingIds, true)) {
                $rows->push([
                    'department' => $department,
                    'depth' => 0,
                ]);
            }
        }

        return $rows;
    }

    protected static function newFactory(): DepartmentFactory
    {
        return DepartmentFactory::new();
    }
}
