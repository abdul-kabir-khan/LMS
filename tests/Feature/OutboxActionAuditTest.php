<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Retry and dismiss leave an audit trail (SECURITY.md §3.3, §7).
 *
 * These are the privileged mutations that re-drive an external call, and the
 * outbox row only keeps its last state: `dismissed_by`/`dismiss_reason` say who
 * gave up on the job and why, and a retry would otherwise leave no trace at all.
 * The audit entry is what makes "who replayed this sync, and when" answerable
 * after the row has moved on.
 *
 * The token is passed explicitly because this suite's APP_ENV comes from the
 * shell, so the testing bypass in VerifyCsrfToken is not guaranteed.
 */
final class OutboxActionAuditTest extends TestCase
{
    use RefreshDatabase;

    private const CSRF = 'outbox-action-audit-test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_retry_writes_an_audit_row(): void
    {
        $branch = Branch::factory()->create();
        $admin = $this->userWithRole('branch_admin', $branch);
        $job = $this->deadJob($branch, 'audit-retry');

        $this->action($admin, "/integration-issues/{$job->id}/retry")
            ->assertRedirect();

        $this->assertSame('pending', $job->fresh()->state, 'retry re-queued the row');

        $entry = $this->auditEntry('outbox.retried', $job);

        $this->assertNotNull($entry, 'retry wrote an audit row');
        $this->assertSame($admin->id, $entry->actor_id, 'the entry names the actor');
        $this->assertSame($branch->id, $entry->branch_id, 'the entry carries the row branch');
        $this->assertSame('dead', $entry->before['state'], 'the entry records the state it came from');
        $this->assertSame('pending', $entry->after['state'], 'the entry records the state it wrote');
    }

    public function test_dismiss_writes_an_audit_row_with_the_reason(): void
    {
        $branch = Branch::factory()->create();
        $admin = $this->userWithRole('branch_admin', $branch);
        $job = $this->deadJob($branch, 'audit-dismiss');

        $this->action($admin, "/integration-issues/{$job->id}/dismiss", ['reason' => 'Course removed in Moodle'])
            ->assertRedirect();

        $row = $job->fresh();
        $this->assertSame('dismissed', $row->state, 'dismiss moved the row');
        $this->assertSame($admin->id, $row->dismissed_by, 'the row names who dismissed it');
        $this->assertSame('Course removed in Moodle', $row->dismiss_reason);

        $entry = $this->auditEntry('outbox.dismissed', $job);

        $this->assertNotNull($entry, 'dismiss wrote an audit row');
        $this->assertSame($admin->id, $entry->actor_id, 'the entry names the actor');
        $this->assertSame($branch->id, $entry->branch_id, 'the entry carries the row branch');
        $this->assertSame('dead', $entry->before['state'], 'the entry records the state it came from');
        $this->assertSame('dismissed', $entry->after['state'], 'the entry records the state it wrote');
        $this->assertSame('Course removed in Moodle', $entry->after['dismiss_reason'],
            'the entry keeps the reason after the row is gone from the screen');
    }

    public function test_bulk_retry_writes_one_audit_row_per_moved_row(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();
        $admin = $this->userWithRole('branch_admin', $own);

        $first = $this->deadJob($own, 'bulk-retry-a');
        $second = $this->deadJob($own, 'bulk-retry-b');
        $outside = $this->deadJob($foreign, 'bulk-retry-outside');

        $this->action($admin, '/integration-issues/bulk/retry', [
            'jobs' => [$first->id, $second->id, $outside->id],
        ])->assertRedirect();

        $this->assertSame('pending', $first->fresh()->state);
        $this->assertSame('pending', $second->fresh()->state);
        $this->assertSame('dead', $outside->fresh()->state,
            'an id from another branch is skipped, not acted on');

        foreach ([$first, $second] as $job) {
            $entries = $this->auditEntries('outbox.retried', $job);

            $this->assertCount(1, $entries, 'each moved row owns exactly one entry');
            $this->assertSame($admin->id, $entries[0]->actor_id, 'the entry names the actor');
            $this->assertSame($own->id, $entries[0]->branch_id);
            $this->assertSame('dead', $entries[0]->before['state']);
            $this->assertSame('pending', $entries[0]->after['state']);
        }

        $this->assertCount(0, $this->auditEntries('outbox.retried', $outside),
            'a row the request skipped claims no entry');
    }

