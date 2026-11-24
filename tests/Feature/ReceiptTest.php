<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Modules\Finance\Filament\Resources\Receipts\Pages\ListReceipts;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Notifications\ReceiptIssuedNotification;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Finance\Services\ReceiptDownloadLinks;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\File;
use App\Modules\Platform\Models\NotificationDelivery;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

final class ReceiptTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();

        config(['institute.documents_disk' => 'local']);
        Storage::fake('local');
    }

    public function test_receipts_are_numbered_sequentially_per_branch_and_year(): void
    {
        $branch = $this->branch();
        $year = now()->year;

        $first = app(FinanceService::class)->issueReceiptFor($this->payment($branch));
        $second = app(FinanceService::class)->issueReceiptFor($this->payment($branch));

        $this->assertSame("RCPT-RCP-{$year}-00001", $first->number);
        $this->assertSame("RCPT-RCP-{$year}-00002", $second->number);
        $this->assertSame($branch->id, $first->branch_id);
    }

    public function test_issuing_the_same_receipt_twice_returns_the_first_one(): void
    {
        Notification::fake();

        $branch = $this->branch();
        $student = Student::factory()->create([
            'branch_id' => $branch->id,
            'status' => 'active',
            'email' => 'ali@example.test',
        ]);

        $payment = $this->payment($branch, student: $student);

        $receipt = app(FinanceService::class)->issueReceiptFor($payment);
        $again = app(FinanceService::class)->issueReceiptFor($payment);

        $this->assertSame($receipt->id, $again->id);
        $this->assertSame(1, Receipt::query()->count(), 'A payment is receipted once.');
        $this->assertSame(1, File::query()->count(), 'A second call must not store a second PDF.');
        Notification::assertSentTimes(ReceiptIssuedNotification::class, 1);
    }

    public function test_a_receipt_stores_a_private_pdf(): void
    {
        $receipt = app(FinanceService::class)->issueReceiptFor($this->payment($this->branch()));

        $file = $receipt->pdfFile;

        $this->assertInstanceOf(File::class, $file);
        $this->assertSame('application/pdf', $file->mime);
        $this->assertSame('private', $file->visibility);
        $this->assertGreaterThan(0, $file->size);
        $this->assertSame('receipts/'.$receipt->branch_id.'/'.$receipt->number.'.pdf', $file->key);
        $this->assertSame(Receipt::class, $file->attachable_type);

        $contents = Storage::disk($file->disk)->get($file->key);

        $this->assertIsString($contents);
        $this->assertStringStartsWith('%PDF', $contents);
    }

    public function test_the_sequence_restarts_in_a_new_year(): void
    {
        $branch = $this->branch();

        $this->travelTo(Carbon::create(2026, 6, 1, 9));
        $before = app(FinanceService::class)->issueReceiptFor($this->payment($branch));

        $this->travelTo(Carbon::create(2027, 1, 5, 9));
        $after = app(FinanceService::class)->issueReceiptFor($this->payment($branch));

        $this->assertSame('RCPT-RCP-2026-00001', $before->number);
        $this->assertSame('RCPT-RCP-2027-00001', $after->number, 'The year is part of the receipt sequence.');
    }

    public function test_a_signed_link_downloads_the_receipt_pdf(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $branch = $this->branch();
        $receipt = app(FinanceService::class)->issueReceiptFor($this->payment($branch));

        $accountant = User::factory()->create(['branch_id' => $branch->id]);
        $accountant->assignRole('accountant');

        $this->actingAs($accountant);
        app(BranchContext::class)->set($branch->id);

        // The list is where staff find the document and hand out the link.
        Livewire::test(ListReceipts::class)->assertCanSeeTableRecords([$receipt]);

        $response = $this->get(app(ReceiptDownloadLinks::class)->for($receipt));

        $response->assertOk();
        $response->assertDownload($receipt->number.'.pdf');
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }

    public function test_the_download_requires_a_valid_signature(): void
    {
        $receipt = app(FinanceService::class)->issueReceiptFor($this->payment($this->branch()));

        $this->get(route('receipts.download', ['receipt' => $receipt->getKey()]))
            ->assertForbidden();
    }

    public function test_a_signed_link_does_not_cross_branches(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $receipt = app(FinanceService::class)->issueReceiptFor($this->payment($this->branch()));

        $otherBranch = Branch::factory()->create(['code' => 'OTH']);
        $outsider = User::factory()->create(['branch_id' => $otherBranch->id]);
        $outsider->assignRole('accountant');

        $this->actingAs($outsider);
        app(BranchContext::class)->set($otherBranch->id);

        $this->get(app(ReceiptDownloadLinks::class)->for($receipt))->assertNotFound();
    }

    public function test_staff_issue_a_receipt_from_the_invoice_table(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $branch = $this->branch();
        $payment = $this->payment($branch);

        $accountant = User::factory()->create(['branch_id' => $branch->id]);
        $accountant->assignRole('accountant');

        $this->actingAs($accountant);
        app(BranchContext::class)->set($branch->id);

        // The invoice is settled by now, so the action must not depend on an
        // editable invoice: it is offered wherever money has been taken.
        $action = Livewire::test(ListInvoices::class)
            ->instance()
            ->getTable()
            ->getAction('issueReceipt');

        $this->assertNotNull($action, 'The invoice table must offer receipt issuing.');

        $action->record($payment->invoice)->call();

        $receipt = Receipt::query()->sole();

        $this->assertSame($payment->id, $receipt->payment_id);
        $this->assertSame('receipts/'.$branch->id.'/'.$receipt->number.'.pdf', $receipt->pdfFile?->key);
    }

    public function test_issuing_a_receipt_requires_the_payment_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $branch = $this->branch();
        $invoice = $this->payment($branch)->invoice;

        $accountant = User::factory()->create(['branch_id' => $branch->id]);
        $accountant->assignRole('accountant');

        // Institute owners see invoices but never record money.
        $owner = User::factory()->create(['branch_id' => $branch->id]);
        $owner->assignRole('institute_owner');

        $this->assertTrue(Gate::forUser($accountant)->allows('issueReceipt', $invoice));
        $this->assertFalse(Gate::forUser($owner)->allows('issueReceipt', $invoice));
    }

    public function test_a_receipt_emails_the_student_with_the_pdf_attached(): void
    {
        Notification::fake();

        $branch = $this->branch();
        $student = Student::factory()->create(['branch_id' => $branch->id, 'status' => 'active', 'email' => 'ali@example.test']);

        $course = Course::factory()->create(['branch_id' => $branch->id, 'fee_total_paisa' => 5_000_000]);

        FeeStructure::factory()->create([
            'course_id' => $course->id,
            'version' => 1,
            'total_paisa' => 5_000_000,
            'effective_from' => now()->toDateString(),
        ]);

        $batch = Batch::factory()->create([
            'branch_id' => $branch->id,
            'course_id' => $course->id,
            'code' => 'BATCH-1',
            'capacity' => 20,
            'status' => 'planned',
        ]);

        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        $finance = app(FinanceService::class);
        $finance->assignFeeFor($enrollment);
        $invoice = $finance->generateInvoice($enrollment);

        $collector = User::factory()->create(['branch_id' => $branch->id]);

        $payment = $finance->recordPayment(
            $invoice,
            amountPaisa: 5_000_000,
            method: PaymentMethod::Cash,
            collector: $collector,
            reference: 'CASH-'.$invoice->id,
        );

        $receipt = app(FinanceService::class)->issueReceiptFor($payment);

        Notification::assertSentTo($student, ReceiptIssuedNotification::class, function (ReceiptIssuedNotification $notification) use ($receipt, $student): bool {
            $mail = $notification->toMail($student);

            $this->assertStringStartsWith('Receipt #', (string) $mail->subject);
            $this->assertStringContainsString((string) $receipt->number, (string) $mail->subject);

            $attachment = collect($mail->rawAttachments)->first(function (array $attachment) use ($receipt): bool {
                return $attachment['name'] === $receipt->number.'.pdf';
            });

            $this->assertNotNull($attachment, 'A receipt PDF attachment must be present.');
            $this->assertSame('application/pdf', $attachment['options']['mime']);
            $this->assertIsResource($attachment['data'], 'The PDF must be attached from a stream, not a local path.');
            $this->assertStringStartsWith('%PDF', (string) stream_get_contents($attachment['data']));

            return true;
        });

        $this->assertInstanceOf(File::class, $receipt->pdfFile);
        $this->assertStringStartsWith('%PDF', Storage::disk($receipt->pdfFile->disk)->get($receipt->pdfFile->key));

        $delivery = NotificationDelivery::query()
            ->where('recipient', $student->email)
            ->where('kind', 'receipt_email')
            ->first();

        $this->assertNotNull($delivery, 'A delivery record must be created for the receipt email.');
        $this->assertSame('sent', $delivery->status);
        $this->assertNotNull($delivery->sent_at);
    }

    public function test_the_receipt_email_is_delivered_through_the_mail_channel(): void
    {
        // Only mail is faked, so the real notification channel runs and fails
        // if Student stops being Notifiable.
        Mail::fake();

        $branch = $this->branch();
        $student = Student::factory()->create([
            'branch_id' => $branch->id,
            'status' => 'active',
            'email' => 'ali@example.test',
        ]);

        app(FinanceService::class)->issueReceiptFor($this->payment($branch, student: $student));

        $delivery = NotificationDelivery::query()->where('kind', 'receipt_email')->sole();

        $this->assertSame('ali@example.test', $delivery->recipient);
    }

    private function branch(string $code = 'RCP'): Branch
    {
        return Branch::factory()->create(['code' => $code]);
    }

    private function payment(Branch $branch, int $totalPaisa = 5_000_000, ?Student $student = null): Payment
    {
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
            'code' => 'RCP-'.$course->id,
            'capacity' => 20,
            'status' => 'planned',
        ]);

        $student ??= Student::factory()->create(['branch_id' => $branch->id, 'status' => 'active']);
        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        $finance = app(FinanceService::class);
        $finance->assignFeeFor($enrollment);
        $invoice = $finance->generateInvoice($enrollment);

        $collector = User::factory()->create(['branch_id' => $branch->id]);

        return $finance->recordPayment(
            $invoice,
            amountPaisa: $totalPaisa,
            method: PaymentMethod::Cash,
            collector: $collector,
            reference: 'CASH-'.$invoice->id,
        );
    }
}
