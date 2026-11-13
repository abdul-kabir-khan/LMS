<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\File;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Enums\DocumentType;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentDocument;
use App\Modules\Students\Services\StudentDocumentService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class StudentDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();
        Storage::fake('local');
        config()->set('institute.documents_disk', 'local');
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_an_upload_stores_the_file_and_records_its_metadata(): void
    {
        $student = Student::factory()->create();
        $upload = UploadedFile::fake()->create('cnic.pdf', 24, 'application/pdf');

        $document = $this->service()->store(
            $student,
            $upload,
            DocumentType::Cnic,
            CarbonImmutable::parse('2031-06-30'),
        );

        $this->assertSame(DocumentType::Cnic, $document->document_type);
        $this->assertSame('2031-06-30', $document->expires_at?->toDateString());
        $this->assertFalse($document->isExpired());

        $file = $document->refresh()->file;

        $this->assertNotNull($file);
        $this->assertSame('cnic.pdf', $file->original_name);
        $this->assertSame('application/pdf', $file->mime);
        $this->assertSame(64, strlen($file->checksum), 'The checksum is a sha256 hash.');
        $this->assertSame('private', $file->visibility);
        $this->assertSame($document->getMorphClass(), $file->attachable_type);
        $this->assertSame($document->id, $file->attachable_id);
        Storage::disk('local')->assertExists($file->key);
    }

    public function test_a_signed_link_downloads_the_document(): void
    {
        $document = $this->document();

        $response = $this->get($this->service()->temporaryDownloadUrl($document));

        $response->assertOk();
        $response->assertDownload($document->file->original_name);
    }

    public function test_a_link_cannot_be_minted_for_another_branchs_document(): void
    {
        $beta = Branch::factory()->create();
        $document = $this->documentFor(Student::factory()->create(['branch_id' => $beta->id]));
        $alpha = Branch::factory()->create();

        app(BranchContext::class)->set($alpha->id);

        $this->expectException(AuthorizationException::class);

        $this->service()->temporaryDownloadUrl($document);
    }

    public function test_a_link_is_still_minted_for_the_active_branch_and_for_super_admins(): void
    {
        $branch = Branch::factory()->create();
        $document = $this->documentFor(Student::factory()->create(['branch_id' => $branch->id]));

        app(BranchContext::class)->set($branch->id);
        $this->assertStringContainsString('signature=', $this->service()->temporaryDownloadUrl($document));

        // A super admin has no branch context and reads across branches.
        app(BranchContext::class)->set(null);
        $this->assertStringContainsString('signature=', $this->service()->temporaryDownloadUrl($document));
    }

    public function test_an_authenticated_staff_member_cannot_use_another_branchs_signed_link(): void
    {
        $beta = Branch::factory()->create();
        $alpha = Branch::factory()->create();

        $document = $this->documentFor(Student::factory()->create(['branch_id' => $beta->id]));
        $url = $this->service()->temporaryDownloadUrl($document);

        $this->actingAs(User::factory()->create(['branch_id' => $alpha->id]))
            ->get($url)
            ->assertNotFound();
    }

    public function test_an_anonymous_holder_of_the_signed_link_may_download(): void
    {
        $branch = Branch::factory()->create();
        $document = $this->documentFor(Student::factory()->create(['branch_id' => $branch->id]));

        $url = $this->service()->temporaryDownloadUrl($document);

        $this->get($url)->assertOk();
    }

    public function test_an_unsigned_link_is_refused(): void
    {
        $document = $this->document();

        $this->get(route('student-documents.download', ['document' => $document->id]))
            ->assertForbidden();
    }

    public function test_an_expired_link_is_refused(): void
    {
        $document = $this->document();

        $expired = URL::temporarySignedRoute(
            'student-documents.download',
            CarbonImmutable::now()->subMinute(),
            ['document' => $document->id],
        );

        $this->get($expired)->assertForbidden();
    }

    public function test_a_link_for_a_missing_object_returns_not_found(): void
    {
        $document = $this->document();

        Storage::disk('local')->delete($document->file->key);

        $this->get($this->service()->temporaryDownloadUrl($document))->assertNotFound();
    }

    public function test_deleting_a_document_removes_the_row_and_the_file(): void
    {
        $document = $this->document();
        $key = $document->file->key;
        $fileId = $document->file->id;

        $this->service()->delete($document);

        $this->assertDatabaseMissing('student_documents', ['id' => $document->id]);
        $this->assertDatabaseMissing('files', ['id' => $fileId]);
        Storage::disk('local')->assertMissing($key);
    }

    public function test_an_expiry_date_in_the_past_is_rejected(): void
    {
        $student = Student::factory()->create();

        try {
            $this->service()->store(
                $student,
                UploadedFile::fake()->create('photo.png', 8, 'image/png'),
                DocumentType::Photo,
                CarbonImmutable::now()->subDay(),
            );
            $this->fail('A past expiry date must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('expires_at', $exception->errors());
        }

        $this->assertSame(0, StudentDocument::query()->count());
        $this->assertSame(0, File::query()->count());
    }

    public function test_a_document_expires_at_the_end_of_its_expiry_day(): void
    {
        $student = Student::factory()->create();
        $document = StudentDocument::factory()->create([
            'student_id' => $student->id,
            'expires_at' => CarbonImmutable::now()->toDateString(),
        ]);

        $this->assertFalse($document->isExpired(), 'A document is valid through its expiry date.');

        $document->update(['expires_at' => CarbonImmutable::now()->subDay()->toDateString()]);

        $this->assertTrue($document->refresh()->isExpired());
    }

    private function service(): StudentDocumentService
    {
        return app(StudentDocumentService::class);
    }

    private function document(): StudentDocument
    {
        return $this->documentFor(Student::factory()->create());
    }

    private function documentFor(Student $student): StudentDocument
    {
        return $this->service()->store(
            $student,
            UploadedFile::fake()->create('transcript.pdf', 16, 'application/pdf'),
            DocumentType::Transcript,
        );
    }
}
