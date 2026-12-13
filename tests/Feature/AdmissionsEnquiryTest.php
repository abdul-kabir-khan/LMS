<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Notifications\NewEnquiryNotification;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class AdmissionsEnquiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_ask_the_launch_branch_for_help(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
        $branch = Branch::factory()->create(['code' => config('institute.default_branch_code')]);
        $recipient = User::factory()->create(['branch_id' => $branch->id])->assignRole('admission_officer');
        $other = User::factory()->create(['branch_id' => Branch::factory()->create()->id])->assignRole('branch_admin');

        $this->get('/about')->assertOk();
        $this->get('/faq')->assertOk();
        $this->get('/contact')->assertOk();
        $this->post('/contact', [
            'name' => 'Sara Ali',
            'email' => 'sara@example.test',
            'subject' => 'Enrollment',
            'message' => 'When can I visit?',
            'branch_id' => $other->branch_id,
        ])->assertRedirect(route('contact.create'))->assertSessionHas('status');
        $this->assertDatabaseHas('enquiries', ['branch_id' => $branch->id, 'status' => 'new']);
        Notification::assertNotSentTo($other, NewEnquiryNotification::class);
        Notification::assertSentTo($recipient, NewEnquiryNotification::class,
            function (NewEnquiryNotification $mail) use ($recipient): bool {
                return $mail->via($recipient) === ['mail'] && $mail->toMail($recipient)->replyTo[0][0] === 'sara@example.test';
            });
    }

    public function test_invalid_and_excess_submissions_do_not_create_enquiries(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/contact', [])->assertSessionHasErrors(['email', 'message']);
        }
        $this->post('/contact', [])->assertTooManyRequests();
        $this->assertDatabaseCount('enquiries', 0);
    }
}
