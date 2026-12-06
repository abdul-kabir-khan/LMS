<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Finance\Enums\GatewayCallbackStatus;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Enums\WebhookEventStatus;
use App\Modules\Finance\Gateways\PaymentGateway;
use App\Modules\Finance\Jobs\ApplyGatewayPayment;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\WebhookEvent;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The live provider (ADR-019) is exercised through the real HTTP callback route
 * with signed bodies, so signature verification, replay refusal and amount
 * parsing are proven before a merchant account exists. The fixture payloads
 * mirror Safepay's published webhook shape; they are not a substitute for one
 * sandbox delivery, which needs credentials.
 */
final class SafepayGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = '9f2c1a7b4d8e6f3091c5b2a7d4e8f1603b7c9d2e5f8a1b4c7d0e3f6a9b2c5d8e';

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();

        config([
            'finance.gateway.driver' => 'safepay',
            'finance.gateway.safepay.webhook_secret' => self::SECRET,
            'finance.gateway.safepay.tolerance_seconds' => 300,
            'institute.documents_disk' => 'local',
        ]);

        Storage::fake('local');
    }

    public function test_a_signed_callback_is_stored_under_the_live_provider_once(): void
    {
        Queue::fake();

        $invoice = $this->invoice();
        $payload = $this->payload($invoice);

        $this->postSigned($payload)->assertStatus(202);
        $this->postSigned($payload)
            ->assertStatus(200)
            ->assertJson(['status' => 'duplicate']);

        $event = WebhookEvent::query()->sole();

        $this->assertSame('safepay', $event->provider);
        $this->assertSame('evt_1', $event->event_id);
        $this->assertSame('track_1', $event->gateway_txn_id);
        Queue::assertPushed(ApplyGatewayPayment::class, 1);
    }

    public function test_the_queued_command_credits_the_invoice_for_the_parsed_amount(): void
    {
        Queue::fake();
        Notification::fake();

        $invoice = $this->invoice();

        // "50000.00" PKR is 5,000,000 paisa: the conversion is not a float multiply.
        $this->postSigned($this->payload($invoice, ['amount' => '50000.00']))->assertStatus(202);

        $this->runQueuedCommand();

        $payment = Payment::query()->sole();

        $this->assertSame(PaymentMethod::Gateway, $payment->method);
        $this->assertSame(5_000_000, $payment->amount_paisa);
        $this->assertSame('track_1', $payment->gateway_txn_id);
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
        $this->assertSame(WebhookEventStatus::Processed, WebhookEvent::query()->sole()->status);
    }

    public function test_a_callback_signed_with_another_secret_is_refused(): void
    {
        $this->postSigned($this->payload($this->invoice()), secret: str_repeat('a', 64))
            ->assertStatus(401);

        $this->assertSame(WebhookEventStatus::Invalid, WebhookEvent::query()->sole()->status);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_stale_delivery_is_refused_even_with_a_valid_signature(): void
    {
        $invoice = $this->invoice();
        $payload = $this->payload($invoice);

        $timestamp = CarbonImmutable::now()->subMinutes(10)->toRfc3339String();

        $this->postSigned($payload, timestamp: $timestamp)->assertStatus(401);

        $this->assertSame(WebhookEventStatus::Invalid, WebhookEvent::query()->sole()->status);
    }

    public function test_a_legacy_body_only_signature_is_accepted(): void
    {
        Notification::fake();

        $invoice = $this->invoice();
        $payload = $this->payload($invoice);

        $headers = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SFPY_SIGNATURE' => 'sha256='.hash_hmac('sha256', $payload, self::SECRET),
        ];

        $this->call('POST', '/api/webhooks/payment', server: $headers, content: $payload)
            ->assertStatus(202);
    }

    public function test_a_failed_payment_is_stored_and_ignored(): void
    {
        $this->postSigned($this->payload(
            $this->invoice(),
            ['state' => 'TRACKER_ENDED'],
            ['type' => 'payment.failed'],
        ))
            ->assertStatus(200)
            ->assertJson(['status' => 'ignored']);

        $this->assertSame(WebhookEventStatus::Ignored, WebhookEvent::query()->sole()->status);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_callback_with_an_unreadable_amount_is_refused_before_it_is_stored(): void
    {
        $this->postSigned($this->payload($this->invoice(), ['amount' => 'fifty thousand']))
            ->assertStatus(400)
            ->assertJson(['status' => 'unreadable_callback']);

        $event = WebhookEvent::query()->sole();

        $this->assertSame(WebhookEventStatus::Invalid, $event->status);
        $this->assertNull($event->gateway_txn_id);
    }

    public function test_the_adapter_reports_the_status_and_paisa_it_parsed(): void
    {
        $callback = app(PaymentGateway::class)->parseCallback($this->payload($this->invoice(), [
            'amount' => '12345.678',
        ]));

        $this->assertSame(GatewayCallbackStatus::Succeeded, $callback->status);
        $this->assertSame(1_234_568, $callback->amountPaisa, 'A third decimal rounds half-up.');
        $this->assertSame('track_1', $callback->transactionId);
    }

    private function runQueuedCommand(): void
    {
        $event = WebhookEvent::query()->sole();

        (new ApplyGatewayPayment($event->getKey()))
            ->handle(app(FinanceService::class), app(PaymentGateway::class));
    }

    /**
     * A `payment.succeeded` delivery.
     *
     * @param  array<string, mixed>  $payment  fields merged into the `data` object
     * @param  array<string, mixed>  $envelope  fields merged into the top-level envelope
     */
    private function payload(Invoice $invoice, array $payment = [], array $envelope = []): string
    {
        return json_encode(array_replace([
            'token' => 'evt_1',
            'version' => '2.0.0',
            'type' => 'payment.succeeded',
            'endpoint' => 'example.test',
            'data' => array_replace([
                'tracker' => 'track_1',
                'intent' => 'CYBERSOURCE',
                'state' => 'TRACKER_ENDED',
                'net' => 4_927_500,
                'fee' => 72_500,
                'amount' => '50000.00',
                'currency' => 'PKR',
                'metadata' => ['order_id' => $invoice->number],
                'charged_at' => ['seconds' => now()->getTimestamp(), 'nanos' => 0],
            ], $payment),
            'created_at' => ['seconds' => now()->getTimestamp(), 'nanos' => 0],
        ], $envelope), JSON_THROW_ON_ERROR);
    }

    private function postSigned(
        string $payload,
        ?string $timestamp = null,
        string $secret = self::SECRET,
    ): TestResponse {
        $timestamp ??= CarbonImmutable::now()->toRfc3339String();

        return $this->call(
            method: 'POST',
            uri: '/api/webhooks/payment',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_SFPY_SIGNATURE' => 'sha256='.hash_hmac(
                    'sha256',
                    $timestamp.'.'.$payload,
                    (string) base64_decode($secret, true),
                ),
                'HTTP_X_SFPY_TIMESTAMP' => $timestamp,
            ],
            content: $payload,
        );
    }

    private function invoice(int $totalPaisa = 5_000_000): Invoice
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
            'email' => 'safepay@example.test',
        ]);

        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        app(FinanceService::class)->assignFeeFor($enrollment);

        return app(FinanceService::class)->generateInvoice($enrollment);
    }
}
