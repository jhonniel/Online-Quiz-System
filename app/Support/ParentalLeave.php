<?php

namespace App\Support;

use App\Models\User;
use Carbon\Carbon;

/**
 * Maternity Leave (105 days) and Paternity Leave (7 days) — employee filing rules.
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
     * Inclusive calendar days between the start and end date.
     */
    public static function requestedDays(string $startDate, ?string $endDate = null): int
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = $endDate !== null && $endDate !== ''
            ? Carbon::parse($endDate)->startOfDay()
            : $start->copy();

        if ($end->lt($start)) {
            $end = $start->copy();
        }

        return (int) $start->diffInDays($end) + 1;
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

        $requested = self::requestedDays($startDate, $endDate);
        if ($requested <= $maxDays) {
            return null;
        }

        return sprintf(
            '%s is limited to %d days. You cannot request %d days.',
            self::label($type),
            $maxDays,
            $requested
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
     * @return array<string, array{label: string, maxDays: int, documents: string, help: string}>
     */
    public static function rulesForForm(): array
    {
        $rules = [];

        foreach (self::types() as $type) {
            $rules[$type] = [
                'label' => self::label($type),
                'maxDays' => (int) self::maxDays($type),
                'documents' => self::requiredDocumentsText($type),
                'help' => self::documentsHelpText($type),
            ];
        }

        return $rules;
    }
}
