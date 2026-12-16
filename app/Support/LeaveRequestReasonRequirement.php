<?php

namespace App\Support;

use App\Models\User;

/**
 * Reason is required on leave / work requests, except:
 * - Maternity Leave
 * - Paternity Leave
 * - Leave Credits Convert to Cash
 *
 * Admins with full access (super admin) may leave Reason blank for any type.
 */
final class LeaveRequestReasonRequirement
{
    /**
     * @return list<string>
     */
    public static function optionalTypes(): array
    {
        return array_merge(ParentalLeave::types(), [LeaveCreditsConvertToCash::TYPE]);
    }

    public static function isOptionalType(?string $type): bool
    {
        return in_array((string) $type, self::optionalTypes(), true);
    }

    public static function filerCanBypass(?User $filer): bool
    {
        return $filer !== null && $filer->isSuperAdmin();
    }

    public static function isRequired(?string $type, ?User $filer = null): bool
    {
        if (self::filerCanBypass($filer)) {
            return false;
        }

        return ! self::isOptionalType($type);
    }

    /**
     * @return list<string>
     */
    public static function validationRules(?string $type, ?User $filer = null): array
    {
        return [
            self::isRequired($type, $filer) ? 'required' : 'nullable',
            'string',
            'max:1000',
        ];
    }

    public static function requiredMessage(?string $type): string
    {
        if ((string) $type === 'travel') {
            return 'Location of travel is required for Travel requests.';
        }

        return 'Please provide a reason for this request.';
    }
}
