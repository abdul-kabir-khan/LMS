<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Support\BranchContext;
use FilesystemIterator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * Producers and the drain must agree on the entity types they share.
 *
 * `LearningService` writes only `enrollment_push` and `enrollment_revocation`,
 * while the drain handled only `course_mapping`, `user_mapping` and
 * `sync_progress` — so every row the product actually created was undeliverable
 * and died after six attempts. Nothing failed loudly: each side was internally
 * consistent. This test reads the types producers write straight out of `app/`
 * and holds them against the list the drain can deliver, so the next producer
 * added without a handler fails here instead of in production.
 *
 * It also pins the branch contract: a row about a student must name its branch
 * rather than inherit the acting request's branch context.
 */
final class OutboxProducerContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_entity_type_a_producer_writes_has_a_handler(): void
    {
        $produced = $this->producedEntityTypes();

        // Guard the guard: a scan that silently matches nothing would pass
        // forever while proving nothing.
        $this->assertContains('enrollment_push', $produced, 'The producer scan missed a known producer; fix the scan.');
        $this->assertContains('enrollment_revocation', $produced, 'The producer scan missed a known producer; fix the scan.');

        foreach ($produced as $type) {
            $this->assertContains(
                $type,
                ProcessOutboxJob::HANDLED_ENTITY_TYPES,
                "The drain cannot deliver [{$type}], so every row of that type would spend its attempts and go dead.",
            );
        }
    }

    public function test_branch_scoped_rows_require_an_explicit_branch(): void
    {
        $branch = Branch::factory()->create();

        $job = Outbox::enqueue([
            'entity_type' => 'enrollment_push',
            'entity_id' => 1,
            'branch_id' => $branch->id,
            'action' => 'push',
            'idempotency_key' => 'contract:push',
        ]);

        $this->assertSame($branch->id, $job->branch_id);

        // A branch context cannot stand in for the row's own branch.
        app(BranchContext::class)->set($branch->id);

        foreach (Outbox::BRANCH_SCOPED_ENTITY_TYPES as $type) {
            try {
                Outbox::enqueue([
                    'entity_type' => $type,
                    'entity_id' => 1,
                    'action' => 'push',
                    'idempotency_key' => 'contract:'.$type,
                ]);

                $this->fail("A [{$type}] row without branch_id must be refused.");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString($type, $e->getMessage());
            }
        }
    }

    /**
     * Entity types written by `Outbox::enqueue([... 'entity_type' => '…'])`.
     *
     * Only files that create an outbox row are scanned: the model's own cast
     * list (`'entity_type' => 'string'`) carries the same key and is not a
     * producer. Producers all write through `Outbox::enqueue` (or `create`, for
     * the tests), so a new producer style would show up as the known types
     * disappearing — which the guard assertions above catch.
     *
     * @return list<string>
     */
    private function producedEntityTypes(): array
    {
        $types = [];

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (! str_contains($source, 'Outbox::create(') && ! str_contains($source, 'Outbox::enqueue(')) {
                continue;
            }

            preg_match_all(
                "/'entity_type'\\s*=>\\s*'([a-z0-9_]+)'/",
                $source,
                $matches,
            );

            foreach ($matches[1] as $type) {
                if (! in_array($type, $types, true)) {
                    $types[] = $type;
                }
            }
        }

        return $types;
    }
}
