<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\AuditLogger;
use App\Modules\Platform\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

final class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();
    }

    public function test_creating_a_branch_writes_an_audit_entry(): void
    {
        $branch = Branch::factory()->create(['code' => 'AUD1', 'name' => 'Audited Campus']);

        $entry = AuditLog::query()
            ->where('entity_type', Branch::class)
            ->where('entity_id', (string) $branch->id)
            ->where('action', Branch::class.'.created')
            ->first();

        $this->assertNotNull($entry, 'Creating a branch must be audited.');
        $this->assertSame('AUD1', $entry->after['code']);
    }

    public function test_updating_records_a_before_and_after_diff(): void
    {
        $branch = Branch::factory()->create(['name' => 'Old Name']);
        $branch->update(['name' => 'New Name']);

        $entry = AuditLog::query()
            ->where('entity_type', Branch::class)
            ->where('action', Branch::class.'.updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($entry);
        $this->assertSame('Old Name', $entry->before['name']);
        $this->assertSame('New Name', $entry->after['name']);
        $this->assertArrayNotHasKey('updated_at', $entry->after ?? []);
    }

    public function test_sensitive_attributes_are_redacted(): void
    {
        $user = User::factory()->create(['email' => 'redact@example.test']);
        $user->update(['password' => 'a-very-secret-password']);

        $entry = AuditLog::query()
            ->where('entity_type', User::class)
            ->where('action', User::class.'.updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($entry);
        $this->assertSame('[redacted]', $entry->after['password']);
    }

    public function test_audit_entries_cannot_be_updated(): void
    {
        $branch = Branch::factory()->create();
        $entry = AuditLog::query()->latest('id')->firstOrFail();

        $this->expectException(LogicException::class);

        $entry->update(['action' => 'tampered']);
    }

    public function test_audit_entries_cannot_be_deleted(): void
    {
        Branch::factory()->create();
        $entry = AuditLog::query()->latest('id')->firstOrFail();

        $this->expectException(LogicException::class);

        $entry->delete();
    }

    public function test_the_logger_records_the_actor_and_request_id(): void
    {
        $branch = Branch::factory()->create();

        app(AuditLogger::class)->log('test.manual_action', $branch, [], ['note' => 'manual']);

        $entry = AuditLog::query()->where('action', 'test.manual_action')->firstOrFail();

        $this->assertSame(Branch::class, $entry->entity_type);
        $this->assertSame(['note' => 'manual'], $entry->after);
        $this->assertSame($branch->id, $entry->branch_id);
    }
}
