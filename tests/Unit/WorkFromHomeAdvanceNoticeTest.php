<?php

namespace Tests\Unit;

use App\Support\WorkFromHomeQuota;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class WorkFromHomeAdvanceNoticeTest extends TestCase
{
    public function test_employee_earliest_start_date_is_tomorrow(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 09:00:00', 'Asia/Manila'));

        $this->assertSame(
            '2026-12-15',
            WorkFromHomeQuota::earliestEmployeeStartDate()->toDateString()
        );

        Carbon::setTestNow();
    }

    public function test_same_day_and_today_are_rejected_for_employees(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 15:30:00', 'Asia/Manila'));

        $this->assertNotNull(WorkFromHomeQuota::validateEmployeeAdvanceNotice('2026-12-14'));
        $this->assertNotNull(WorkFromHomeQuota::validateEmployeeAdvanceNotice('2026-12-13'));
        $this->assertNull(WorkFromHomeQuota::validateEmployeeAdvanceNotice('2026-12-15'));
        $this->assertNull(WorkFromHomeQuota::validateEmployeeAdvanceNotice('2026-12-20'));

        Carbon::setTestNow();
    }
}
