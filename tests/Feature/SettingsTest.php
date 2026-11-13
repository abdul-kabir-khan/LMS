<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Services\Settings;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_shipped_configuration_is_the_default(): void
    {
        $settings = app(Settings::class);

        $this->assertSame((string) config('institute.currency'), $settings->currency());
        $this->assertSame((int) config('institute.attendance_threshold_percent'), $settings->attendanceThresholdPercent());
        $this->assertSame('fallback', $settings->get('never_set', 'fallback'));
    }

    public function test_a_branch_value_overrides_the_institute_default(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();
        $settings = app(Settings::class);

        $settings->set('fee_grace_days', 7);
        $settings->set('fee_grace_days', 21, $alpha->id);

        app(BranchContext::class)->set($alpha->id);
        $this->assertSame(21, $settings->feeGraceDays(), 'The branch override wins.');

        app(BranchContext::class)->set($beta->id);
        $this->assertSame(7, $settings->feeGraceDays(), 'Another branch keeps the institute default.');
    }

    public function test_a_write_is_visible_on_the_next_read(): void
    {
        $settings = app(Settings::class);
        $settings->set('currency', 'PKR');

        // Warm the cache, then change the value.
        $this->assertSame('PKR', $settings->currency());
        $settings->set('currency', 'USD');

        $this->assertSame('USD', $settings->currency(), 'A write must not leave a stale cached map.');
    }

    public function test_a_branch_value_can_be_removed_to_fall_back(): void
    {
        $branch = Branch::factory()->create();
        $settings = app(Settings::class);

        $settings->set('attendance_threshold_percent', 60);
        $settings->set('attendance_threshold_percent', 90, $branch->id);

        app(BranchContext::class)->set($branch->id);
        $this->assertSame(90, $settings->attendanceThresholdPercent());

        $settings->forget('attendance_threshold_percent', $branch->id);

        $this->assertSame(60, $settings->attendanceThresholdPercent());
    }

    public function test_the_student_number_prefix_comes_from_settings(): void
    {
        $settings = app(Settings::class);
        $settings->set('student_number_prefix', 'CAMP');
        $settings->set('student_number_padding', 3);

        $student = Student::factory()->create(['student_no' => null]);
        $year = (int) now()->format('Y');

        $this->assertSame("CAMP-{$year}-001", $student->student_no);
    }

    public function test_all_merges_branch_values_over_institute_defaults(): void
    {
        $branch = Branch::factory()->create();
        $settings = app(Settings::class);

        $settings->set('currency', 'PKR');
        $settings->set('fee_grace_days', 14, $branch->id);

        app(BranchContext::class)->set($branch->id);
        $all = $settings->all();

        $this->assertSame('PKR', $all['currency']);
        $this->assertSame(14, $all['fee_grace_days']);
    }

    public function test_the_same_key_may_only_exist_once_per_scope(): void
    {
        $settings = app(Settings::class);

        $settings->set('currency', 'PKR');
        $settings->set('currency', 'USD');

        $this->assertSame('USD', $settings->currency());
        $this->assertSame(1, Setting::query()->where('key', 'currency')->count());
    }
}
