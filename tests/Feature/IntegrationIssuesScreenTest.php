<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Course;
use App\Modules\Finance\Models\Refund;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** Integration Issues screen scoping tests (SECURITY.md §3.3).

 * Pins the visibleTo()/policy() scope to the controller logic rather than
 * duplicating it in the test: whatever the list query filters, the same
 * permission check gates direct actions (retry/dismiss/assign-branch).
 *
 * See docs/SECURITY.md §3.3 for the scoping rules.
 */
final class IntegrationIssuesScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /** ---- Scenario 1: branch actor + null-branch row ---- */
    public function test_branch_actor_see_null_branch_row_is_hidden(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();

        // Null-branch row (institute-level action) + foreign branch actor.
        $job = Outbox::create([
            'entity_type' => Course::class,
            'entity_id' => 1,
            'branch_id' => null,   // <--- no branch
            'action' => 'sync_push',
            'state' => 'dead',
            'retry_count' => Outbox::MAX_ATTEMPTS,
            'dead_at' => now(),
            'idempotency_key' => 'null-branch-test',
        ]);

        $branchAdmin = $this->userWithRole('branch_admin', $own);

        // The list query scope should hide rows the branch admin cannot act on.
        $visible = Outbox::query()->visibleTo($branchAdmin)->pluck('id')->all();
        $this->assertNotContains($job->id, $visible,
            'branch actor must not see a null-branch row');

        // Policy denies retry/dismiss for null-branch row to branch admin.
        $this->assertTrue(
            Gate::forUser($branchAdmin)->denies('retry', $job),
            'policy denies retry for null-branch row to branch admin',
        );
        $this->assertTrue(
            Gate::forUser($branchAdmin)->denies('dismiss', $job),
            'policy denies dismiss for null-branch row to branch admin',
        );

        // ...and the real requests answer 404, not 403: the screen refuses the
        // row without confirming it exists. The Gate result alone would still
        // pass if `authorizeAction()` stopped aborting. The token is passed
        // explicitly because this suite's APP_ENV comes from the shell, so the
        // testing bypass in VerifyCsrfToken is not guaranteed.
        $csrf = ['_token' => 'integration-issues-test'];

        $this->actingAs($branchAdmin)
            ->withSession($csrf)
            ->withHeader('X-CSRF-TOKEN', 'integration-issues-test')
            ->post('/integration-issues/'.$job->id.'/retry')
            ->assertStatus(404);

        $this->actingAs($branchAdmin)
            ->withSession($csrf)
            ->withHeader('X-CSRF-TOKEN', 'integration-issues-test')
            ->post('/integration-issues/'.$job->id.'/dismiss', ['reason' => 'not mine'])
            ->assertStatus(404);

        // A refused request changed nothing: the row is still dead and unplaced.
        $unchanged = $job->fresh();
        $this->assertSame('dead', $unchanged->state, 'refused retry left the row dead');
        $this->assertNull($unchanged->branch_id, 'refused dismiss left the row unplaced');
    }

    /** ---- Scenario 2: branch filter + entity type + age ---- */
    public function test_branch_filter_with_entity_type_and_age(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();

        // Dead rows for different entity types and ages.
        $ownJob1 = Outbox::create([
            'entity_type' => Course::class,
            'entity_id' => 1,
            'branch_id' => $own->id,
            'action' => 'sync_push',
            'state' => 'dead',
            'retry_count' => Outbox::MAX_ATTEMPTS,
            'dead_at' => now(),
            'idempotency_key' => 'filter-test-1',
        ]);

        $ownJob2 = Outbox::create([
            'entity_type' => Refund::class,
            'entity_id' => 1,
            'branch_id' => $own->id,
            'action' => 'sync_push',
            'state' => 'dead',
            'retry_count' => Outbox::MAX_ATTEMPTS,
            'dead_at' => now(),
            'idempotency_key' => 'filter-test-2',
        ]);

        $foreignJob = Outbox::create([
            'entity_type' => Course::class,
            'entity_id' => 2,
            'branch_id' => $foreign->id,
            'action' => 'sync_push',
            'state' => 'dead',
            'retry_count' => Outbox::MAX_ATTEMPTS,
            'dead_at' => now(),
            'idempotency_key' => 'filter-test-3',
        ]);

        // The same branch and type, but two days old: the age filter must keep
        // this one and drop the rows created "now".
        $oldJob = Outbox::create([
            'entity_type' => Course::class,
            'entity_id' => 3,
            'branch_id' => $own->id,
            'action' => 'sync_push',
            'state' => 'dead',
            'retry_count' => Outbox::MAX_ATTEMPTS,
            'dead_at' => now()->subDays(2),
            'idempotency_key' => 'filter-test-old',
        ]);

        $branchAdmin = $this->userWithRole('branch_admin', $own);

        // Filter by branch=own + entity_type=Course should show only own Course rows.
        $visible = Outbox::query()
            ->where('branch_id', $own->id)
            ->where('entity_type', Course::class)
            ->visibleTo($branchAdmin)
            ->pluck('id')
            ->all();
        $visibleIds = array_values($visible);
        sort($visibleIds);
        $this->assertSame([$ownJob1->id, $oldJob->id], $visibleIds,
            'branch filter + entity_type shows the branch Course rows and nothing else');

        // Age=24h is the cut-off "dead for at least a day": it must keep the
        // two-day-old row and drop the ones that died just now. Asserted on the
        // screen's own list, so a filter that is accepted but not applied fails.
        $aged = $this->actingAs($branchAdmin)
            ->get('/integration-issues?branch='.$own->id.'&entity_type='.urlencode(Course::class).'&age=24h');
        $aged->assertStatus(200);

        $shown = collect($aged->viewData('deadJobs')->items())->pluck('id')->all();

        $this->assertContains($oldJob->id, $shown,
            'the age filter keeps a row older than the cut-off');
        $this->assertNotContains($ownJob1->id, $shown,
            'the age filter drops a row that died just now');
        $this->assertNotContains($foreignJob->id, $shown,
            'the age filter does not widen the branch scope');
    }

    /** ---- Scenario 3: filter surviving pagination (withQueryString) ---- */
    public function test_filters_survive_pagination_with_querystring(): void
    {
        $own = Branch::factory()->create();

        // 30 dead Course rows, two days old: two pages at PER_PAGE=25, and old
        // enough that the 24h age filter still describes them. Every filter
        // narrows the list, so one dropped from the page links shows up here.
        foreach (range(1, 30) as $i) {
            Outbox::create([
                'entity_type' => Course::class,
                'entity_id' => $i,
                'branch_id' => $own->id,
                'action' => 'sync_push',
                'state' => 'dead',
                'retry_count' => Outbox::MAX_ATTEMPTS,
                'dead_at' => now()->subDays(2),
                'idempotency_key' => 'pag-test-'.$i,
            ]);
        }

        $branchAdmin = $this->userWithRole('branch_admin', $own);

        // Each filter the screen offers, in one query string, so a page link
        // that drops any of them is a failure rather than a smaller list.
        $filters = 'branch='.$own->id
            .'&entity_type='.urlencode(Course::class)
            .'&age=24h';

        foreach ([1, 2] as $page) {
            $response = $this->actingAs($branchAdmin)
                ->get('/integration-issues?'.$filters.'&page='.$page);

            $response->assertStatus(200);

            $html = $response->getContent();
            $other = $page === 1 ? 2 : 1;

            $this->assertStringContainsString('branch='.$own->id, $html,
                'page '.$page.' keeps the branch filter in its links');
            $this->assertStringContainsString('entity_type='.urlencode(Course::class), $html,
                'page '.$page.' keeps the entity_type filter in its links');
            $this->assertStringContainsString('age=24h', $html,
                'page '.$page.' keeps the age filter in its links');
            $this->assertStringContainsString('page='.$other, $html,
                'page '.$page.' links to page '.$other);
        }
    }

    /** ---- Scenario 4: institute actor acting on null-branch row ---- */
    public function test_institute_actor_can_act_on_null_branch_row(): void
    {
        $foreign = Branch::factory()->create();

        // Null-branch row (institute-level).
        $job = Outbox::create([
            'entity_type' => Course::class,
            'entity_id' => 1,
            'branch_id' => null,
            'action' => 'sync_push',
            'state' => 'dead',
            'retry_count' => Outbox::MAX_ATTEMPTS,
            'dead_at' => now(),
            'idempotency_key' => 'institute-null-test',
        ]);

        $instituteAdmin = $this->userWithRole('super_admin', null);

        // Institute actor should see the null-branch row.
        $visible = Outbox::query()->visibleTo($instituteAdmin)->pluck('id')->all();
        $this->assertContains($job->id, $visible,
            'institute actor must see null-branch rows');

        // Institute actor should be able to retry/dismiss.
        $this->assertTrue(
            Gate::forUser($instituteAdmin)->allows('retry', $job),
            'super admin may retry null-branch row',
        );
        $this->assertTrue(
            Gate::forUser($instituteAdmin)->allows('dismiss', $job),
            'super admin may dismiss null-branch row',
        );
    }

    /** ---- Scenario 5: dismissed rows stay readable on their own tab ---- */
    public function test_dismissed_row_is_readable_on_the_dismissed_tab(): void
    {
        $branch = Branch::factory()->create();
        $reader = $this->userWithRole('super_admin', null);
        $actor = $this->userWithRole('super_admin', null);

        $job = $this->job($branch);
        $job->forceFill([
            'state' => 'dismissed',
            'dismissed_at' => now(),
            'dismiss_reason' => 'Enrolment was created by hand in Moodle.',
            'dismissed_by' => $actor->id,
        ])->save();

        // The dead list is unchanged: a dismissed row is not waiting for anyone.
        $dead = $this->actingAs($reader)->get('/integration-issues');
        $dead->assertStatus(200);
        $deadIds = collect($dead->viewData('deadJobs')->items())->pluck('id')->all();
        $this->assertNotContains($job->id, $deadIds, 'a dismissed row is off the dead list');

        // ...and it is browseable, with the reason and the actor that the
        // dismissal wrote. Without this tab those two columns were written and
        // never shown again before retention deleted the row.
        $dismissed = $this->actingAs($reader)->get('/integration-issues?state=dismissed');
        $dismissed->assertStatus(200);

        $shown = collect($dismissed->viewData('deadJobs')->items())->pluck('id')->all();
        $this->assertContains($job->id, $shown, 'the dismissed tab lists the row');
        $this->assertTrue($dismissed->viewData('showingDismissed'), 'the view knows it is the dismissed list');

        $dismissed->assertSee('Enrolment was created by hand in Moodle.');
        $dismissed->assertSee($actor->name);

        // Read-only: nothing here can act on a row whose work is over.
        $dismissed->assertDontSee('Retry selected');
        $dismissed->assertDontSee('Dismiss selected');

        // The filter submits back to this screen, so it has to carry the list it
        // is filtering or it would silently return the dead one.
        $dismissed->assertSee('name="state" value="dismissed"', false);
    }

    public function test_dismissed_list_keeps_the_branch_scope(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();
        $actor = $this->userWithRole('super_admin', null);
        $branchAdmin = $this->userWithRole('branch_admin', $own);

        $foreignJob = $this->job($foreign);
        $foreignJob->forceFill([
            'state' => 'dismissed',
            'dismissed_at' => now(),
            'dismiss_reason' => 'Another branch gave up on this job.',
            'dismissed_by' => $actor->id,
        ])->save();

        // The second list must not widen the first list's scope (SECURITY.md
        // §3.3): its rows name students too.
        $response = $this->actingAs($branchAdmin)->get('/integration-issues?state=dismissed');
        $response->assertStatus(200);

        $shown = collect($response->viewData('deadJobs')->items())->pluck('id')->all();
        $this->assertNotContains($foreignJob->id, $shown,
            "another branch's dismissal stays invisible to a branch actor");
        $response->assertDontSee('Another branch gave up on this job.');
    }

    /** ---- Scenario 6: a failed row is visible and can be released ---- */
    public function test_a_failed_row_is_listed_and_retry_now_releases_it(): void
    {
        $branch = Branch::factory()->create();
        $admin = $this->userWithRole('branch_admin', $branch);

        $wait = now()->addHours(6);
        $job = $this->failedRow($branch, 'failed-release');
        $job->forceFill(['next_attempt_at' => $wait])->save();

        $response = $this->actingAs($admin)->get('/integration-issues?state=retrying');
        $response->assertStatus(200);

        $shown = collect($response->viewData('deadJobs')->items())->pluck('id')->all();
        $this->assertContains($job->id, $shown, 'the failed list shows a row that is still retrying');
        $response->assertSee('Moodle refused the enrolment.');
        $response->assertSee(__('platform.integration_issues.retry_now'));

        // Its attempts are not spent, so it is not on the dead list.
        $dead = $this->actingAs($admin)->get('/integration-issues');
        $deadIds = collect($dead->viewData('deadJobs')->items())->pluck('id')->all();
        $this->assertNotContains($job->id, $deadIds, 'a failed row is not dead work');

        $this->retryRow($admin, $job)->assertRedirect();

        $after = $job->fresh();
        $this->assertSame('retrying', $after->state, 'releasing keeps the row retrying');
        $this->assertNull($after->next_attempt_at, 'the next run claims it now');
        $this->assertSame(1, $after->retry_count, 'releasing spends no attempt');
    }

    public function test_another_branch_cannot_release_a_failed_row(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();
        $admin = $this->userWithRole('branch_admin', $own);

        $wait = now()->addHours(6);
        $job = $this->failedRow($foreign, 'failed-foreign');
        $job->forceFill(['next_attempt_at' => $wait])->save();

        $this->retryRow($admin, $job)->assertStatus(404);

        $after = $job->fresh();
        $this->assertSame('retrying', $after->state);
        $this->assertNotNull($after->next_attempt_at, "another branch's row keeps its wait");
    }

    public function test_any_role_holding_the_permission_may_retry_but_only_in_its_own_branch(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();

        // `course_coordinator` and `support` hold learning.sync.retry and reach
        // the screen, so the policy has to let them act there. The branch rule
        // is what stays: the row's payload can name a student.
        $coordinator = $this->userWithRole('course_coordinator', $own);
        $support = $this->userWithRole('support', $own);

        $mine = $this->failedRow($own, 'failed-coordinator-own');
        $this->retryRow($coordinator, $mine)->assertRedirect();
        $this->assertNull($mine->fresh()?->next_attempt_at, 'a coordinator releases its own branch row');

        $supportRow = $this->failedRow($own, 'failed-support-own');
        $this->retryRow($support, $supportRow)->assertRedirect();
        $this->assertNull($supportRow->fresh()?->next_attempt_at, 'support releases its own branch row');

        $theirs = $this->failedRow($foreign, 'failed-coordinator-foreign');
        $this->retryRow($coordinator, $theirs)->assertNotFound();
        $this->assertNotNull($theirs->fresh()?->next_attempt_at, "another branch's row keeps its wait");

        // Without the permission there is no link and no route in, so the policy
        // refusing is what keeps all three in step. The instructor is in the same
        // branch and the row is retryable, so only the permission can refuse it.
        $instructorRow = $this->failedRow($own, 'failed-instructor-own');
        $instructor = $this->userWithRole('instructor', $own);
        $this->assertTrue($instructor->cannot('retry', $instructorRow));
    }

    public function test_the_navigation_link_is_shown_only_to_roles_that_may_retry(): void
    {
        $branch = Branch::factory()->create();

        $allowed = $this->userWithRole('branch_admin', $branch);
        $denied = $this->userWithRole('instructor', $branch);

        // The page is reachable, so the link is the only difference: a role
        // without the permission must not be pointed at a 403.
        $this->actingAs($allowed)
            ->get('/')
            ->assertOk()
            ->assertSee(route('integration-issues.index'), false)
            ->assertSee(__('ui.nav.integration_issues'));

        $this->actingAs($denied)
            ->get('/')
            ->assertOk()
            ->assertDontSee(route('integration-issues.index'), false);
    }

    public function test_invalid_state_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $reader = $this->userWithRole('super_admin', null);

        // The list is a closed set of two: an arbitrary state must not become a
        // query that reads rows the screen has no columns for.
        $this->actingAs($reader)
            ->get('/integration-issues?state=succeeded')
            ->assertSessionHasErrors('state');
    }

    /** Helper: create a dead outbox row for a branch. */
    private function job(Branch $branch): Outbox
    {
        return Outbox::create([
            'entity_type' => Course::class,
            'entity_id' => 1,
            'branch_id' => $branch->id,
            'action' => 'sync_push',
            'state' => 'dead',
            'retry_count' => Outbox::MAX_ATTEMPTS,
            'dead_at' => now(),
            'idempotency_key' => 'test:'.$branch->id,
        ]);
    }

    /** Helper: create a failed (still retrying) outbox row for a branch. */
    private function failedRow(Branch $branch, string $key): Outbox
    {
        return Outbox::create([
            'entity_type' => 'enrollment_push',
            'entity_id' => 1,
            'branch_id' => $branch->id,
            'action' => 'push',
            'state' => 'retrying',
            'retry_count' => 1,
            'failed_at' => now(),
            'last_error' => 'Moodle refused the enrolment.',
            'next_attempt_at' => now()->addMinutes(5),
            'idempotency_key' => $key,
        ]);
    }

    /** Submit the single-row retry with a valid CSRF token. */
    private function retryRow(User $user, Outbox $job)
    {
        return $this->actingAs($user)
            ->withSession(['_token' => 'integration-issues-test'])
            ->withHeader('X-CSRF-TOKEN', 'integration-issues-test')
            ->post('/integration-issues/'.$job->id.'/retry');
    }

    /** Helper: create a user with a role. */
    private function userWithRole(string $role, ?Branch $branch): User
    {
        $user = User::factory()->create(['branch_id' => $branch?->id]);
        $user->assignRole($role);

        return $user;
    }
}
