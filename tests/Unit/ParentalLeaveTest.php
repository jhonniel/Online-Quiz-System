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

    public function test_paternity_leave_allows_up_to_7_working_days(): void
    {
        // 2026-12-07 is a Monday.
        $this->assertNull(ParentalLeave::maxDaysError(ParentalLeave::PATERNITY, '2026-12-07'));
        $this->assertNull(ParentalLeave::maxDaysError(ParentalLeave::PATERNITY, '2026-12-07', '2026-12-13'));
        // Mon Dec 7 to Tue Dec 15 spans 9 calendar days but only 7 working days.
        $this->assertNull(ParentalLeave::maxDaysError(ParentalLeave::PATERNITY, '2026-12-07', '2026-12-15'));

        $error = ParentalLeave::maxDaysError(ParentalLeave::PATERNITY, '2026-12-07', '2026-12-16');
        $this->assertSame(
            'Paternity Leave is limited to 7 working days (Monday to Friday). You cannot request 8 working days.',
            $error
        );
    }

    public function test_paternity_leave_days_skip_weekends(): void
    {
        $this->assertTrue(ParentalLeave::countsWeekdaysOnly(ParentalLeave::PATERNITY));
        $this->assertFalse(ParentalLeave::countsWeekdaysOnly(ParentalLeave::MATERNITY));
        $this->assertFalse(ParentalLeave::countsWeekdaysOnly('vacation_leave'));

        $this->assertSame(7, ParentalLeave::requestedDays('2026-12-07', '2026-12-15', ParentalLeave::PATERNITY));
        $this->assertSame(9, ParentalLeave::requestedDays('2026-12-07', '2026-12-15', ParentalLeave::MATERNITY));
        $this->assertSame(9, ParentalLeave::requestedDays('2026-12-07', '2026-12-15'));
        // Friday to Monday: 2 working days.
        $this->assertSame(2, ParentalLeave::requestedDays('2026-12-11', '2026-12-14', ParentalLeave::PATERNITY));
        // Saturday and Sunday only: no working day.
        $this->assertSame(0, ParentalLeave::requestedDays('2026-12-12', '2026-12-13', ParentalLeave::PATERNITY));
        // 15 full weeks.
        $this->assertSame(75, ParentalLeave::requestedDays('2026-12-07', '2027-03-21', ParentalLeave::PATERNITY));

        $saturday = new \DateTimeImmutable('2026-12-12');
        $monday = new \DateTimeImmutable('2026-12-14');
        $this->assertFalse(ParentalLeave::countsDate(ParentalLeave::PATERNITY, $saturday));
        $this->assertTrue(ParentalLeave::countsDate(ParentalLeave::PATERNITY, $monday));
        $this->assertTrue(ParentalLeave::countsDate(ParentalLeave::MATERNITY, $saturday));
        $this->assertTrue(ParentalLeave::countsDate('vacation_leave', $saturday));
        $this->assertTrue(ParentalLeave::countsDate(null, $saturday));
    }

    public function test_maternity_leave_end_date_is_105_days_from_the_start_date(): void
    {
        $this->assertTrue(ParentalLeave::hasFixedDuration(ParentalLeave::MATERNITY));

        $end = ParentalLeave::fixedEndDate(ParentalLeave::MATERNITY, '2026-12-07');
        $this->assertSame('2027-03-21', $end);
        $this->assertSame(105, ParentalLeave::requestedDays('2026-12-07', $end));

        // Leap year: Feb 29 is counted.
        $this->assertSame('2028-04-14', ParentalLeave::fixedEndDate(ParentalLeave::MATERNITY, '2028-01-01'));
    }

    public function test_paternity_leave_end_date_is_the_7th_working_day_from_the_start_date(): void
    {
        $this->assertTrue(ParentalLeave::hasFixedDuration(ParentalLeave::PATERNITY));

        // Monday start: Mon-Fri, then Mon and Tue of the following week.
        $end = ParentalLeave::fixedEndDate(ParentalLeave::PATERNITY, '2026-12-07');
        $this->assertSame('2026-12-15', $end);
        $this->assertSame(7, ParentalLeave::requestedDays('2026-12-07', $end, ParentalLeave::PATERNITY));

        // Friday start: the weekend right after day 1 is skipped.
        $this->assertSame('2026-12-21', ParentalLeave::fixedEndDate(ParentalLeave::PATERNITY, '2026-12-11'));
        // Weekend start: counting begins on the following Monday.
        $this->assertSame('2026-12-22', ParentalLeave::fixedEndDate(ParentalLeave::PATERNITY, '2026-12-12'));
        $this->assertSame('2026-12-22', ParentalLeave::fixedEndDate(ParentalLeave::PATERNITY, '2026-12-13'));
        // Crosses into the next year.
        $this->assertSame('2027-01-06', ParentalLeave::fixedEndDate(ParentalLeave::PATERNITY, '2026-12-29'));
    }

    public function test_other_leave_types_have_no_derived_end_date(): void
    {
        $this->assertFalse(ParentalLeave::hasFixedDuration('vacation_leave'));
        $this->assertFalse(ParentalLeave::hasFixedDuration(null));
        $this->assertNull(ParentalLeave::fixedEndDate('vacation_leave', '2026-12-07'));
        $this->assertNull(ParentalLeave::fixedEndDate(null, '2026-12-07'));
    }

    public function test_derived_end_date_needs_a_valid_start_date(): void
    {
        $this->assertNull(ParentalLeave::fixedEndDate(ParentalLeave::MATERNITY, null));
        $this->assertNull(ParentalLeave::fixedEndDate(ParentalLeave::MATERNITY, ''));
        $this->assertNull(ParentalLeave::fixedEndDate(ParentalLeave::MATERNITY, 'not-a-date'));
        $this->assertNull(ParentalLeave::fixedEndDate(ParentalLeave::MATERNITY, ['2026-12-07']));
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
        $this->assertTrue($rules['maternity_leave']['autoEndDate']);
        $this->assertTrue($rules['paternity_leave']['autoEndDate']);
        $this->assertFalse($rules['maternity_leave']['weekdaysOnly']);
        $this->assertTrue($rules['paternity_leave']['weekdaysOnly']);
    }

    private function makeUser(string $role, ?string $gender): User
    {
        $user = new User;
        $user->role = $role;
        $user->gender = $gender;

        return $user;
    }
}
