<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add employee "Maternity Leave" and "Paternity Leave" leave_requests.type values.
     */
    public function up(): void
    {
        if (! Schema::hasTable('leave_requests')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        $allowedTypes = [
            'leave',
            'vacation_leave',
            'sick_leave',
            'work_from_home',
            'absent',
            'excused',
            'overtime',
            'offset',
            'additional_time',
            'other',
            'travel',
            'leave_credits_convert_to_cash',
            'maternity_leave',
            'paternity_leave',
        ];

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE leave_requests DROP CONSTRAINT IF EXISTS leave_requests_type_check');
            DB::statement("ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_type_check CHECK (type IN ('".implode("', '", $allowedTypes)."'))");

            return;
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE leave_requests MODIFY COLUMN type ENUM('".implode("', '", $allowedTypes)."') DEFAULT 'vacation_leave'");

            return;
        }

        if ($driver === 'sqlite') {
            $this->replaceSqliteTypeCheck($allowedTypes);
        }
    }

    /**
     * SQLite (local development) cannot alter a CHECK constraint, so the allowed type list is
     * replaced in the stored table definition (SQLite's documented procedure for constraint-only
     * changes). No rows are touched. Skipped when the definition has no type CHECK to replace.
     *
     * @param  list<string>  $allowedTypes
     */
    private function replaceSqliteTypeCheck(array $allowedTypes): void
    {
        $table = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'leave_requests'");
        $definition = (string) ($table->sql ?? '');

        $updated = preg_replace(
            '/check\s*\(\s*"type"\s+in\s*\([^)]*\)\s*\)/i',
            'check ("type" in (\''.implode("', '", $allowedTypes).'\'))',
            $definition,
            1,
            $replacements
        );

        if ($replacements !== 1 || $updated === null || $updated === $definition) {
            return;
        }

        $schemaVersion = (int) DB::selectOne('PRAGMA schema_version')->schema_version;

        DB::statement('PRAGMA writable_schema = ON');
        try {
            DB::update(
                "UPDATE sqlite_master SET sql = ? WHERE type = 'table' AND name = 'leave_requests'",
                [$updated]
            );
            DB::statement('PRAGMA schema_version = '.($schemaVersion + 1));
        } finally {
            DB::statement('PRAGMA writable_schema = OFF');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('leave_requests')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        $allowedTypes = [
            'leave',
            'vacation_leave',
            'sick_leave',
            'work_from_home',
            'absent',
            'excused',
            'overtime',
            'offset',
            'additional_time',
            'other',
            'travel',
            'leave_credits_convert_to_cash',
        ];

        // Fall back to 'other' (not 'leave') so rolled-back rows never count against Leave Credits.
        DB::table('leave_requests')
            ->whereIn('type', ['maternity_leave', 'paternity_leave'])
            ->update(['type' => 'other']);

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE leave_requests DROP CONSTRAINT IF EXISTS leave_requests_type_check');
            DB::statement("ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_type_check CHECK (type IN ('".implode("', '", $allowedTypes)."'))");

            return;
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE leave_requests MODIFY COLUMN type ENUM('".implode("', '", $allowedTypes)."') DEFAULT 'vacation_leave'");

            return;
        }

        if ($driver === 'sqlite') {
            $this->replaceSqliteTypeCheck($allowedTypes);
        }
    }
};
