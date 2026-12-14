<?php

namespace App\Support;

use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Setting;
use App\Models\User;

/**
 * Employee leave credit pool for user-facing UI and self-service validation.
 * Uses tenure (0 / 6 / 12) unless an admin configured a custom balance.
 */
final class StaffLeaveCredits
{
    /**
     * Request types that are charged to the Leave Credits pool.
     */
    private const CHARGED_TYPES = ['leave', 'vacation_leave', 'sick_leave', 'leave_credits_convert_to_cash'];

    public static function usedLeaveCredits(User $user, ?int $year = null): float
    {
        $year = $year ?? (int) now()->year;

        return (float) LeaveRequest::query()
            ->where('user_id', $user->id)
            ->whereIn('type', self::CHARGED_TYPES)
            ->where('status', 'approved')
            ->chargedToLeaveCreditYear($year)
            ->get()
            ->sum->days;
    }

    /**
     * Leave Credits held by requests that are still pending (awaiting review or resubmission).
     * Nothing is deducted until approval, but held credits cannot be used to file another request.
     * The hold is released when the request is rejected or deleted.
     */
    public static function pendingLeaveCredits(User $user, ?int $year = null, ?int $excludeLeaveRequestId = null): float
    {
        $year = $year ?? (int) now()->year;

        $query = LeaveRequest::query()
            ->where('user_id', $user->id)
            ->whereIn('type', self::CHARGED_TYPES)
            ->where('status', 'pending')
            ->chargedToLeaveCreditYear($year);

        if ($excludeLeaveRequestId !== null) {
            $query->where('id', '!=', $excludeLeaveRequestId);
        }

        return (float) $query->get()->sum->days;
    }

    /**
     * Balance still open for filing once pending requests have taken their share (never below zero).
     */
    public static function availableAfterHold(float $remaining, float $pending): float
    {
        return max($remaining - max($pending, 0.0), 0.0);
    }

    public static function effectiveAllowance(User $user, ?int $year = null): float
    {
        if (! $user->isStaffMember()) {
            return 0.0;
        }

        $year = $year ?? (int) now()->year;
        $tenureAllowance = (float) EmployeeTenureLeaveCredits::tenureAllowanceCredits($user);

        $balance = LeaveBalance::query()
            ->where('user_id', $user->id)
            ->where('year', $year)
            ->first();

        if ($balance === null) {
            return $user->auto_tenure_leave_credits_enabled ? $tenureAllowance : 0.0;
        }

        $stored = (float) $balance->vacation_allowance + (float) $balance->sick_allowance;

        if (! $user->auto_tenure_leave_credits_enabled) {
            return $stored;
        }

        if (self::isSystemDefaultSeededAllowance($stored)) {
            return $tenureAllowance;
        }

        if (abs($stored - $tenureAllowance) < 0.001) {
            return $tenureAllowance;
        }

        return $stored;
    }

    private static function isSystemDefaultSeededAllowance(float $stored): bool
    {
        $defaultCombined = (float) Setting::get('default_vacation_balance', 15)
            + (float) Setting::get('default_sick_leave_balance', 10);

        return abs($stored - $defaultCombined) < 0.001;
    }

    /**
     * `remaining` is the balance after approved requests; `pending` is what pending requests hold;
     * `available` is what can still be filed (remaining minus pending). Pass the id of a request
     * being revised so its own hold is not counted against it.
     *
     * @return array{year: int, allowance: float, used: float, remaining: float, pending: float, available: float}
     */
    public static function summaryForUser(User $user, ?int $year = null, ?int $excludeLeaveRequestId = null): array
    {
        $year = $year ?? (int) now()->year;
        $allowance = self::effectiveAllowance($user, $year);
        $used = self::usedLeaveCredits($user, $year);
        $remaining = max($allowance - $used, 0.0);
        $pending = self::pendingLeaveCredits($user, $year, $excludeLeaveRequestId);

        return [
            'year' => $year,
            'allowance' => $allowance,
            'used' => $used,
            'remaining' => $remaining,
            'pending' => $pending,
            'available' => self::availableAfterHold($remaining, $pending),
        ];
    }
}
