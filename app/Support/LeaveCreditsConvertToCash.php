<?php

namespace App\Support;

use App\Models\LeaveRequest;
use App\Models\User;

/**
 * Leave Credits Convert to Cash — employee filing (no dates; days amount only).
 *
 * Effect of an approved request: deduct Leave Credits only. It must never add time to
 * the DTR, mark a day as on leave, or appear as a leave day on calendars / time reports.
 * The stored start/end date is the filing date, used only for Leave Credit year tracking.
 *
 * Available when the employee has remaining leave credits (auto), or when an admin
 * manually enables it. Filing still requires remaining credits.
 */
final class LeaveCreditsConvertToCash
{
    public const TYPE = 'leave_credits_convert_to_cash';

    public static function isEnabledFor(User $user): bool
    {
        if (! $user->isStaffMember()) {
            return false;
        }

        // Admin can manually enable for a specific employee.
        if ((bool) $user->leave_credits_convert_to_cash_enabled) {
            return true;
        }

        // Auto-enable when the employee has remaining leave credit balance.
        return self::remainingLeaveCredits($user) > 0;
    }

    public static function remainingLeaveCredits(User $user): float
    {
        return (float) (StaffLeaveCredits::summaryForUser($user)['remaining'] ?? 0);
    }

    public static function buildReason(float $days, ?string $additionalReason = null): string
    {
        $daysLabel = self::formatDays($days);
        $details = "Leave Credits Convert to Cash:\n";
        $details .= 'Days to Convert: '.$daysLabel."\n";

        $additional = trim((string) $additionalReason);
        if ($additional !== '') {
            $details .= "\nReason:\n".$additional;
        }

        return $details;
    }

    public static function parseDaysFromReason(?string $reason): ?float
    {
        $raw = (string) $reason;
        if (! preg_match('/Days to Convert:\s*([0-9]+(?:\.[0-9]+)?)/i', $raw, $m)) {
            return null;
        }

        $days = (float) $m[1];

        return $days > 0 ? $days : null;
    }

    public static function daysForRequest(LeaveRequest $leaveRequest): float
    {
        return self::parseDaysFromReason($leaveRequest->reason) ?? 1.0;
    }

    public static function formatDays(float $days): string
    {
        $normalized = round($days, 2);
        if (abs($normalized - (int) $normalized) < 0.001) {
            return (string) (int) $normalized;
        }

        return rtrim(rtrim(number_format($normalized, 2, '.', ''), '0'), '.');
    }
}
