<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\LeaveCreditsConvertToCash;
use App\Support\LeaveRequestReasonRequirement;
use App\Support\ParentalLeave;
use Tests\TestCase;

class LeaveRequestReasonRequirementTest extends TestCase
{
    public function test_reason_is_optional_for_parental_leave_and_convert_to_cash(): void
    {
        $this->assertTrue(LeaveRequestReasonRequirement::isOptionalType(ParentalLeave::MATERNITY));
        $this->assertTrue(LeaveRequestReasonRequirement::isOptionalType(ParentalLeave::PATERNITY));
        $this->assertTrue(LeaveRequestReasonRequirement::isOptionalType(LeaveCreditsConvertToCash::TYPE));
        $this->assertFalse(LeaveRequestReasonRequirement::isOptionalType('vacation_leave'));
        $this->assertFalse(LeaveRequestReasonRequirement::isOptionalType('sick_leave'));
        $this->assertFalse(LeaveRequestReasonRequirement::isOptionalType('travel'));
    }

    public function test_reason_is_required_unless_type_is_optional_or_filer_is_full_access_admin(): void
    {
        $employee = new User(['role' => 'employee']);
        $fullAccessAdmin = new User(['role' => 'admin']);
        $fullAccessAdmin->setRelation('adminPermission', null);

        $this->assertTrue(LeaveRequestReasonRequirement::isRequired('vacation_leave', $employee));
        $this->assertTrue(LeaveRequestReasonRequirement::isRequired('sick_leave', $employee));
        $this->assertTrue(LeaveRequestReasonRequirement::isRequired('travel', $employee));
        $this->assertFalse(LeaveRequestReasonRequirement::isRequired(ParentalLeave::MATERNITY, $employee));
        $this->assertFalse(LeaveRequestReasonRequirement::isRequired(ParentalLeave::PATERNITY, $employee));
        $this->assertFalse(LeaveRequestReasonRequirement::isRequired(LeaveCreditsConvertToCash::TYPE, $employee));

        $this->assertTrue($fullAccessAdmin->isSuperAdmin());
        $this->assertFalse(LeaveRequestReasonRequirement::isRequired('vacation_leave', $fullAccessAdmin));
        $this->assertFalse(LeaveRequestReasonRequirement::isRequired('travel', $fullAccessAdmin));
    }

    public function test_validation_rules_switch_between_required_and_nullable(): void
    {
        $employee = new User(['role' => 'employee']);

        $this->assertSame(
            ['required', 'string', 'max:1000'],
            LeaveRequestReasonRequirement::validationRules('vacation_leave', $employee)
        );
        $this->assertSame(
            ['nullable', 'string', 'max:1000'],
            LeaveRequestReasonRequirement::validationRules(ParentalLeave::MATERNITY, $employee)
        );
    }
}
