<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Services\BranchMoveService;
use App\Modules\Students\Models\Student;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Keeps BranchMoveService::identifierIndexNames() in step with the migrations.
 *
 * The service maps a unique violation to the friendly identifier_taken error only
 * when the violating index is one it recognises. Those names live in the create
 * migrations; if a migration renames an index and the service is not updated, the
 * mapping silently stops working (the collision would surface as a 500 again).
 *
 * Rather than duplicating the names here — which would drift in exactly the same
 * way — the expected list is read from the migration files, so renaming an index
 * there fails this test until the service is updated too.
 */
final class BranchMoveServiceIdentifierIndexTest extends TestCase
{
    public function test_course_index_names_match_the_create_migrations(): void
    {
        $expected = $this->migrationIdentifierIndexNames('courses', ['code', 'slug']);

        $this->assertNotSame([], $expected, 'The courses migration declares no identifier unique index.');
        $this->assertSame($expected, $this->serviceIndexNames(Course::class));
    }

    public function test_batch_index_names_match_the_create_migrations(): void
    {
        $expected = $this->migrationIdentifierIndexNames('batches', ['code']);

        $this->assertNotSame([], $expected, 'The batches migration declares no identifier unique index.');
        $this->assertSame($expected, $this->serviceIndexNames(Batch::class));
    }

    public function test_student_index_names_match_the_create_migrations(): void
    {
        $expected = $this->migrationIdentifierIndexNames('students', ['student_no']);

        $this->assertNotSame([], $expected, 'The students migration declares no identifier unique index.');
        $this->assertSame($expected, $this->serviceIndexNames(Student::class));
    }

    public function test_an_unrelated_record_type_recognises_no_indexes(): void
    {
        $this->assertSame([], $this->serviceIndexNames(Branch::class));
    }

    /**
     * Every unique index on the table whose columns include branch_id and one of
     * the identifier columns — read from the migration that creates it.
     *
     * @param  array<string>  $identifierColumns
     * @return array<string>
     */
    private function migrationIdentifierIndexNames(string $table, array $identifierColumns): array
    {
        $directory = dirname(__DIR__, 3).'/database/migrations';

        foreach (glob($directory.'/*.php') ?: [] as $file) {
            $contents = file_get_contents($file);

            if ($contents === false || ! str_contains($contents, "Schema::create('{$table}'")) {
                continue;
            }

            preg_match_all("/->unique\(\[([^\]]*)\],\s*'([^']+)'\)/", $contents, $matches, PREG_SET_ORDER);

            $names = [];

            foreach ($matches as [, $columns, $name]) {
                $columns = array_map(
                    static fn (string $column): string => trim($column, " \t\n\r\0\x0B'\""),
                    explode(',', $columns),
                );

                if (in_array('branch_id', $columns, true) && array_intersect($identifierColumns, $columns) !== []) {
                    $names[] = $name;
                }
            }

            sort($names);

            return $names;
        }

        $this->fail("No migration creates the `{$table}` table.");
    }

    /**
     * @return array<string>
     */
    private function serviceIndexNames(string $className): array
    {
        $method = new ReflectionMethod(BranchMoveService::class, 'identifierIndexNames');

        /** @var array<string> $names */
        $names = $method->invoke(null, $className);

        return $names;
    }
}
