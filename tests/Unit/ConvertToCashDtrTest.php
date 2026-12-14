<?php

namespace Tests\Unit;

use App\Models\LeaveRequest;
use App\Support\DtrApprovedLeaveRemark;
use App\Support\LeaveCreditsConvertToCash;
use PHPUnit\Framework\TestCase;

/**
 * Leave Credits Convert to Cash only deducts Leave Credits.
 * It has no leave dates (only the filing date is stored), so it must never be treated
 * as a leave day on the DTR, calendar, or time report.
 */
class ConvertToCashDtrTest extends TestCase
{
    public function test_convert_to_cash_does_not_cover_calendar_days(): void
    {
        $this->assertFalse(LeaveRequest::typeCoversCalendarDays(LeaveCreditsConvertToCash::TYPE));
        $this->assertSame([LeaveCreditsConvertToCash::TYPE], LeaveRequest::typesWithoutCalendarDays());
    }

    public function test_dated_request_types_still_cover_calendar_days(): void
    {
        foreach (['vacation_leave', 'sick_leave', 'maternity_leave', 'paternity_leave', 'work_from_home', 'offset', 'absent', 'travel'] as $type) {
            $this->assertTrue(LeaveRequest::typeCoversCalendarDays($type), $type.' should cover calendar days');
        }
    }

    public function test_approved_convert_to_cash_never_labels_a_dtr_day(): void
    {
        $request = $this->approvedConvertToCashRequest();

        $this->assertSame('', DtrApprovedLeaveRemark::mergeRemarksWithLatestLeaveRequest('', $request));
        $this->assertSame('Worked', DtrApprovedLeaveRemark::mergeRemarksWithLatestLeaveRequest('Worked', $request));
    }

    private function approvedConvertToCashRequest(): LeaveRequest
    {
        // Raw attributes so no database connection is needed.
        $request = new LeaveRequest;
        $request->setRawAttributes([
            'type' => LeaveCreditsConvertToCash::TYPE,
            'status' => 'approved',
            'reason' => LeaveCreditsConvertToCash::buildReason(2),
        ]);

        return $request;
    }
}
