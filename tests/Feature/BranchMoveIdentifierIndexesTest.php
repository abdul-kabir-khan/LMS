<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Services\BranchMoveService;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Checks the database the application is actually talking to, not the migration
 * files: every unique index that makes an identifier branch-unique must carry a
 * name BranchMoveService recognises, or a collision during a move silently turns
 * back into a 500.
 *
 * This is the environment-level counterpart to the unit test that compares the
 * service against the create migrations. It would have caught the case where an
 * already-migrated database kept Laravel's generated index names after the service
 * switched to stable ones.
 */
final class BranchMoveIdentifierIndexesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The check is about the migrated schema, not about who ran the migrations
        // first: a database that has never been migrated gets migrated here.
        if (DB::connection()->getDriverName() === 'pgsql' && ! Schema::hasTable('courses')) {
            $this->artisan('migrate', ['--force' => true]);
        }
    }

    /**
     * @return array<string, array{0: class-string, 1: string, 2: array<string>}>
     */
    public static function identifierIndexProvider(): array
    {
        return [
            'courses' => [Course::class, 'courses', ['code', 'slug']],
            'batches' => [Batch::class, 'batches', ['code']],
            'students' => [Student::class, 'students', ['student_no']],
        ];
    }

    /**
     * @param  class-string  $model
     * @param  array<string>  $identifierColumns
     */
    #[DataProvider('identifierIndexProvider')]
    public function test_every_identifier_index_in_the_database_is_recognised(
        string $model,
        string $table,
        array $identifierColumns,
    ): void {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('pg_indexes is Postgres-specific.');
        }

        $indexes = $this->uniqueIndexesOn($table);

        $this->assertNotSame([], $indexes, "No unique index found on `{$table}`.");

        $identifier = array_filter(
            $indexes,
            static fn (array $columns): bool => in_array('branch_id', $columns, true)
                && array_intersect($identifierColumns, $columns) !== [],
        );

        $this->assertNotSame(
            [],
            $identifier,
            "No branch-scoped identifier index found on `{$table}`; the move's collision mapping has nothing to match.",
        );

        $recognised = $this->serviceIndexNames($model);

        $this->assertSame(
            [],
            array_values(array_diff(array_keys($identifier), $recognised)),
            "`{$table}` has identifier indexes BranchMoveService does not recognise.",
        );
    }

    /**
     * @return array<string, array<string>> index name => columns
     */
    private function uniqueIndexesOn(string $table): array
    {
        /** @var array<int, object{indexname: string, indexdef: string}> $rows */
        $rows = DB::select(
            'select indexname, indexdef from pg_indexes where schemaname = current_schema() and tablename = ?',
            [$table],
        );

        $indexes = [];

        foreach ($rows as $row) {
            if (! str_contains($row->indexdef, 'CREATE UNIQUE INDEX')) {
                continue;
            }

            preg_match('/\(([^)]*)\)\s*$/', $row->indexdef, $matches);

            $columns = array_map(
                static fn (string $column): string => trim($column, " \t\n\r\0\x0B\""),
                explode(',', $matches[1] ?? ''),
            );

            $indexes[$row->indexname] = $columns;
        }

        return $indexes;
    }

    /**
     * @param  class-string  $model
     * @return array<string>
     */
    private function serviceIndexNames(string $model): array
    {
        $method = new ReflectionMethod(BranchMoveService::class, 'identifierIndexNames');

        /** @var array<string> $names */
        $names = $method->invoke(null, $model);

        return $names;
    }
}
