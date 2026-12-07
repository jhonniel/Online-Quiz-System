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
        }
    }
};
