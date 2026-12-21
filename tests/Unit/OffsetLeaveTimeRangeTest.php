<?php

namespace Tests\Unit;

use App\Support\OffsetLeaveTimeRange;
use Tests\TestCase;

class OffsetLeaveTimeRangeTest extends TestCase
{
    public function test_gap_between_from_and_to_is_the_hours_to_deduct(): void
    {
        $resolved = OffsetLeaveTimeRange::resolve('08:00', '12:30');

        $this->assertSame('08:00', $resolved['from']);
        $this->assertSame('12:30', $resolved['to']);
        $this->assertSame(270, $resolved['minutes']);
        $this->assertSame('04:30', $resolved['hours']);
    }

    public function test_times_must_stay_within_eight_am_and_ten_pm(): void
    {
        $early = OffsetLeaveTimeRange::resolve('07:59', '12:00');
        $late = OffsetLeaveTimeRange::resolve('08:00', '22:01');
        $window = OffsetLeaveTimeRange::resolve('08:00', '22:00');

        $this->assertSame('offset_time_from', $early['field']);
        $this->assertSame('offset_time_to', $late['field']);
        $this->assertSame('14:00', $window['hours']);
    }

    public function test_time_to_must_be_after_time_from(): void
    {
        $resolved = OffsetLeaveTimeRange::resolve('13:00', '13:00');

        $this->assertSame('offset_time_to', $resolved['field']);
    }

    public function test_reason_round_trip_keeps_display_times(): void
    {
        $lines = OffsetLeaveTimeRange::detailLines('08:00', '17:00', '09:00');
        $parsed = OffsetLeaveTimeRange::parseFromReason("Offset Request Details:\n".$lines.'Hours to Deduct: 09:00');

        $this->assertSame('08:00', $parsed['from']);
        $this->assertSame('17:00', $parsed['to']);
        $this->assertSame('8:00 AM', OffsetLeaveTimeRange::displayLabel('08:00'));
        $this->assertSame('10:00 PM', OffsetLeaveTimeRange::displayLabel('22:00'));
    }
}
