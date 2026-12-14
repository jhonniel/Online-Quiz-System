<?php

namespace Tests\Feature;

use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\StaffLeaveCredits;
use App\Support\WorkFromHomeQuota;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pending requests hold their share of a balance (Leave Credits, Work From Home days, overtime
 * hours for Offset) so the same balance cannot be filed twice. Nothing is deducted until approval.
 */
class PendingLeaveBalanceHoldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-06-10 09:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_pending_vacation_and_sick_leave_hold_leave_credits(): void
    {
        $employee = $this->employeeWithLeaveCredits(5);

        $vacation = $this->fileRequest($employee, 'vacation_leave', '2026-06-15', '2026-06-17');

        $summary = StaffLeaveCredits::summaryForUser($employee);
        $this->assertEqualsWithDelta(0.0, $summary['used'], 0.001);
        $this->assertEqualsWithDelta(5.0, $summary['remaining'], 0.001);
        $this->assertEqualsWithDelta(3.0, $summary['pending'], 0.001);
        $this->assertEqualsWithDelta(2.0, $summary['available'], 0.001);

        $this->fileRequest($employee, 'sick_leave', '2026-06-22', '2026-06-23');
        $this->assertEqualsWithDelta(0.0, StaffLeaveCredits::summaryForUser($employee)['available'], 0.001);

        // A request being revised does not count its own hold.
        $this->assertEqualsWithDelta(
            3.0,
            StaffLeaveCredits::summaryForUser($employee, null, (int) $vacation->id)['available'],
            0.001
        );
    }

    public function test_leave_credit_hold_becomes_a_deduction_on_approval_and_is_released_on_rejection(): void
    {
        $employee = $this->employeeWithLeaveCredits(5);
        $vacation = $this->fileRequest($employee, 'vacation_leave', '2026-06-15', '2026-06-17');
        $sick = $this->fileRequest($employee, 'sick_leave', '2026-06-22', '2026-06-23');

        $vacation->update(['status' => 'approved']);
        $summary = StaffLeaveCredits::summaryForUser($employee);
        $this->assertEqualsWithDelta(3.0, $summary['used'], 0.001);
        $this->assertEqualsWithDelta(2.0, $summary['remaining'], 0.001);
        $this->assertEqualsWithDelta(2.0, $summary['pending'], 0.001);
        $this->assertEqualsWithDelta(0.0, $summary['available'], 0.001);

        $sick->update(['status' => 'rejected']);
        $summary = StaffLeaveCredits::summaryForUser($employee);
        $this->assertEqualsWithDelta(0.0, $summary['pending'], 0.001);
        $this->assertEqualsWithDelta(2.0, $summary['available'], 0.001);
    }

    public function test_available_leave_credits_never_go_below_zero(): void
    {
        $employee = $this->employeeWithLeaveCredits(2);
        // Filed before pending requests started holding credits.
        $this->fileRequest($employee, 'vacation_leave', '2026-06-15', '2026-06-17');
        $this->fileRequest($employee, 'sick_leave', '2026-06-22', '2026-06-23');

        $summary = StaffLeaveCredits::summaryForUser($employee);
        $this->assertEqualsWithDelta(5.0, $summary['pending'], 0.001);
        $this->assertEqualsWithDelta(0.0, $summary['available'], 0.001);
    }

    public function test_pending_work_from_home_requests_hold_days_of_their_month(): void
    {
        $employee = $this->employeeWithLeaveCredits(5);
        $first = $this->fileRequest($employee, 'work_from_home', '2026-07-06');

        $balance = WorkFromHomeQuota::balanceForMonth((int) $employee->id, Carbon::parse('2026-07-01', 'Asia/Manila'));
        $this->assertEqualsWithDelta(0.0, $balance['used'], 0.001);
        $this->assertEqualsWithDelta(2.0, $balance['remaining'], 0.001);
        $this->assertEqualsWithDelta(1.0, $balance['pending'], 0.001);
        $this->assertEqualsWithDelta(1.0, $balance['available'], 0.001);

        // Another month is not affected.
        $august = WorkFromHomeQuota::balanceForMonth((int) $employee->id, Carbon::parse('2026-08-01', 'Asia/Manila'));
        $this->assertEqualsWithDelta(0.0, $august['pending'], 0.001);
        $this->assertEqualsWithDelta(2.0, $august['available'], 0.001);

        // Filing: one more day fits, two do not.
        $this->assertNull(WorkFromHomeQuota::validateEmployeeRequest((int) $employee->id, '2026-07-07', null, null, true));
        $error = WorkFromHomeQuota::validateEmployeeRequest((int) $employee->id, '2026-07-07', '2026-07-08', null, true);
        $this->assertNotNull($error);
        $this->assertStringContainsString('1 day remaining', $error);
        $this->assertStringContainsString('on hold', $error);

        $second = $this->fileRequest($employee, 'work_from_home', '2026-07-07');
        $error = WorkFromHomeQuota::validateEmployeeRequest((int) $employee->id, '2026-07-08', null, null, true);
        $this->assertNotNull($error);
        $this->assertStringStartsWith('No balance:', $error);

        // Revising a pending request does not count its own hold.
        $this->assertNull(
            WorkFromHomeQuota::validateEmployeeRequest((int) $employee->id, '2026-07-09', null, (int) $second->id, true)
        );

        // Approval only checks approved days, so both held requests can still be approved.
        $this->assertNull(WorkFromHomeQuota::validateApproval($first));
        $first->update(['status' => 'approved']);
        $this->assertNull(WorkFromHomeQuota::validateApproval($second));
    }

    public function test_pending_offset_requests_hold_overtime_hours(): void
    {
        $employee = $this->employeeWithLeaveCredits(5);

        $explicit = $this->fileRequest(
            $employee,
            'offset',
            '2026-06-15',
            null,
            "Offset Request Details:\nDuration: 1 day\nHours to Deduct: 04:30\n"
        );
        // No explicit hours: 2 days x 8 hours.
        $this->fileRequest($employee, 'offset', '2026-06-22', '2026-06-23', 'Offset');
        // Approved and rejected offsets are not holds.
        $this->fileRequest($employee, 'offset', '2026-06-01', null, "Hours to Deduct: 08:00\n", 'approved');
        $this->fileRequest($employee, 'offset', '2026-06-02', null, "Hours to Deduct: 08:00\n", 'rejected');

        $this->assertEqualsWithDelta(20.5, LeaveRequest::pendingOffsetHoursForUser((int) $employee->id), 0.001);
        $this->assertEqualsWithDelta(
            16.0,
            LeaveRequest::pendingOffsetHoursForUser((int) $employee->id, (int) $explicit->id),
            0.001
        );

        $other = $this->employeeWithLeaveCredits(5);
        $this->assertEqualsWithDelta(0.0, LeaveRequest::pendingOffsetHoursForUser((int) $other->id), 0.001);
    }

    private function employeeWithLeaveCredits(float $credits): User
    {
        $employee = User::factory()->create();
        $employee->forceFill([
            'role' => 'employee',
            'auto_tenure_leave_credits_enabled' => false,
        ])->save();

        LeaveBalance::create([
            'user_id' => $employee->id,
            'year' => 2026,
            'vacation_allowance' => $credits,
            'sick_allowance' => 0,
        ]);

        return $employee->refresh();
    }

    private function fileRequest(
        User $employee,
        string $type,
        string $startDate,
        ?string $endDate = null,
        string $reason = '',
        string $status = 'pending'
    ): LeaveRequest {
        return LeaveRequest::create([
            'user_id' => $employee->id,
            'type' => $type,
            'start_date' => $startDate,
            'end_date' => $endDate ?? $startDate,
            'reason' => $reason,
            'status' => $status,
        ]);
    }
}
