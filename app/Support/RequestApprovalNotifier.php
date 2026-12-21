<?php

namespace App\Support;

use App\Models\DtrTimeRequest;
use App\Models\EmployeeFileRequest;
use App\Models\LeaveRequest;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RequestApprovalNotifier
{
    public static function leaveRequestApproved(LeaveRequest $leaveRequest, ?string $previousStatus = null, bool $officiallyExcused = false): void
    {
        if ($previousStatus === 'approved') {
            return;
        }

        $leaveRequest->loadMissing('user');
        $userId = (int) $leaveRequest->user_id;
        if ($userId <= 0) {
            return;
        }

        $typeLabel = $leaveRequest->type_label;
        $when = self::leaveDateLabel($leaveRequest);
        $subject = 'Your '.$typeLabel.' request'.($when !== '' ? ' for '.$when : '');

        $message = $officiallyExcused
            ? $subject.' has been accepted as officially excused.'
            : $subject.' has been approved.';

        self::notify($userId, 'Request Approved', $message, [
            'request_kind' => 'leave_request',
            'request_type' => $leaveRequest->type,
            'officially_excused' => $officiallyExcused,
        ]);
    }

    public static function timeRequestApproved(DtrTimeRequest $timeRequest): void
    {
        $userId = (int) $timeRequest->user_id;
        if ($userId <= 0) {
            return;
        }

        $kind = $timeRequest->isOvertime() ? 'overtime time request' : 'time request';
        $date = $timeRequest->date?->format('M j, Y');
        $message = 'Your '.$kind.($date ? ' for '.$date : '').' has been approved.';

        self::notify($userId, 'Request Approved', $message, [
            'request_kind' => 'time_request',
            'request_type' => $timeRequest->request_type,
        ]);
    }

    public static function fileRequestFulfilled(EmployeeFileRequest $fileRequest): void
    {
        $userId = (int) $fileRequest->user_id;
        if ($userId <= 0) {
            return;
        }

        $title = trim((string) $fileRequest->title);
        $subject = $title !== '' ? 'Your file request "'.$title.'"' : 'Your file request';

        self::notify($userId, 'Request Approved', $subject.' has been fulfilled.', [
            'request_kind' => 'file_request',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function notify(int $userId, string $title, string $message, array $data): void
    {
        try {
            Notification::createRequestApprovedNotification($userId, $title, $message, $data);
        } catch (Throwable $e) {
            Log::error('Failed to create request approval notification', [
                'user_id' => $userId,
                'title' => $title,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private static function leaveDateLabel(LeaveRequest $leaveRequest): string
    {
        $start = $leaveRequest->start_date?->format('M j, Y');
        $end = $leaveRequest->end_date?->format('M j, Y');

        if (! $start) {
            return '';
        }

        if ($end && $end !== $start) {
            return $start.' to '.$end;
        }

        return $start;
    }
}
