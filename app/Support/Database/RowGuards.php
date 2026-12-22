<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Database triggers that refuse changes to rows the law or the books say must
 * never change (issued tax invoices, credit notes, posted journals). Enforcing
 * this in the database means a bug, a tinker session or a stray SQL client
 * cannot rewrite history either.
 *
 * Emits the right dialect for SQLite (tests), MySQL/MariaDB (current production)
 * and PostgreSQL (target).
 *
 * Note for SQLite: an ALTER that makes Laravel rebuild a guarded table drops its
 * triggers. Re-create the guards in any migration that changes a column type on
 * these tables.
 */
final class RowGuards
{
    public static function forbidDelete(string $table, string $name, string $message): void
    {
        self::create($table, $name, 'DELETE', $message);
    }

    public static function forbidUpdate(string $table, string $name, string $message): void
    {
        self::create($table, $name, 'UPDATE', $message);
    }

    /**
     * Allow updates, except to the listed columns.
     *
     * @param  list<string>  $columns
     */
    public static function forbidColumnChanges(string $table, string $name, array $columns, string $message): void
    {
        $text = self::quote($message);

        match (self::driver()) {
            'sqlite' => DB::unprepared(
                "CREATE TRIGGER {$name} BEFORE UPDATE ON {$table} WHEN "
                .implode(' OR ', array_map(fn ($c) => "NEW.{$c} IS NOT OLD.{$c}", $columns))
                ." BEGIN SELECT RAISE(ABORT, {$text}); END"
            ),
            'mysql', 'mariadb' => DB::unprepared(
                "CREATE TRIGGER {$name} BEFORE UPDATE ON {$table} FOR EACH ROW BEGIN IF NOT ("
                .implode(' AND ', array_map(fn ($c) => "NEW.{$c} <=> OLD.{$c}", $columns))
                .") THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = {$text}; END IF; END"
            ),
            'pgsql' => self::pgsql(
                $table,
                $name,
                'UPDATE',
                'IF ('.implode(', ', array_map(fn ($c) => "NEW.{$c}", $columns)).') IS DISTINCT FROM ('
                .implode(', ', array_map(fn ($c) => "OLD.{$c}", $columns)).") THEN RAISE EXCEPTION {$text}; END IF; RETURN NEW;"
            ),
        };
    }

    public static function drop(string $table, string $name): void
    {
        if (self::driver() === 'pgsql') {
            DB::unprepared("DROP TRIGGER IF EXISTS {$name} ON {$table}");
            DB::unprepared("DROP FUNCTION IF EXISTS {$name}_fn()");

            return;
        }

        DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
    }

    private static function create(string $table, string $name, string $event, string $message): void
    {
        $text = self::quote($message);

        match (self::driver()) {
            'sqlite' => DB::unprepared(
                "CREATE TRIGGER {$name} BEFORE {$event} ON {$table} BEGIN SELECT RAISE(ABORT, {$text}); END"
            ),
            'mysql', 'mariadb' => DB::unprepared(
                "CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW "
                ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = {$text}"
            ),
            'pgsql' => self::pgsql($table, $name, $event, "RAISE EXCEPTION {$text};"),
        };
    }

    private static function pgsql(string $table, string $name, string $event, string $body): void
    {
        DB::unprepared("CREATE OR REPLACE FUNCTION {$name}_fn() RETURNS trigger AS \$\$ BEGIN {$body} END \$\$ LANGUAGE plpgsql");
        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW EXECUTE FUNCTION {$name}_fn()");
    }

    private static function driver(): string
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['sqlite', 'mysql', 'mariadb', 'pgsql'], true)) {
            throw new LogicException("Row guards are not implemented for the {$driver} driver.");
        }

        return $driver;
    }

    private static function quote(string $message): string
    {
        return "'".str_replace("'", "''", $message)."'";
    }
}
