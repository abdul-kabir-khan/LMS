<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Renames the branch-identifier unique indexes to the stable names the application
 * matches against, on databases that were migrated before those names existed.
 *
 * Laravel generated `courses_branch_id_code_unique` and friends when the create
 * migrations omitted an explicit name. Fresh databases get the stable names from
 * the create migrations; this migration brings already-migrated ones in line, and
 * is a no-op when the new name is already in place.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: string, 2: string}> table, old name, new name */
    private const RENAMES = [
        ['courses', 'courses_branch_id_code_unique', 'courses_branch_code_idx_unique'],
        ['courses', 'courses_branch_id_slug_unique', 'courses_branch_slug_idx_unique'],
        ['batches', 'batches_branch_id_code_unique', 'batches_branch_code_idx_unique'],
        ['students', 'students_branch_id_student_no_unique', 'students_branch_student_no_idx_unique'],
    ];

    public function up(): void
    {
        // Index renaming syntax is Postgres-specific; other drivers (test sqlite)
        // build their schema from scratch with the stable names already.
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::RENAMES as [$table, $old, $new]) {
            $this->rename($table, $old, $new);
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::RENAMES as [$table, $old, $new]) {
            $this->rename($table, $new, $old);
        }
    }

    private function rename(string $table, string $from, string $to): void
    {
        if (! Schema::hasTable($table) || Schema::hasIndex($table, $to)) {
            return;
        }

        if (! Schema::hasIndex($table, $from)) {
            return;
        }

        DB::statement(sprintf('ALTER INDEX %s RENAME TO %s', $from, $to));
    }
};
