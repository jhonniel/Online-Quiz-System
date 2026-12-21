<?php

namespace Tests\Feature;

use App\Models\DtrTimeRequest;
use App\Models\EmployeeFileRequest;
use App\Models\LeaveRequest;
use App\Models\Notification;
use App\Models\User;
use App\Support\RequestApprovalNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RequestApprovalNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_approving_a_leave_request_notifies_the_employee(): void
    {
        $admin = $this->adminUser();
        $employee = $this->employeeUser();

        $leaveRequest = LeaveRequest::create([
            'user_id' => $employee->id,
            'type' => 'sick_leave',
            'start_date' => '2026-12-18',
            'end_date' => '2026-12-18',
            'reason' => 'Family appointment.',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post('/admin/leave-requests/'.$leaveRequest->id.'/approve')
            ->assertRedirect();

        $this->assertSame('approved', $leaveRequest->fresh()->status);

        $notification = Notification::query()
            ->where('user_id', $employee->id)
            ->where('type', 'request_approved')
            ->first();

        $this->assertNotNull($notification);
        $this->assertSame('Request Approved', $notification->title);
        $this->assertSame('Your Sick Leave request for Dec 18, 2026 has been approved.', $notification->message);
        $this->assertFalse($notification->is_read);

        $this->actingAs($employee)
            ->get('/notifications/recent')
            ->assertOk()
            ->assertJsonPath('notifications.0.title', 'Request Approved')
            ->assertJsonPath('notifications.0.message', 'Your Sick Leave request for Dec 18, 2026 has been approved.');

        $this->actingAs($employee)
            ->get('/notifications')
            ->assertOk()
            ->assertSee('Your Sick Leave request for Dec 18, 2026 has been approved.');
    }

    public function test_approving_an_already_approved_leave_request_does_not_notify_again(): void
    {
        $admin = $this->adminUser();
        $employee = $this->employeeUser();

        $leaveRequest = LeaveRequest::create([
            'user_id' => $employee->id,
            'type' => 'vacation_leave',
            'start_date' => '2026-12-22',
            'end_date' => '2026-12-23',
            'reason' => 'Family trip.',
            'status' => 'approved',
        ]);

        $this->actingAs($admin)
            ->post('/admin/leave-requests/'.$leaveRequest->id.'/approve')
            ->assertRedirect();

        $this->assertSame(0, Notification::query()->where('user_id', $employee->id)->count());
    }

    public function test_time_request_and_file_request_approval_messages(): void
    {
        $student = User::factory()->create();
        $student->forceFill(['role' => 'student'])->save();

        $timeRequest = DtrTimeRequest::create([
            'user_id' => $student->id,
            'date' => '2026-12-16',
            'hours' => 8,
            'request_type' => 'regular',
            'status' => 'approved',
        ]);

        RequestApprovalNotifier::timeRequestApproved($timeRequest);

        $employee = $this->employeeUser();
        $fileRequest = EmployeeFileRequest::create([
            'user_id' => $employee->id,
            'title' => 'Certificate of Employment',
            'status' => EmployeeFileRequest::STATUS_FULFILLED,
        ]);

        RequestApprovalNotifier::fileRequestFulfilled($fileRequest);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $student->id,
            'type' => 'request_approved',
            'message' => 'Your time request for Dec 16, 2026 has been approved.',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $employee->id,
            'type' => 'request_approved',
            'message' => 'Your file request "Certificate of Employment" has been fulfilled.',
        ]);
    }

    private function adminUser(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin->refresh();
    }

    private function employeeUser(): User
    {
        $employee = User::factory()->create();
        $employee->forceFill(['role' => 'employee'])->save();

        return $employee->refresh();
    }
}
