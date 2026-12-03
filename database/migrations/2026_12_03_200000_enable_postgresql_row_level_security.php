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

        // Siapkan role runtime non-superuser tanpa BYPASSRLS bila migration dijalankan oleh superuser/admin
        DB::unprepared(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'workrate_app') THEN
                    CREATE ROLE workrate_app NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS NOREPLICATION;
                ELSE
                    ALTER ROLE workrate_app NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS NOREPLICATION;
                END IF;
                GRANT USAGE ON SCHEMA public TO workrate_app;
                GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO workrate_app;
                GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO workrate_app;
                ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO workrate_app;
                ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO workrate_app;
            EXCEPTION
                WHEN insufficient_privilege THEN
                    NULL;
            END $$;
        SQL);

        $tables = DB::select("
            SELECT table_name
            FROM information_schema.columns
            WHERE table_schema = 'public' AND column_name = 'company_id'
            ORDER BY table_name
        ");

        foreach ($tables as $row) {
            $table = $row->table_name;
            $quoted = '"'.str_replace('"', '""', $table).'"';

            DB::unprepared("ALTER TABLE {$quoted} ENABLE ROW LEVEL SECURITY;");
            DB::unprepared("ALTER TABLE {$quoted} FORCE ROW LEVEL SECURITY;");
            DB::unprepared("DROP POLICY IF EXISTS rls_company_isolation ON {$quoted};");

            if ($table === 'company_users') {
                DB::unprepared(<<<SQL
                    CREATE POLICY rls_company_isolation ON {$quoted}
                    USING (
                        company_id = NULLIF(current_setting('app.company_id', true), '')::bigint
                        OR (
                            NULLIF(current_setting('app.user_id', true), '') IS NOT NULL
                            AND user_id = NULLIF(current_setting('app.user_id', true), '')::bigint
                        )
                    )
                    WITH CHECK (
                        company_id = NULLIF(current_setting('app.company_id', true), '')::bigint
                    );
                SQL);

                continue;
            }

            if ($table === 'roles') {
                DB::unprepared(<<<SQL
                    CREATE POLICY rls_company_isolation ON {$quoted}
                    USING (
                        company_id = NULLIF(current_setting('app.company_id', true), '')::bigint
                        OR (
                            company_id IS NULL
                            AND (
                                NULLIF(current_setting('app.user_id', true), '') IS NOT NULL
                                OR current_setting('app.super_admin_impersonating', true) = 'true'
                            )
                        )
                    )
                    WITH CHECK (
                        company_id = NULLIF(current_setting('app.company_id', true), '')::bigint
                        OR (
                            company_id IS NULL
                            AND current_setting('app.super_admin_impersonating', true) = 'true'
                        )
                    );
                SQL);

                continue;
            }

            if ($table === 'audit_logs') {
                DB::unprepared(<<<SQL
                    CREATE POLICY rls_company_isolation ON {$quoted}
                    USING (
                        company_id = NULLIF(current_setting('app.company_id', true), '')::bigint
                        OR (
                            company_id IS NULL
                            AND current_setting('app.super_admin_impersonating', true) = 'true'
                        )
                    )
                    WITH CHECK (
                        company_id = NULLIF(current_setting('app.company_id', true), '')::bigint
                        OR current_setting('app.super_admin_impersonating', true) = 'true'
                    );
                SQL);

                continue;
            }

            DB::unprepared(<<<SQL
                CREATE POLICY rls_company_isolation ON {$quoted}
                USING (
                    company_id = NULLIF(current_setting('app.company_id', true), '')::bigint
                )
                WITH CHECK (
                    company_id = NULLIF(current_setting('app.company_id', true), '')::bigint
                );
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $tables = DB::select("
            SELECT table_name
            FROM information_schema.columns
            WHERE table_schema = 'public' AND column_name = 'company_id'
            ORDER BY table_name
        ");

        foreach ($tables as $row) {
            $table = $row->table_name;
            $quoted = '"'.str_replace('"', '""', $table).'"';

            DB::unprepared("DROP POLICY IF EXISTS rls_company_isolation ON {$quoted};");
            DB::unprepared("ALTER TABLE {$quoted} NO FORCE ROW LEVEL SECURITY;");
            DB::unprepared("ALTER TABLE {$quoted} DISABLE ROW LEVEL SECURITY;");
        }
    }
};
