<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Enums\LedgerAccount;
use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Enums\WebhookEventStatus;
use App\Modules\Finance\Gateways\FakePaymentGateway;
use App\Modules\Finance\Gateways\PaymentGateway;
use App\Modules\Finance\Jobs\ApplyGatewayPayment;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Models\WebhookEvent;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\NotificationDelivery;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * The gateway slice is exercised end to end through the fake adapter, so callback
 * verification and idempotency are proven without a live provider.
 */
final class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-gateway-secret';

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();

        config([
            'finance.gateway.driver' => 'fake',
            'finance.gateway.fake.secret' => self::SECRET,
            'institute.documents_disk' => 'local',
        ]);

        Storage::fake('local');
    }

    public function test_a_signed_callback_is_stored_once_and_queues_one_command(): void
    {
        Queue::fake();

        $invoice = $this->invoice();
        $payload = $this->payload($invoice);

        $this->postSigned($payload)->assertStatus(202);

        // The provider retries the same delivery.
        $this->postSigned($payload)
            ->assertStatus(200)
            ->assertJson(['status' => 'duplicate']);

        Queue::assertPushed(ApplyGatewayPayment::class, 1);
        $this->assertSame(1, WebhookEvent::query()->count(), 'A repeated delivery must not store a second event.');
        $this->assertSame(0, Payment::query()->count(), 'The endpoint must not write a payment itself.');
    }

    public function test_the_queued_command_posts_one_payment_and_one_ledger_entry_even_when_retried(): void
    {
        Queue::fake();

        $invoice = $this->invoice();

        $this->postSigned($this->payload($invoice))->assertStatus(202);

        $event = WebhookEvent::query()->sole();
        $job = new ApplyGatewayPayment($event->getKey());

        $job->handle(app(FinanceService::class), app(PaymentGateway::class));
        $job->handle(app(FinanceService::class), app(PaymentGateway::class));

        $payment = Payment::query()->sole();

        $this->assertSame(PaymentMethod::Gateway, $payment->method);
        $this->assertSame(5_000_000, $payment->amount_paisa);
        $this->assertSame('txn_1', $payment->gateway_txn_id);
        $this->assertNull($payment->recorded_by, 'A gateway payment has no staff collector.');

        $entry = LedgerEntry::query()->sole();

        $this->assertSame(LedgerAccount::FeeRevenue, $entry->account);
        $this->assertSame(5_000_000, $entry->credit_paisa);
        $this->assertSame(WebhookEventStatus::Processed, $event->fresh()->status);
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
    }

    public function test_a_settled_callback_issues_the_receipt_and_emails_it(): void
    {
        Queue::fake();
        Mail::fake();

        $this->postSigned($this->payload($this->invoice(studentEmail: 'ali@example.test')))
            ->assertStatus(202);

        $this->runQueuedCommand();

        $receipt = Receipt::query()->sole();

        $this->assertSame(Payment::query()->sole()->id, $receipt->payment_id);
        $this->assertNotNull($receipt->pdfFile, 'A gateway receipt must have its PDF stored.');

        $delivery = NotificationDelivery::query()->where('kind', 'receipt_email')->sole();

        $this->assertSame('ali@example.test', $delivery->recipient);
        $this->assertSame(WebhookEventStatus::Processed, WebhookEvent::query()->sole()->status);
    }

    public function test_a_retried_command_resends_a_receipt_email_that_failed(): void
    {
        Queue::fake();

        $this->postSigned($this->payload($this->invoice(studentEmail: 'ali@example.test')))
            ->assertStatus(202);

        Notification::swap(new class implements Dispatcher
        {
            public function send($notifiables, $notification): void
            {
                throw new RuntimeException('The mail transport is down.');
            }

            public function sendNow($notifiables, $notification, ?array $channels = null): void
            {
                throw new RuntimeException('The mail transport is down.');
            }
        });

        try {
            $this->runQueuedCommand();
            $this->fail('A mail failure must abort the job so the queue retries it.');
        } catch (RuntimeException) {
        }

        $this->assertSame(WebhookEventStatus::Received, WebhookEvent::query()->sole()->status);
        $this->assertNull(Receipt::query()->sole()->emailed_at, 'A failed send must leave the receipt unemailed.');

        Notification::fake();

        $this->runQueuedCommand();

        $delivery = NotificationDelivery::query()->where('kind', 'receipt_email')->sole();

        $this->assertSame('ali@example.test', $delivery->recipient);
        $this->assertSame(1, Receipt::query()->count(), 'The retry must reuse the receipt it already issued.');
        $this->assertSame(WebhookEventStatus::Processed, WebhookEvent::query()->sole()->status);
    }

    public function test_an_unsigned_callback_is_refused_and_stored_as_invalid(): void
    {
        $invoice = $this->invoice();

        $this->postSigned($this->payload($invoice), signature: 'not-the-real-signature')
            ->assertStatus(401);

        $event = WebhookEvent::query()->sole();

        $this->assertSame(WebhookEventStatus::Invalid, $event->status);
        $this->assertNull($event->gateway_txn_id, 'An unverified callback must not claim a transaction.');
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_failed_gateway_callback_does_not_post_a_payment(): void
    {
        $invoice = $this->invoice();

        $this->postSigned($this->payload($invoice, ['status' => 'failed']))
            ->assertStatus(200)
            ->assertJson(['status' => 'ignored']);

        $this->assertSame(WebhookEventStatus::Ignored, WebhookEvent::query()->sole()->status);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_callback_for_an_unknown_invoice_fails_without_posting(): void
    {
        Queue::fake();

        $invoice = $this->invoice();

        $this->postSigned($this->payload($invoice, ['invoice_number' => 'INV-NOPE-00001']))
            ->assertStatus(202);

        $this->runQueuedCommand();

        $event = WebhookEvent::query()->sole();

        $this->assertSame(WebhookEventStatus::Failed, $event->status);
        $this->assertStringContainsString('No invoice matches INV-NOPE-00001.', (string) $event->failure_reason);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_callback_cannot_overpay_the_invoice(): void
    {
        Queue::fake();

        $invoice = $this->invoice();

        $this->postSigned($this->payload($invoice, ['amount_paisa' => 5_000_001]))
            ->assertStatus(202);

        $this->runQueuedCommand();

        $event = WebhookEvent::query()->sole();

        $this->assertSame(WebhookEventStatus::Failed, $event->status);
        $this->assertSame('A payment cannot exceed the outstanding balance.', $event->failure_reason);
        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);
    }

    public function test_an_oversized_callback_is_refused_before_it_is_read(): void
    {
        $this->postSigned(str_repeat('x', 70_000))->assertStatus(413);

        $this->assertSame(0, WebhookEvent::query()->count());
    }

    public function test_stalled_callback_is_recovered_once_without_duplicating_a_payment_or_receipt(): void
    {
        Queue::fake();
        $this->postSigned($this->payload($this->invoice()))->assertStatus(202);
        $this->travel(9)->minutes();
        $this->artisan('finance:recover-payments')->expectsOutputToContain('0 eligible')->assertSuccessful();
        $this->travel(1)->minutes();
        $this->artisan('finance:recover-payments --dry-run')->expectsOutputToContain('1 eligible, 0 queued')->assertSuccessful();
        Queue::assertPushed(ApplyGatewayPayment::class, 1);
        $this->artisan('finance:recover-payments')->expectsOutputToContain('1 eligible, 1 queued')->assertSuccessful();
        $this->artisan('finance:recover-payments')->expectsOutputToContain('0 eligible')->assertSuccessful();
        Queue::assertPushed(ApplyGatewayPayment::class, 2);
        $this->runQueuedCommand();
        $this->runQueuedCommand();
        $this->travel(15)->minutes();
        $this->artisan('finance:recover-payments')->expectsOutputToContain('0 eligible')->assertSuccessful();
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, Receipt::count());
        $this->assertSame(1, LedgerEntry::count());
        $this->assertSame(WebhookEventStatus::Processed, WebhookEvent::sole()->status);
    }

    public function test_recovery_stops_at_three_attempts_and_reports_unprocessed_confirmations(): void
    {
        Queue::fake();
        $this->postSigned($this->payload($this->invoice()))->assertStatus(202);
        foreach (range(1, 3) as $attempt) {
            $this->travel(11)->minutes();
            $this->artisan('finance:recover-payments')->expectsOutputToContain('1 queued')->assertSuccessful();
        }
        $this->travel(11)->minutes();
        $this->artisan('finance:recover-payments')->expectsOutputToContain('0 queued, 1 require review')->assertFailed();
        Queue::assertPushed(ApplyGatewayPayment::class, 4);
        $this->assertSame(0, Payment::count());
    }

    public function test_recovery_skips_wrong_providers_and_refuses_a_failed_callback_left_in_received_state(): void
    {
        Queue::fake();
        $this->postSigned($this->payload($this->invoice(), ['status' => 'failed']))->assertOk();
        $event = WebhookEvent::sole();
        $event->update(['status' => WebhookEventStatus::Received, 'provider' => 'different']);
        $this->travel(11)->minutes();
        $this->artisan('finance:recover-payments')->expectsOutputToContain('0 eligible')->assertSuccessful();
        $this->runQueuedCommand();
        $this->assertSame(WebhookEventStatus::Received, $event->fresh()->status);
        $event->update(['provider' => 'fake']);
        $this->runQueuedCommand();
        $this->assertSame(WebhookEventStatus::Failed, $event->fresh()->status);
        Queue::assertNotPushed(ApplyGatewayPayment::class);
        $this->assertSame(0, Payment::count());
    }

    public function test_recovery_cannot_reuse_a_transaction_with_a_different_amount(): void
    {
        Queue::fake();
        $invoice = $this->invoice();
        $this->postSigned($this->payload($invoice))->assertStatus(202);
        app(FinanceService::class)->recordPayment($invoice, 12345, PaymentMethod::Gateway, reference: 'txn_1', gatewayTxnId: 'txn_1');
        $this->runQueuedCommand();
        $this->assertSame(WebhookEventStatus::Failed, WebhookEvent::sole()->status);
        $this->assertSame(12345, Payment::sole()->amount_paisa);
        $this->assertSame(0, Receipt::count());
    }

    private function runQueuedCommand(): void
    {
        $event = WebhookEvent::query()->sole();

        (new ApplyGatewayPayment($event->getKey()))
            ->handle(app(FinanceService::class), app(PaymentGateway::class));
    }

    /** @param array<string, mixed> $overrides */
    private function payload(Invoice $invoice, array $overrides = []): string
    {
        return json_encode(array_merge([
            'event_id' => 'evt_1',
            'transaction_id' => 'txn_1',
            'invoice_number' => $invoice->number,
            'amount_paisa' => $invoice->amount_paisa,
            'status' => 'succeeded',
            'paid_at' => now()->toIso8601String(),
        ], $overrides), JSON_THROW_ON_ERROR);
    }

    private function postSigned(string $payload, ?string $signature = null): TestResponse
    {
        $gateway = app(PaymentGateway::class);
        $this->assertInstanceOf(FakePaymentGateway::class, $gateway);

        return $this->call(
            method: 'POST',
            uri: '/api/webhooks/payment',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_GATEWAY_SIGNATURE' => $signature ?? $gateway->sign($payload),
            ],
            content: $payload,
        );
    }

    private function invoice(int $totalPaisa = 5_000_000, ?string $studentEmail = null): Invoice
    {
        $branch = Branch::factory()->create(['code' => 'WHK']);
        $course = Course::factory()->create(['branch_id' => $branch->id, 'fee_total_paisa' => $totalPaisa]);

        FeeStructure::factory()->create([
            'course_id' => $course->id,
            'version' => 1,
            'total_paisa' => $totalPaisa,
            'effective_from' => now()->toDateString(),
        ]);

        $batch = Batch::factory()->create([
            'branch_id' => $branch->id,
            'course_id' => $course->id,
            'code' => 'WHK-1',
            'capacity' => 20,
            'status' => 'planned',
        ]);

        $student = Student::factory()->create([
            'branch_id' => $branch->id,
            'status' => 'active',
            'email' => $studentEmail,
        ]);

        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        app(FinanceService::class)->assignFeeFor($enrollment);

        return app(FinanceService::class)->generateInvoice($enrollment);
    }
}
