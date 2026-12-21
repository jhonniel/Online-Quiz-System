<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\LeaveCreditsConvertToCash;
use App\Support\LeaveRequestAdvanceNotice;
use App\Support\ParentalLeave;
use Carbon\Carbon;
use Tests\TestCase;

class LeaveRequestAdvanceNoticeTest extends TestCase
{
    public function test_maternity_paternity_and_convert_to_cash_are_exempt(): void
    {
        $this->assertTrue(LeaveRequestAdvanceNotice::isExemptType(ParentalLeave::MATERNITY));
        $this->assertTrue(LeaveRequestAdvanceNotice::isExemptType(ParentalLeave::PATERNITY));
        $this->assertTrue(LeaveRequestAdvanceNotice::isExemptType(LeaveCreditsConvertToCash::TYPE));
        $this->assertTrue(LeaveRequestAdvanceNotice::isExemptType('sick_leave'));
        $this->assertTrue(LeaveRequestAdvanceNotice::allowsPastDates('sick_leave'));
        $this->assertFalse(LeaveRequestAdvanceNotice::allowsPastDates('vacation_leave'));
        $this->assertFalse(LeaveRequestAdvanceNotice::appliesTo(ParentalLeave::MATERNITY));
        $this->assertFalse(LeaveRequestAdvanceNotice::appliesTo(ParentalLeave::PATERNITY));
        $this->assertFalse(LeaveRequestAdvanceNotice::appliesTo(LeaveCreditsConvertToCash::TYPE));
        $this->assertFalse(LeaveRequestAdvanceNotice::appliesTo('sick_leave'));
    }

    public function test_planned_request_types_require_advance_notice(): void
    {
        $this->assertTrue(LeaveRequestAdvanceNotice::appliesTo('vacation_leave'));
        $this->assertTrue(LeaveRequestAdvanceNotice::appliesTo('work_from_home'));
        $this->assertTrue(LeaveRequestAdvanceNotice::appliesTo('absent'));
        $this->assertTrue(LeaveRequestAdvanceNotice::appliesTo('offset'));
        $this->assertTrue(LeaveRequestAdvanceNotice::appliesTo('other'));
    }

    public function test_retroactive_request_types_keep_their_existing_windows(): void
    {
        $this->assertFalse(LeaveRequestAdvanceNotice::appliesTo('overtime'));
        $this->assertFalse(LeaveRequestAdvanceNotice::appliesTo('additional_time'));
        $this->assertFalse(LeaveRequestAdvanceNotice::appliesTo('travel'));
    }

    public function test_earliest_start_date_is_tomorrow(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 09:00:00', 'Asia/Manila'));

        $this->assertSame(
            '2026-12-15',
            LeaveRequestAdvanceNotice::earliestStartDate()->toDateString()
        );

        Carbon::setTestNow();
    }

    public function test_same_day_and_today_are_rejected_for_applicable_types(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 15:30:00', 'Asia/Manila'));

        $this->assertNotNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('vacation_leave', '2026-12-14'));
        $this->assertNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('vacation_leave', '2026-12-15'));
        $this->assertNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('offset', '2026-12-20'));

        $this->assertNull(LeaveRequestAdvanceNotice::validateEmployeeFiling(ParentalLeave::MATERNITY, '2026-12-14'));
        $this->assertNull(LeaveRequestAdvanceNotice::validateEmployeeFiling(LeaveCreditsConvertToCash::TYPE, '2026-12-14'));
        $this->assertNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('sick_leave', '2026-12-13'));
        $this->assertNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('sick_leave', '2026-12-14'));
        $this->assertNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('sick_leave', '2026-12-15'));
        $this->assertNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('overtime', '2026-12-14'));
        $this->assertNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('travel', '2026-12-10'));

        Carbon::setTestNow();
    }

    public function test_user_features_filing_keeps_the_date_rule_even_with_admin_access(): void
    {
        $employee = new User(['role' => 'employee']);
        $employee->setRelation('adminPermission', null);
        $fullAccessAdmin = new User(['role' => 'admin']);
        $fullAccessAdmin->setRelation('adminPermission', null);

        $this->assertFalse(LeaveRequestAdvanceNotice::filerCanBypass($employee));
        $this->assertFalse(LeaveRequestAdvanceNotice::filerCanBypass($fullAccessAdmin));
        $this->assertTrue(LeaveRequestAdvanceNotice::appliesToFiler('vacation_leave', $employee));
        $this->assertTrue(LeaveRequestAdvanceNotice::appliesToFiler('vacation_leave', $fullAccessAdmin));
        $this->assertFalse(LeaveRequestAdvanceNotice::appliesToFiler('sick_leave', $employee));

        Carbon::setTestNow(Carbon::parse('2026-12-14 15:30:00', 'Asia/Manila'));

        $this->assertNotNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('vacation_leave', '2026-12-14', null, $employee));
        $this->assertNotNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('vacation_leave', '2026-12-14', null, $fullAccessAdmin));
        $this->assertNotNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('vacation_leave', '2026-12-10', null, $fullAccessAdmin));
        $this->assertNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('vacation_leave', '2026-12-15', null, $fullAccessAdmin));
        $this->assertNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('sick_leave', '2026-12-01', null, $employee));
        $this->assertNull(LeaveRequestAdvanceNotice::validateEmployeeFiling('sick_leave', '2026-12-01', null, $fullAccessAdmin));

        Carbon::setTestNow();
    }
}
