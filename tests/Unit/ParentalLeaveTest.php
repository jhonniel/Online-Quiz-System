<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\ParentalLeave;
use PHPUnit\Framework\TestCase;

class ParentalLeaveTest extends TestCase
{
    public function test_max_days_per_type(): void
    {
        $this->assertSame(105, ParentalLeave::maxDays(ParentalLeave::MATERNITY));
        $this->assertSame(7, ParentalLeave::maxDays(ParentalLeave::PATERNITY));
        $this->assertNull(ParentalLeave::maxDays('vacation_leave'));
        $this->assertNull(ParentalLeave::maxDays(null));
    }

    public function test_is_type_only_matches_parental_leave_types(): void
    {
        $this->assertTrue(ParentalLeave::isType('maternity_leave'));
        $this->assertTrue(ParentalLeave::isType('paternity_leave'));
        $this->assertFalse(ParentalLeave::isType('sick_leave'));
        $this->assertFalse(ParentalLeave::isType(null));
    }

    public function test_requested_days_are_inclusive_calendar_days(): void
    {
        $this->assertSame(1, ParentalLeave::requestedDays('2026-12-07'));
        $this->assertSame(1, ParentalLeave::requestedDays('2026-12-07', ''));
        $this->assertSame(7, ParentalLeave::requestedDays('2026-12-07', '2026-12-13'));
        $this->assertSame(105, ParentalLeave::requestedDays('2026-12-07', '2027-03-21'));
    }

    public function test_maternity_leave_allows_up_to_105_days(): void
    {
        $this->assertNull(ParentalLeave::maxDaysError(ParentalLeave::MATERNITY, '2026-12-07', '2027-03-21'));

        $error = ParentalLeave::maxDaysError(ParentalLeave::MATERNITY, '2026-12-07', '2027-03-22');
        $this->assertSame('Maternity Leave is limited to 105 days. You cannot request 106 days.', $error);
    }

    public function test_paternity_leave_allows_up_to_7_days(): void
    {
        $this->assertNull(ParentalLeave::maxDaysError(ParentalLeave::PATERNITY, '2026-12-07'));
        $this->assertNull(ParentalLeave::maxDaysError(ParentalLeave::PATERNITY, '2026-12-07', '2026-12-13'));

        $error = ParentalLeave::maxDaysError(ParentalLeave::PATERNITY, '2026-12-07', '2026-12-14');
        $this->assertSame('Paternity Leave is limited to 7 days. You cannot request 8 days.', $error);
    }

    public function test_other_leave_types_have_no_day_limit_error(): void
    {
        $this->assertNull(ParentalLeave::maxDaysError('vacation_leave', '2026-01-01', '2026-12-31'));
    }

    public function test_availability_follows_gender_on_profile(): void
    {
        $male = $this->makeUser('employee', 'male');
        $female = $this->makeUser('employee', 'female');
        $unset = $this->makeUser('employee', null);
        $other = $this->makeUser('hr', 'prefer_not_to_say');

        $this->assertSame([ParentalLeave::PATERNITY], ParentalLeave::availableTypesFor($male));
        $this->assertSame([ParentalLeave::MATERNITY], ParentalLeave::availableTypesFor($female));
        $this->assertSame(ParentalLeave::types(), ParentalLeave::availableTypesFor($unset));
        $this->assertSame(ParentalLeave::types(), ParentalLeave::availableTypesFor($other));
    }

    public function test_students_cannot_file_parental_leave(): void
    {
        $student = $this->makeUser('student', 'female');

        $this->assertSame([], ParentalLeave::availableTypesFor($student));
        $this->assertFalse(ParentalLeave::isAvailableFor($student, ParentalLeave::MATERNITY));
    }

    public function test_required_documents_are_described_per_type(): void
    {
        $this->assertStringContainsString('Proof of pregnancy', ParentalLeave::missingDocumentsMessage(ParentalLeave::MATERNITY));
        $this->assertStringContainsString("Proof of child's delivery", ParentalLeave::missingDocumentsMessage(ParentalLeave::PATERNITY));
        $this->assertStringContainsString('CS Form No. 6a', ParentalLeave::documentsHelpText(ParentalLeave::MATERNITY));
        $this->assertStringNotContainsString('CS Form No. 6a', ParentalLeave::documentsHelpText(ParentalLeave::PATERNITY));
    }

    public function test_form_rules_expose_limits_for_both_types(): void
    {
        $rules = ParentalLeave::rulesForForm();

        $this->assertSame(['maternity_leave', 'paternity_leave'], array_keys($rules));
        $this->assertSame(105, $rules['maternity_leave']['maxDays']);
        $this->assertSame(7, $rules['paternity_leave']['maxDays']);
        $this->assertSame('Maternity Leave', $rules['maternity_leave']['label']);
    }

    private function makeUser(string $role, ?string $gender): User
    {
        $user = new User;
        $user->role = $role;
        $user->gender = $gender;

        return $user;
    }
}
