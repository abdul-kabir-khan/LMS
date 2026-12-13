<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Academics\Enums\AttendanceStatus;
use App\Modules\Academics\Services\StudentAttendance;
use PHPUnit\Framework\TestCase;

final class AttendancePercentageTest extends TestCase
{
    public function test_late_is_attended_and_excused_does_not_lower_the_percentage(): void
    {
        $scores = StudentAttendance::calculate([AttendanceStatus::Late, AttendanceStatus::Present, AttendanceStatus::Absent, AttendanceStatus::Present, AttendanceStatus::Excused], 75);
        $this->assertSame(75.0, $scores['percent']);
        $this->assertFalse($scores['below']);
        $this->assertNull(StudentAttendance::calculate([AttendanceStatus::Excused], 75)['percent']);
        $this->assertFalse(StudentAttendance::calculate([], 75)['below']);
    }
}
