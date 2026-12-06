<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Routes for phases whose schema does not exist yet must not be registered.
 *
 * /exams, /certificates, /oauth, /attendance, /student and /instructor were
 * routed to real controllers while their tables were never migrated, so each URL
 * failed with a SQL error instead of answering. `routes/web.php` leaves them out
 * until their phase lands the schema; this test fails the moment one is
 * registered ahead of it. Course mapping is not listed: its table exists and
 * tests/Feature/CourseMappingTest proves the screen now works.
 */
final class UnbuiltFeatureRoutesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function unbuiltRoutes(): array
    {
        return [
            'exam list' => ['get', '/exams'],
            'marks entry' => ['post', '/exams/1/enter-marks'],
            'result publication' => ['post', '/exams/1/publish-results'],
            'result card' => ['get', '/exams/1/result-card/1'],
            'certificate issue' => ['post', '/certificates/issue'],
            'certificate verification' => ['get', '/certificates/verify/IMS-2026-00001'],
            'certificate revocation' => ['post', '/certificates/1/revoke'],
            'sso authorize' => ['get', '/oauth/authorize'],
            'sso token' => ['post', '/oauth/token'],
            'attendance qr token' => ['get', '/attendance/session/1/qr'],
            'attendance check-in' => ['post', '/attendance/check-in'],
            'attendance staff mark' => ['post', '/attendance/staff/mark'],
            'attendance statistics' => ['get', '/attendance/session/1/stats'],
            'student dashboard' => ['get', '/student'],
            'instructor dashboard' => ['get', '/instructor'],
            'instructor marks entry' => ['post', '/instructor/enter-marks'],
        ];
    }

    #[DataProvider('unbuiltRoutes')]
    public function test_unbuilt_feature_routes_are_not_registered(string $method, string $uri): void
    {
        $response = $method === 'post' ? $this->post($uri) : $this->get($uri);

        $response->assertNotFound();
    }

    /**
     * A 404 above has to mean "not registered", not "every unknown path 404s":
     * the pages that are built still answer.
     */
    public function test_the_pages_that_are_built_still_answer(): void
    {
        Branch::factory()->create([
            'code' => (string) config('institute.default_branch_code'),
            'is_active' => true,
        ]);

        $this->get('/catalog')->assertOk();
        $this->get('/health')->assertOk();
    }
}
