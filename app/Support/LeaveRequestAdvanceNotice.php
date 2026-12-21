<?php

namespace App\Support;

use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;

/**
 * Employee and student leave / work requests must be filed at least 24 hours
 * before the effective (start) date, except:
 * - Maternity Leave
 * - Paternity Leave
 * - Leave Credits Convert to Cash
 * - Sick Leave (employees may file past dates, today, or future dates)
 *
 * Overtime, Additional Time, and Travel keep their existing same-day / past
 * filing windows.
 *
 * Admins with leave access may file any date, including today and past dates.
 *
 * Date-only fields treat "24 hours" as tomorrow or later (no same-day filing),
 * matching the existing Work From Home notice rule.
 */
final class LeaveRequestAdvanceNotice
{
    /**
     * Types that are not required to be filed 24 hours before the effective date.
     *
     * @return list<string>
     */
    public static function exemptTypes(): array
    {
        return array_values(array_unique(array_merge(
            ParentalLeave::types(),
            [
                LeaveCreditsConvertToCash::TYPE,
                'sick_leave',
                'overtime',
                'additional_time',
                'travel',
            ]
        )));
    }

    /**
     * Sick Leave may start on a past date, today, or a future date.
     *
     * @return list<string>
     */
    public static function pastDateTypes(): array
    {
        return ['sick_leave'];
    }

    public static function allowsPastDates(?string $type): bool
    {
        return in_array((string) $type, self::pastDateTypes(), true);
    }

    public static function isExemptType(?string $type): bool
    {
        return in_array((string) $type, self::exemptTypes(), true);
    }

    public static function appliesTo(?string $type): bool
    {
        return $type !== null && $type !== '' && ! self::isExemptType($type);
    }

    /**
     * Admins with leave-request or leave-calendar access may file any date, including past dates.
     */
    public static function filerCanBypass(?User $filer): bool
    {
        if ($filer === null) {
            return false;
        }

        return $filer->canAccessEmployeeFeature('leave_requests')
            || $filer->canAccessEmployeeFeature('leave_calendar')
            || $filer->canAccessStudentFeature('student_leave_requests')
            || $filer->canAccessStudentFeature('student_leave_calendar');
    }

    public static function appliesToFiler(?string $type, ?User $filer = null): bool
    {
        return self::appliesTo($type) && ! self::filerCanBypass($filer);
    }

    /**
     * Earliest start date an employee or student may file (tomorrow).
     */
    public static function earliestStartDate(?Carbon $asOf = null): Carbon
    {
        return ($asOf ?? Carbon::now('Asia/Manila'))->copy()->startOfDay()->addDay();
    }

    public static function validationRule(): string
    {
        return 'after:today';
    }

    public static function validationMessage(?string $type = null): string
    {
        $label = ($type !== null && $type !== '')
            ? LeaveRequest::labelForType($type)
            : 'This request';

        return $label.' must be filed at least 24 hours before the effective date. '
            .'You cannot file for today. The earliest start date is tomorrow.';
    }

    /**
     * Validate an employee- or student-filed request. Returns an error message, or null if valid.
     */
    public static function validateEmployeeFiling(?string $type, string $startDate, ?Carbon $asOf = null, ?User $filer = null): ?string
    {
        if (! self::appliesToFiler($type, $filer)) {
            return null;
        }

        $start = Carbon::parse($startDate, 'Asia/Manila')->startOfDay();
        $earliest = self::earliestStartDate($asOf);

        if ($start->lt($earliest)) {
            $label = LeaveRequest::labelForType($type);

            return $label.' must be filed at least 24 hours before the effective date. '
                .'You cannot file for today. The earliest start date is '.$earliest->toDateString().'.';
        }

        return null;
    }
}