    public function test_bulk_dismiss_writes_one_audit_row_per_moved_row(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();
        $admin = $this->userWithRole('branch_admin', $own);

        $first = $this->deadJob($own, 'bulk-dismiss-a');
        $second = $this->deadJob($own, 'bulk-dismiss-b');
        $outside = $this->deadJob($foreign, 'bulk-dismiss-outside');

        $this->action($admin, '/integration-issues/bulk/dismiss', [
            'jobs' => [$first->id, $second->id, $outside->id],
            'reason' => 'Bulk clear after the outage',
        ])->assertRedirect();

        foreach ([$first, $second] as $job) {
            $row = $job->fresh();
            $this->assertSame('dismissed', $row->state, 'bulk dismiss moved the row');
            $this->assertSame($admin->id, $row->dismissed_by, 'the row names the actor');
            $this->assertSame('Bulk clear after the outage', $row->dismiss_reason);

            $entries = $this->auditEntries('outbox.dismissed', $job);

            $this->assertCount(1, $entries, 'each moved row owns exactly one entry');
            $this->assertSame($admin->id, $entries[0]->actor_id);
            $this->assertSame('dismissed', $entries[0]->after['state']);
            $this->assertSame('Bulk clear after the outage', $entries[0]->after['dismiss_reason'],
                'the shared reason reaches every entry');
        }

        $this->assertSame('dead', $outside->fresh()->state,
            'an id from another branch is skipped, not acted on');
        $this->assertCount(0, $this->auditEntries('outbox.dismissed', $outside));
    }

    public function test_a_refused_action_writes_no_audit_row(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();
        $admin = $this->userWithRole('branch_admin', $own);
        $job = $this->deadJob($foreign, 'audit-refused');

        $this->action($admin, "/integration-issues/{$job->id}/retry")->assertStatus(404);
        $this->action($admin, "/integration-issues/{$job->id}/dismiss", ['reason' => 'nope'])
            ->assertStatus(404);

        $this->assertSame('dead', $job->fresh()->state, 'the row was not moved');

        // Only outbox actions are counted: the setup itself adds branch and user
        // entries through the audit observer.
        $this->assertSame(0, AuditLog::query()
            ->whereIn('action', ['outbox.retried', 'outbox.dismissed'])
            ->count(), 'a request that lost or was refused must not claim an entry');
    }

    /** Submit one action with a valid CSRF token. */
    private function action(User $user, string $uri, array $payload = [])
    {
        return $this->actingAs($user)
            ->withSession(['_token' => self::CSRF])
            ->withHeader('X-CSRF-TOKEN', self::CSRF)
            ->post($uri, $payload);
    }

    private function auditEntry(string $action, Outbox $job): ?AuditLog
    {
        return AuditLog::query()
            ->where('action', $action)
            ->where('entity_type', Outbox::class)
            ->where('entity_id', (string) $job->id)
            ->latest('id')
            ->first();
    }

    /** @return list<AuditLog> */
    private function auditEntries(string $action, Outbox $job): array
    {
        return AuditLog::query()
            ->where('action', $action)
            ->where('entity_type', Outbox::class)
            ->where('entity_id', (string) $job->id)
            ->orderBy('id')
            ->get()
            ->all();
    }

    private function deadJob(Branch $branch, string $key): Outbox
    {
        return Outbox::create([
            'entity_type' => Course::class,
            'entity_id' => 1,
            'branch_id' => $branch->id,
            'action' => 'sync_push',
            'state' => 'dead',
            'retry_count' => Outbox::MAX_ATTEMPTS,
            'dead_at' => now(),
            'idempotency_key' => $key,
        ]);
    }

    private function userWithRole(string $role, ?Branch $branch): User
    {
        $user = User::factory()->create(['branch_id' => $branch?->id]);
        $user->assignRole($role);

        return $user;
    }
}
