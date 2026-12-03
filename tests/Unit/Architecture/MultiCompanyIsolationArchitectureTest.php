<?php

namespace Tests\Unit\Architecture;

use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Identity\Models\Role;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use App\Domain\Reporting\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use Tests\TestCase;

class MultiCompanyIsolationArchitectureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Model yang memang bersifat lintas perusahaan / platform-nullable sehingga tidak memakai BelongsToCompany.
     *
     * @var list<class-string<Model>>
     */
    private const BELONGS_TO_COMPANY_EXCEPTIONS = [
        CompanyUser::class,
        Role::class,
        AuditLog::class,
    ];

    public function test_every_model_for_a_table_with_company_id_uses_belongs_to_company(): void
    {
        $modelFiles = File::glob(app_path('Domain/*/Models/*.php'));
        $this->assertNotEmpty($modelFiles);

        $tablesWithCompanyId = collect(DB::select("
            SELECT table_name
            FROM information_schema.columns
            WHERE table_schema = 'public' AND column_name = 'company_id'
        "))->pluck('table_name')->all();

        $violations = [];
        $fillableViolations = [];

        foreach ($modelFiles as $file) {
            $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file);
            $normalized = str_replace(['/', '\\', '.php'], ['\\', '\\', ''], $relative);
            $class = preg_replace('/^app\\\\/', 'App\\', $normalized);

            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || ! $reflection->isSubclassOf(Model::class)) {
                continue;
            }

            /** @var Model $instance */
            $instance = $reflection->newInstanceWithoutConstructor();
            $table = $instance->getTable();

            if (! in_array($table, $tablesWithCompanyId, true)) {
                continue;
            }

            $traits = class_uses_recursive($class);
            $usesTrait = in_array(BelongsToCompany::class, $traits, true);

            if (! $usesTrait && ! in_array($class, self::BELONGS_TO_COMPANY_EXCEPTIONS, true)) {
                $violations[] = "{$class} (tabel {$table})";
            }

            if ($usesTrait && in_array('company_id', $instance->getFillable(), true)) {
                $fillableViolations[] = "{$class}::\$fillable memuat company_id";
            }
        }

        $this->assertSame(
            [],
            $violations,
            'Model berikut memiliki kolom company_id tetapi tidak memakai BelongsToCompany: '.implode(', ', $violations),
        );

        $this->assertSame(
            [],
            $fillableViolations,
            'Model BelongsToCompany tidak boleh memasukkan company_id ke $fillable: '.implode(', ', $fillableViolations),
        );
    }

    public function test_every_table_with_company_id_has_an_index_starting_with_company_id(): void
    {
        $tables = collect(DB::select("
            SELECT table_name
            FROM information_schema.columns
            WHERE table_schema = 'public' AND column_name = 'company_id'
            ORDER BY table_name
        "))->pluck('table_name');

        $this->assertNotEmpty($tables);

        $missingIndexTables = [];

        foreach ($tables as $table) {
            $indexes = DB::select("
                SELECT indexname, indexdef
                FROM pg_indexes
                WHERE schemaname = 'public' AND tablename = ?
            ", [$table]);

            $hasLeadingCompanyIndex = false;
            foreach ($indexes as $index) {
                if (preg_match('/\(\s*company_id\b/i', (string) $index->indexdef) === 1) {
                    $hasLeadingCompanyIndex = true;

                    break;
                }
            }

            if (! $hasLeadingCompanyIndex) {
                $missingIndexTables[] = $table;
            }
        }

        $this->assertSame(
            [],
            $missingIndexTables,
            'Tabel berikut memiliki company_id tetapi tidak memiliki index berawalan company_id: '.implode(', ', $missingIndexTables),
        );
    }

    public function test_child_tables_referencing_company_owned_parents_use_composite_foreign_keys(): void
    {
        $companyTables = collect(DB::select("
            SELECT table_name
            FROM information_schema.columns
            WHERE table_schema = 'public' AND column_name = 'company_id'
            ORDER BY table_name
        "))->pluck('table_name')->all();

        $nonCompositeChildFks = [];

        foreach ($companyTables as $table) {
            $fks = DB::select("
                SELECT
                    c.conname,
                    pg_get_constraintdef(c.oid) AS definition,
                    rf.relname AS referenced_table
                FROM pg_constraint c
                JOIN pg_class t ON t.oid = c.conrelid
                JOIN pg_class rf ON rf.oid = c.confrelid
                WHERE t.relname = ? AND c.contype = 'f'
            ", [$table]);

            foreach ($fks as $fk) {
                if (! in_array($fk->referenced_table, $companyTables, true)) {
                    continue;
                }

                // Setiap FK dari tabel tenant ke induk bertenant wajib menyertakan company_id secara komposit
                if (preg_match('/FOREIGN KEY\s*\(\s*company_id\s*,/i', $fk->definition) !== 1) {
                    $nonCompositeChildFks[] = "{$table}.{$fk->conname} -> {$fk->referenced_table} ({$fk->definition})";
                }
            }
        }

        $this->assertSame(
            [],
            $nonCompositeChildFks,
            'Ditemukan FK tabel anak ke tabel tenant yang belum komposit (company_id, ...): '.implode('; ', $nonCompositeChildFks),
        );
    }
}
