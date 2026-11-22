<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\File;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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
        $payment = $this->payment($this->branch());

        $receipt = app(FinanceService::class)->issueReceiptFor($payment);
        $again = app(FinanceService::class)->issueReceiptFor($payment);

        $this->assertSame($receipt->id, $again->id);
        $this->assertSame(1, Receipt::query()->count(), 'A payment is receipted once.');
        $this->assertSame(1, File::query()->count(), 'A second call must not store a second PDF.');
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

    private function branch(string $code = 'RCP'): Branch
    {
        return Branch::factory()->create(['code' => $code]);
    }

    private function payment(Branch $branch, int $totalPaisa = 5_000_000): Payment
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

        $student = Student::factory()->create(['branch_id' => $branch->id, 'status' => 'active']);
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
