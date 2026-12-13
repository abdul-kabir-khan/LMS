<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class AppliedMigrationTest extends TestCase
{
    public function test_applied_oidc_migration_retains_its_original_bytes(): void
    {
        // Already applied at db63eb3. Even a formatter must leave its braces alone.
        $file = dirname(__DIR__, 2).'/database/migrations/2026_12_13_000001_create_branch_oidc_configs_table.php';
        $this->assertFileExists($file);
        $this->assertSame(
            'c338c577a2144576a4d33c0b4ee7459099883dacc4c4ce5288190af67121c3f5',
            hash_file('sha256', $file),
            'Add a forward migration for any schema change.',
        );
    }
}
