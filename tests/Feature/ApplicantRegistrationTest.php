<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Admissions\Models\Applicant;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Applicant registration and email verification (ROADMAP Phase 3).
 *
 * An applicant gets a real user account with the `applicant` role but no panel
 * permissions, and cannot reach the application form until the address is
 * verified (SECURITY.md §1).
 */
final class ApplicantRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Laravel no longer skips request forgery checks for unit tests, and
        // these tests post the registration, sign-in and resend forms.
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();

        Branch::factory()->create([
            'code' => (string) config('institute.default_branch_code'),
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_the_registration_page_renders(): void
    {
        $this->get(route('applicant.register'))
            ->assertOk()
            ->assertSee('Create your applicant account')
            ->assertSee(route('login'));
    }

    public function test_a_visitor_can_register_and_is_signed_in(): void
    {
        Notification::fake();

        $this->post(route('applicant.register.store'), $this->payload())
            ->assertRedirect(route('applicant.status'));

        $this->assertAuthenticated();

        $user = User::query()->where('email', 'ayesha@example.test')->firstOrFail();

        $this->assertTrue($user->hasRole('applicant'));
        $this->assertNull($user->email_verified_at, 'The address starts unverified.');
        $this->assertFalse($user->canAccessPanel(Filament::getPanel('admin')));

        $this->assertDatabaseHas('applicants', [
            'user_id' => $user->id,
            'first_name' => 'Ayesha',
            'last_name' => 'Khan',
            'phone' => '03001234567',
        ]);

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_the_same_email_cannot_register_twice(): void
    {
        User::factory()->create(['email' => 'ayesha@example.test']);

        $this->post(route('applicant.register.store'), $this->payload())
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame(1, User::query()->where('email', 'ayesha@example.test')->count());
        $this->assertSame(0, Applicant::query()->count());
    }

    public function test_a_short_password_is_rejected(): void
    {
        $this->post(route('applicant.register.store'), $this->payload([
            'password' => 'short',
            'password_confirmation' => 'short',
        ]))->assertSessionHasErrors('password');

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_a_password_containing_the_applicants_name_is_rejected(): void
    {
        $this->post(route('applicant.register.store'), $this->payload([
            'password' => 'Ayesha-2026-secret',
            'password_confirmation' => 'Ayesha-2026-secret',
        ]))->assertSessionHasErrors('password');

        $this->assertSame(0, User::query()->count());
    }

    public function test_the_terms_must_be_accepted(): void
    {
        $this->post(route('applicant.register.store'), $this->payload(['terms' => null]))
            ->assertSessionHasErrors('terms');

        $this->assertSame(0, User::query()->count());
    }

    public function test_an_unverified_applicant_is_sent_to_the_verification_notice(): void
    {
        $user = $this->applicantUser();

        $this->actingAs($user)
            ->get(route('applicant.status'))
            ->assertRedirect(route('verification.notice'));

        $this->actingAs($user)
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Confirm your email address');
    }

    public function test_the_signed_link_verifies_the_address(): void
    {
        $user = $this->applicantUser();

        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addHour(),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())],
        );

        $this->actingAs($user)->get($url)->assertRedirect(route('applicant.status'));

        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->actingAs($user)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertSee('Ayesha');
    }

    public function test_an_unsigned_verification_link_is_refused(): void
    {
        $user = $this->applicantUser();

        $this->actingAs($user)
            ->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]))
            ->assertForbidden();

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_the_verification_email_can_be_resent(): void
    {
        Notification::fake();

        $user = $this->applicantUser();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect();

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_an_applicant_can_sign_in_and_out(): void
    {
        $user = $this->applicantUser();

        $this->post(route('applicant.login.store'), [
            'email' => $user->email,
            'password' => 'correct-horse-battery',
        ])->assertRedirect(route('applicant.status'));

        $this->assertAuthenticatedAs($user);

        $this->post(route('applicant.logout'))->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_a_staff_account_cannot_use_applicant_login_even_with_both_roles(): void
    {
        $user = $this->applicantUser();
        $user->assignRole('branch_admin');

        $this->post(route('applicant.login.store'), [
            'email' => $user->email,
            'password' => 'correct-horse-battery',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_wrong_password_is_refused(): void
    {
        $user = $this->applicantUser();

        $this->post(route('applicant.login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password-123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    /**
     * @param  array<string, string|null>  $overrides
     * @return array<string, string|null>
     */
    private function payload(array $overrides = []): array
    {
        /** @var array<string, string|null> $payload */
        $payload = array_merge([
            'first_name' => 'Ayesha',
            'last_name' => 'Khan',
            'email' => 'ayesha@example.test',
            'phone' => '03001234567',
            'dob' => '2001-04-12',
            'gender' => 'female',
            'cnic' => '35202-1234567-8',
            'city' => 'Lahore',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
            'terms' => '1',
        ], $overrides);

        return $payload;
    }

    private function applicantUser(): User
    {
        $user = User::factory()->unverified()->create([
            'name' => 'Ayesha Khan',
            'email' => 'ayesha@example.test',
            'password' => 'correct-horse-battery',
        ]);

        $user->assignRole('applicant');

        Applicant::create([
            'user_id' => $user->id,
            'first_name' => 'Ayesha',
            'last_name' => 'Khan',
            'phone' => '03001234567',
        ]);

        return $user;
    }
}
