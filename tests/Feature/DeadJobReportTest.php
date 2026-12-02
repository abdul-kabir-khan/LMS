<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Platform\Support\DeadJobReport;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Dead-job alerting (ADR-008): dead work per branch, pushed instead of waiting
 * for someone to open the Integration Issues screen.
 *
 * Three surfaces ask the same question and must agree: the report, the hourly
 * command (non-zero exit on breach) and the probe (503 on breach). The tests
 * pin the boundaries too — "more than the limit" means a row exactly at the
 * limit is not an alert, and the same for the age.
 */
final class DeadJobReportTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();

        $this->freezeTime();

        $this->branch = Branch::factory()->create(['name' => 'Lahore Campus']);
    }

    public function test_it_groups_dead_rows_by_branch_with_the_oldest_age_and_highest_attempts(): void
    {
        $multan = Branch::factory()->create(['name' => 'Multan Campus']);

        $this->deadRow(['dead_at' => now()->subMinutes(120), 'retry_count' => 3]);
        $this->deadRow(['dead_at' => now()->subMinutes(10), 'retry_count' => Outbox::MAX_ATTEMPTS]);
        $this->deadRow(['branch_id' => $multan->id, 'dead_at' => now()->subMinutes(30)]);

        $byBranch = collect(DeadJobReport::fromConfig()->buckets())->keyBy('branch');

        $this->assertCount(2, $byBranch);

        $this->assertSame(2, $byBranch['Lahore Campus']['count']);
        $this->assertSame(7200, $byBranch['Lahore Campus']['oldest_age_seconds']);
        $this->assertSame(Outbox::MAX_ATTEMPTS, $byBranch['Lahore Campus']['max_attempts']);

        $this->assertSame(1, $byBranch['Multan Campus']['count']);
        $this->assertSame(1800, $byBranch['Multan Campus']['oldest_age_seconds']);
        $this->assertSame(Outbox::MAX_ATTEMPTS, $byBranch['Multan Campus']['max_attempts']);
    }

    public function test_only_dead_rows_are_counted(): void
    {
        $this->deadRow();
        $this->deadRow(['state' => 'pending', 'dead_at' => null]);

        $this->assertSame(1, DeadJobReport::fromConfig()->total());
    }

    public function test_rows_with_no_branch_are_one_institute_wide_bucket(): void
    {
        $this->deadRow(['branch_id' => null]);
        $this->deadRow(['branch_id' => null]);

        $buckets = DeadJobReport::fromConfig()->buckets();

        $this->assertCount(1, $buckets);
        $this->assertNull($buckets[0]['branch_id']);
        $this->assertSame(DeadJobReport::UNASSIGNED, $buckets[0]['branch']);
        $this->assertSame(2, $buckets[0]['count']);
    }

    public function test_a_trashed_branch_still_names_its_rows(): void
    {
        $campus = Branch::factory()->create(['name' => 'Multan Campus']);
        $campus->delete();

        $this->deadRow(['branch_id' => $campus->id]);

        $buckets = DeadJobReport::fromConfig()->buckets();

        $this->assertSame('Multan Campus', $buckets[0]['branch']);
    }

    public function test_a_branch_at_the_count_limit_is_not_breached_and_one_over_is(): void
    {
        config(['outbox.dead_count_limit' => 1, 'outbox.dead_age_minutes' => 600]);

        $this->deadRow(['dead_at' => now()->subMinutes(5)]);
        $this->assertFalse(DeadJobReport::fromConfig()->isBreached(), 'One dead row is within a limit of one.');

        $this->deadRow(['dead_at' => now()->subMinutes(5)]);
        $this->assertTrue(DeadJobReport::fromConfig()->isBreached(), 'Two dead rows exceed a limit of one.');
    }

    public function test_a_branch_exactly_at_the_age_limit_is_not_breached_and_one_second_over_is(): void
    {
        config(['outbox.dead_count_limit' => 100, 'outbox.dead_age_minutes' => 60]);

        $row = $this->deadRow(['dead_at' => now()->subMinutes(60)]);
        $this->assertFalse(DeadJobReport::fromConfig()->isBreached(), 'An hour old is within an hour.');

        $row->forceFill(['dead_at' => now()->subSeconds(3601)])->save();
        $this->assertTrue(DeadJobReport::fromConfig()->isBreached());
    }

    public function test_a_second_branch_is_reported_even_when_the_first_is_within_the_limit(): void
    {
        $multan = Branch::factory()->create(['name' => 'Multan Campus']);
        config(['outbox.dead_count_limit' => 1, 'outbox.dead_age_minutes' => 600]);

        $this->deadRow(['dead_at' => now()->subMinutes(5)]);
        $this->deadRow(['branch_id' => $multan->id, 'dead_at' => now()->subMinutes(5)]);
        $this->deadRow(['branch_id' => $multan->id, 'dead_at' => now()->subMinutes(5)]);

        $report = DeadJobReport::fromConfig();
        $byBranch = collect($report->buckets())->keyBy('branch');

        $this->assertFalse($byBranch['Lahore Campus']['breached']);
        $this->assertTrue($byBranch['Multan Campus']['breached']);
        $this->assertTrue($report->isBreached());
    }

    public function test_the_body_carries_the_totals_and_thresholds(): void
    {
        config(['outbox.dead_count_limit' => 5, 'outbox.dead_age_minutes' => 90]);

        $this->deadRow(['dead_at' => now()->subMinutes(20)]);

        $body = DeadJobReport::fromConfig()->toArray();

        $this->assertSame('ok', $body['status']);
        $this->assertFalse($body['breached']);
        $this->assertSame(1, $body['total']);
        $this->assertSame(1200, $body['oldest_age_seconds']);
        $this->assertSame(['count_limit' => 5, 'age_seconds' => 5400], $body['thresholds']);
        $this->assertCount(1, $body['buckets']);
    }

    public function test_an_empty_outbox_reports_ok(): void
    {
        $report = DeadJobReport::fromConfig();

        $this->assertSame([], $report->buckets());
        $this->assertSame(0, $report->total());
        $this->assertFalse($report->isBreached());
        $this->assertSame(0, $report->toArray()['oldest_age_seconds']);
    }

    public function test_human_age_is_readable(): void
    {
        $this->assertSame('9s', DeadJobReport::humanAge(9));
        $this->assertSame('45m 5s', DeadJobReport::humanAge(2705));
        $this->assertSame('1h 30m', DeadJobReport::humanAge(5400));
        $this->assertSame('2d 3h', DeadJobReport::humanAge(183_600));
    }

    public function test_an_institute_level_role_reads_every_branch(): void
    {
        config(['outbox.dead_count_limit' => 10, 'outbox.dead_age_minutes' => 600]);

        $this->deadRow(['dead_at' => now()->subMinutes(5)]);
        $this->deadRow(['branch_id' => null, 'dead_at' => now()->subMinutes(5)]);

        $response = $this->actingAs($this->userWithRole('super_admin'))
            ->getJson(route('health.outbox-dead'))
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('breached', false)
            ->assertJsonPath('total', 2);

        $this->assertCount(2, $response->json('buckets'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('noindex', $response->headers->get('X-Robots-Tag'));
    }

    public function test_the_probe_answers_503_when_a_threshold_is_breached(): void
    {
        // The default count limit is zero: one dead row is an alert.
        $this->deadRow(['dead_at' => now()->subMinutes(5)]);

        $response = $this->actingAs($this->userWithRole('super_admin'))
            ->getJson(route('health.outbox-dead'))
            ->assertStatus(503)
            ->assertJsonPath('status', 'alerting')
            ->assertJsonPath('breached', true)
            ->assertJsonPath('total', 1);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_a_branch_role_with_the_permission_cannot_read_every_branch(): void
    {
        // The body names every branch's dead work; `learning.sync.retry` alone
        // is not authority to read it.
        $this->deadRow();

        $this->actingAs($this->userWithRole('branch_admin'))
            ->getJson(route('health.outbox-dead'))
            ->assertForbidden();
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $this->get(route('health.outbox-dead'))->assertRedirect(route('login'));
    }

    public function test_the_command_succeeds_when_nothing_is_dead(): void
    {
        $this->artisan('outbox:dead-report')
            ->assertExitCode(0)
            ->expectsOutputToContain('No dead outbox rows.');
    }

    public function test_the_command_exits_non_zero_when_a_branch_breaches_the_threshold(): void
    {
        $this->deadRow(['dead_at' => now()->subMinutes(5)]);

        $this->artisan('outbox:dead-report')
            ->assertExitCode(1)
            ->expectsOutputToContain('Lahore Campus');
    }

    public function test_the_command_stays_successful_while_the_branches_are_within_the_limits(): void
    {
        config(['outbox.dead_count_limit' => 1, 'outbox.dead_age_minutes' => 600]);

        $this->deadRow(['dead_at' => now()->subMinutes(5)]);

        $this->artisan('outbox:dead-report')->assertExitCode(0);
    }

    public function test_the_command_can_emit_the_report_as_json(): void
    {
        config(['outbox.dead_count_limit' => 5, 'outbox.dead_age_minutes' => 600]);

        $this->deadRow(['dead_at' => now()->subMinutes(5)]);

        $exitCode = Artisan::call('outbox:dead-report', ['--json' => true]);
        /** @var array<string, mixed> $body */
        $body = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $exitCode);
        $this->assertSame(1, $body['total']);
        $this->assertFalse($body['breached']);
        $this->assertSame('Lahore Campus', $body['buckets'][0]['branch']);
        $this->assertSame(1, $body['buckets'][0]['count']);
    }

    /** @param array<string, mixed> $attributes */
    private function deadRow(array $attributes = []): Outbox
    {
        return Outbox::create(array_merge([
            'entity_type' => 'enrollment_push',
            'entity_id' => 1,
            'branch_id' => $this->branch->id,
            'action' => 'push',
            'state' => 'dead',
            'retry_count' => Outbox::MAX_ATTEMPTS,
            'dead_at' => now()->subMinutes(5),
            'idempotency_key' => 'dead-report:'.Str::uuid(),
        ], $attributes));
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['branch_id' => $this->branch->id]);
        $user->assignRole($role);

        return $user;
    }
}
