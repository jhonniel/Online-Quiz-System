<?php

namespace App\Support;

use App\Models\User;
use Carbon\Carbon;

/**
 * Maternity Leave (105 calendar days) and Paternity Leave (7 working days) — employee filing rules.
 *
 * Both are paid leaves that do not deduct from the Leave Credits pool. Each request is
 * capped at the allowed number of days and must include the required proof document(s).
 */
final class ParentalLeave
{
    public const MATERNITY = 'maternity_leave';

    public const PATERNITY = 'paternity_leave';

    public const MATERNITY_MAX_DAYS = 105;

    public const PATERNITY_MAX_DAYS = 7;

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return [self::MATERNITY, self::PATERNITY];
    }

    public static function isType(?string $type): bool
    {
        return in_array($type, self::types(), true);
    }

    public static function label(string $type): string
    {
        return $type === self::MATERNITY ? 'Maternity Leave' : 'Paternity Leave';
    }

    /**
     * Maximum days per request, or null when the type is not a parental leave.
     */
    public static function maxDays(?string $type): ?int
    {
        return match ($type) {
            self::MATERNITY => self::MATERNITY_MAX_DAYS,
            self::PATERNITY => self::PATERNITY_MAX_DAYS,
            default => null,
        };
    }

    /**
     * Maternity Leave always runs for the full 105 days and Paternity Leave for the full 7 days,
     * so the employee only files the start date and the end date is derived from it.
     */
    public static function hasFixedDuration(?string $type): bool
    {
        return self::isType($type);
    }

    /**
     * Paternity Leave days are working days (Monday to Friday): Saturdays and Sundays inside the
     * range are not leave days. Maternity Leave counts every calendar day.
     */
    public static function countsWeekdaysOnly(?string $type): bool
    {
        return $type === self::PATERNITY;
    }

    /**
     * Whether the given date is a leave day for the type. Always true for types that count
     * calendar days (including non-parental leave types).
     */
    public static function countsDate(?string $type, \DateTimeInterface $date): bool
    {
        return ! self::countsWeekdaysOnly($type) || (int) $date->format('N') < 6;
    }

    /**
     * End date (Y-m-d) of a fixed-duration leave: the start date counts as day 1. For weekdays-only
     * types the end date is the last counted working day (a weekend start date is skipped).
     * Null when the type has no fixed duration or the start date is missing/invalid.
     */
    public static function fixedEndDate(?string $type, mixed $startDate): ?string
    {
        if (! self::hasFixedDuration($type) || ! is_string($startDate) || trim($startDate) === '') {
            return null;
        }

        try {
            $date = Carbon::parse($startDate)->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        $remaining = (int) self::maxDays($type);

        if (! self::countsWeekdaysOnly($type)) {
            return $date->addDays($remaining - 1)->toDateString();
        }

        while (true) {
            if (self::countsDate($type, $date) && --$remaining === 0) {
                return $date->toDateString();
            }
            $date->addDay();
        }
    }

    /**
     * Proof the requester must upload for the given type.
     */
    public static function requiredDocumentsText(string $type): string
    {
        return $type === self::MATERNITY
            ? "Proof of pregnancy (e.g. ultrasound or doctor's certificate on the expected date of delivery)"
            : "Proof of child's delivery (e.g. birth certificate, medical certificate and marriage contract)";
    }

    /**
     * Extra guidance shown under the supporting document field.
     */
    public static function documentsHelpText(string $type): string
    {
        $text = 'Required: '.self::requiredDocumentsText($type).'.';

        if ($type === self::MATERNITY) {
            $text .= ' Also attach the accomplished Notice of Allocation of Maternity Leave Credits (CS Form No. 6a), if needed.';
        }

        return $text;
    }

    /**
     * Maternity leave is not offered to male employees and paternity leave is not offered to
     * female employees. Employees without a recorded gender may file either type.
     */
    public static function isAvailableFor(User $user, string $type): bool
    {
        if (! self::isType($type) || $user->role === 'student') {
            return false;
        }

        $gender = (string) ($user->gender ?? '');

        if ($type === self::MATERNITY) {
            return $gender !== 'male';
        }

        return $gender !== 'female';
    }

    /**
     * @return list<string>
     */
    public static function availableTypesFor(User $user): array
    {
        return array_values(array_filter(
            self::types(),
            fn (string $type) => self::isAvailableFor($user, $type)
        ));
    }

    public static function unavailableMessage(string $type): string
    {
        return self::label($type).' is not available for this account.';
    }

    /**
     * Leave days between the start and end date (inclusive): calendar days, or only Monday to
     * Friday when the given type counts weekdays only.
     */
    public static function requestedDays(string $startDate, ?string $endDate = null, ?string $type = null): int
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = $endDate !== null && $endDate !== ''
            ? Carbon::parse($endDate)->startOfDay()
            : $start->copy();

        if ($end->lt($start)) {
            $end = $start->copy();
        }

        $calendarDays = (int) $start->diffInDays($end) + 1;

        if (! self::countsWeekdaysOnly($type)) {
            return $calendarDays;
        }

        // Full weeks always hold 5 working days; only the remaining days need checking.
        $days = intdiv($calendarDays, 7) * 5;
        $date = $start->copy()->addDays(intdiv($calendarDays, 7) * 7);
        for ($i = $calendarDays % 7; $i > 0; $i--) {
            if (self::countsDate($type, $date)) {
                $days++;
            }
            $date->addDay();
        }

        return $days;
    }

    /**
     * Validation message when the requested range is longer than the type allows.
     */
    public static function maxDaysError(string $type, string $startDate, ?string $endDate = null): ?string
    {
        $maxDays = self::maxDays($type);
        if ($maxDays === null) {
            return null;
        }

        $requested = self::requestedDays($startDate, $endDate, $type);
        if ($requested <= $maxDays) {
            return null;
        }

        $unit = self::countsWeekdaysOnly($type) ? 'working days (Monday to Friday)' : 'days';

        return sprintf(
            '%s is limited to %d %s. You cannot request %d %s.',
            self::label($type),
            $maxDays,
            $unit,
            $requested,
            self::countsWeekdaysOnly($type) ? 'working days' : 'days'
        );
    }

    public static function missingDocumentsMessage(string $type): string
    {
        return sprintf(
            'Supporting document is required for %s: %s.',
            self::label($type),
            self::requiredDocumentsText($type)
        );
    }

    /**
     * Rules consumed by the leave request forms (client-side hints only; the server re-validates).
     *
     * @return array<string, array{label: string, maxDays: int, autoEndDate: bool, weekdaysOnly: bool, documents: string, help: string}>
     */
    public static function rulesForForm(): array
    {
        $rules = [];

        foreach (self::types() as $type) {
            $rules[$type] = [
                'label' => self::label($type),
                'maxDays' => (int) self::maxDays($type),
                'autoEndDate' => self::hasFixedDuration($type),
                'weekdaysOnly' => self::countsWeekdaysOnly($type),
                'documents' => self::requiredDocumentsText($type),
                'help' => self::documentsHelpText($type),
            ];
        }

        return $rules;
    }
}
