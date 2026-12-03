<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add employee "Leave Credits Convert to Cash" leave_requests.type value.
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
        ];

        DB::table('leave_requests')
            ->where('type', 'leave_credits_convert_to_cash')
            ->update(['type' => 'leave']);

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
