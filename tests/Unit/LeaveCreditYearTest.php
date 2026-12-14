<?php

namespace Tests\Unit;

use App\Models\LeaveRequest;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class LeaveCreditYearTest extends TestCase
{
    public function test_leave_filed_ahead_for_next_year_is_charged_to_the_year_filed(): void
    {
        $request = $this->makeRequest('2026-12-07 10:00:00', '2027-01-04');

        $this->assertSame(2026, $request->leaveCreditYear());
    }

    public function test_leave_filed_and_dated_in_the_same_year_is_charged_to_that_year(): void
    {
        $request = $this->makeRequest('2026-03-01 09:00:00', '2026-03-10');

        $this->assertSame(2026, $request->leaveCreditYear());
    }

    public function test_leave_filed_late_for_a_past_year_stays_charged_to_the_year_of_the_leave(): void
    {
        $request = $this->makeRequest('2027-01-10 09:00:00', '2026-12-28');

        $this->assertSame(2026, $request->leaveCreditYear());
    }

    public function test_requests_filed_before_the_rule_started_keep_the_leave_date_year(): void
    {
        $request = $this->makeRequest('2025-12-20 09:00:00', '2026-01-05');

        $this->assertSame(2026, $request->leaveCreditYear());
    }

    public function test_request_without_a_filed_date_uses_the_leave_date_year(): void
    {
        $request = $this->makeRequest(null, '2027-02-10');

        $this->assertSame(2027, $request->leaveCreditYear());
    }

    public function test_pending_requests_reduce_the_leave_credits_available_to_file(): void
    {
        $this->assertSame(2.0, \App\Support\StaffLeaveCredits::availableAfterHold(5.0, 3.0));
        $this->assertSame(5.0, \App\Support\StaffLeaveCredits::availableAfterHold(5.0, 0.0));
        $this->assertSame(0.5, \App\Support\StaffLeaveCredits::availableAfterHold(3.0, 2.5));
        // Never below zero, e.g. requests filed before pending requests started holding credits.
        $this->assertSame(0.0, \App\Support\StaffLeaveCredits::availableAfterHold(2.0, 5.0));
        $this->assertSame(0.0, \App\Support\StaffLeaveCredits::availableAfterHold(0.0, 1.0));
    }

    private function makeRequest(?string $filedAt, string $startDate): LeaveRequest
    {
        // Raw Carbon values so no database connection is needed to format dates.
        $request = new LeaveRequest;
        $request->setRawAttributes([
            'start_date' => Carbon::parse($startDate)->startOfDay(),
            'created_at' => $filedAt !== null ? Carbon::parse($filedAt) : null,
        ]);

        return $request;
    }
}
