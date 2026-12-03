<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $statements = [
            'CREATE INDEX IF NOT EXISTS employees_company_dept_idx ON employees (company_id, department_id)',
            'CREATE INDEX IF NOT EXISTS employees_company_pos_idx ON employees (company_id, position_id)',
            'CREATE INDEX IF NOT EXISTS employee_supervisors_company_sup_dates_idx ON employee_supervisors (company_id, supervisor_id, effective_from, effective_until)',
            'CREATE INDEX IF NOT EXISTS task_assignments_company_emp_task_idx ON task_assignments (company_id, employee_id, task_id)',
            'CREATE INDEX IF NOT EXISTS audit_logs_company_action_created_idx ON audit_logs (company_id, action, created_at)',
            'CREATE INDEX IF NOT EXISTS audit_logs_company_type_created_idx ON audit_logs (company_id, auditable_type, created_at)',
        ];

        foreach ($statements as $sql) {
            DB::statement($sql);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $indexes = [
            'employees_company_dept_idx',
            'employees_company_pos_idx',
            'employee_supervisors_company_sup_dates_idx',
            'task_assignments_company_emp_task_idx',
            'audit_logs_company_action_created_idx',
            'audit_logs_company_type_created_idx',
        ];

        foreach ($indexes as $index) {
            DB::statement("DROP INDEX IF EXISTS {$index}");
        }
    }
};
