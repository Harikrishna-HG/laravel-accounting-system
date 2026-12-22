<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rejects any UPDATE or DELETE against audit_logs at the database level, so
     * history cannot be rewritten even by a query that bypasses the application.
     *
     * The production database is MariaDB 10.4, the test suite runs on SQLite
     * (:memory:) and PostgreSQL is the planned target. The dialects have no
     * shared trigger syntax for this, so each is emitted explicitly.
     */
    private const TRIGGERS = ['prevent_update', 'prevent_delete'];

    private const MESSAGE = 'audit_logs is append-only and cannot be modified';

    public function up(): void
    {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::unprepared("CREATE OR REPLACE FUNCTION audit_logs_append_only() RETURNS trigger AS \$\$
                BEGIN RAISE EXCEPTION '".self::MESSAGE."'; END \$\$ LANGUAGE plpgsql");
        }

        foreach (self::TRIGGERS as $trigger) {
            $this->drop($trigger);

            $name = 'audit_logs_'.$trigger;

            $sql = match ($driver) {
                'mysql', 'mariadb' => "CREATE TRIGGER {$name} BEFORE {$this->event($trigger)} ON audit_logs "
                    ."FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '".self::MESSAGE."'",
                'sqlite' => "CREATE TRIGGER {$name} BEFORE {$this->event($trigger)} ON audit_logs "
                    ."BEGIN SELECT RAISE(ABORT, '".self::MESSAGE."'); END",
                'pgsql' => "CREATE TRIGGER {$name} BEFORE {$this->event($trigger)} ON audit_logs "
                    .'FOR EACH ROW EXECUTE FUNCTION audit_logs_append_only()',
                default => null,
            };

            if ($sql !== null) {
                DB::unprepared($sql);
            }
        }

        if ($driver === 'pgsql') {
            // Row triggers do not fire on TRUNCATE; PostgreSQL needs a statement trigger.
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_prevent_truncate ON audit_logs');
            DB::unprepared('CREATE TRIGGER audit_logs_prevent_truncate BEFORE TRUNCATE ON audit_logs '
                .'FOR EACH STATEMENT EXECUTE FUNCTION audit_logs_append_only()');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        foreach (self::TRIGGERS as $trigger) {
            $this->drop($trigger);
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_prevent_truncate ON audit_logs');
            DB::unprepared('DROP FUNCTION IF EXISTS audit_logs_append_only()');
        }
    }

    private function event(string $trigger): string
    {
        return $trigger === 'prevent_update' ? 'UPDATE' : 'DELETE';
    }

    private function drop(string $trigger): void
    {
        // PostgreSQL triggers belong to a table and must be dropped with ON.
        $on = DB::connection()->getDriverName() === 'pgsql' ? ' ON audit_logs' : '';

        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_'.$trigger.$on);
    }
};
