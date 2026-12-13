<?php
declare(strict_types=1);

namespace App\Modules\Learning\Actions;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Learning\Helpers\BranchContext;
use App\Modules\Learning\Helpers\SetBranchContext;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Learning\Models\Student;
use App\Modules\Learning\Models\LrnCourseMapping;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Students\Models\Student as StudentModel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\User as FacadesUser;
use Throwable;

final class SyncUserProfilesFromMoodle implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;

    public function uniqueId(): string
    {
        return 'sync-user-profiles-from-moodle';
    }

    public function handle(): void
    {
        try {
            $this->syncAllUserProfiles();
        } catch (\Throwable $e) {
            Log::error('Sync user profiles from Moodle failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /** @return array{synced: int, skipped: int, failed: int} */
    private function syncAllUserProfiles(): array
    {
        $counts = ['synced' => 0, 'skipped' => 0, 'failed' => 0];

        $moodle = app(\App\Modules\Learning\Moodle\MoodleWebService::class);

        // Get all active enrollments with mapped students
        $enrollments = \App\Modules\Academics\Models\Enrollment::query()
            ->whereIn('status', [EnrollmentStatus::Active->value, EnrollmentStatus::Completed->value])
            ->whereNotNull('student_id')
            ->get(['id', 'student_id', 'branch_id', 'fee_structure_id']);

        if ($enrollments->isEmpty()) {
            return $counts;
        }

        // Get unique student IDs and their branches
        $studentIds = $enrollments->pluck('student_id')->unique()->all();
        $studentBranches = $enrollments->pluck('branch_id', 'student_id')->toArray();

        // Get user mappings for these students
        $mappings = LrnUserMapping::whereIn('ims_student_id', $studentIds)
            ->pluck('moodle_user_id', 'ims_student_id')
            ->toArray();

        // Get students with their data
        $students = StudentModel::whereIn('id', $studentIds)
            ->get(['id', 'email', 'first_name', 'last_name', 'student_no', 'branch_id'])
            ->keyBy('id');

        // Get course mappings to determine which courses each student is in
        $enrollmentStudentIds = $enrollments->pluck('student_id')->unique()->all();
        $courseMappings = LrnCourseMapping::whereIn('ims_fee_structure_id', 
            \App\Modules\Academics\Models\Enrollment::query()
                ->whereIn('student_id', $enrollmentStudentIds)
                ->pluck('fee_structure_id')->unique()->all())
            ->whereNotNull('moodle_course_id')
            ->get(['ims_fee_structure_id', 'moodle_course_id', 'branch_id'])
            ->keyBy('ims_fee_structure_id');

        foreach ($students as $student) {
            try {
                $result = $this->syncSingleUserProfile($student, $moodle, $mappings[$student->id] ?? null, $studentBranches[$student->id] ?? null, $courseMappings);
                if ($result['synced']) {
                    $counts['synced']++;
                } else {
                    $counts['skipped']++;
                }
            } catch (\Throwable $e) {
                Log::warning("Failed to sync user profile for student {$student->id}", [
                    'error' => $e->getMessage(),
                    'email' => $student->email ?? 'unknown',
                ]);
                $counts['failed']++;
            }
        }

        return $counts;
    }

    /** @return array{synced: bool, details: string} */
    private function syncSingleUserProfile(
        StudentModel $student,
        $moodle,
        ?int $moodleUserId,
        ?int $branchId,
        \Illuminate\Support\Collection $courseMappings
    ): array
    {
        // If user already has a Moodle account, update it
        if ($moodleUserId !== null && $moodleUserId > 0) {
            try {
                $updated = $moodle->call('core_user_update_users', [
                    'users' => [
                        'id' => $moodleUserId,
                        'email' => $student->email,
                        'firstname' => $student->first_name,
                        'lastname' => $student->last_name,
                    ]
                ]);

                // Update or create the mapping
                $mapping = LrnUserMapping::where('ims_student_id', $student->id)
                    ->first();

                if ($mapping !== null) {
                    $mapping->update([
                        'moodle_user_id' => $moodleUserId,
                        'branch_id' => $branchId ?? $student->branch_id,
                        'sync_status' => 'succeeded',
                    ]);
                } else {
                    LrnUserMapping::create([
                        'moodle_user_id' => $moodleUserId,
                        'ims_student_id' => $student->id,
                        'branch_id' => $branchId ?? $student->branch_id,
                        'sync_status' => 'succeeded',
                    ]);
                }

                return ['synced' => true, 'details' => 'Profile updated'];
            } catch (\Throwable $e) {
                // If update fails, try to create new account
                Log::warning("Moodle user update failed, trying create for student {$student->id}", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Try to find existing Moodle account by email
        $existingId = null;
        try {
            $existing = $moodle->call('core_user_get_users_by_field', [
                'field' => 'email',
                'values' => [$student->email],
            ]);
            $first = $existing[0] ?? null;
            $existingId = $first['id'] ?? null;
        } catch (\Throwable $e) {
            // Ignore - will try create below
        }

        if ($existingId !== null && $existingId > 0) {
            // Update the mapping to point to existing account
            $mapping = LrnUserMapping::where('ims_student_id', $student->id)->first();
            if ($mapping !== null) {
                $mapping->update([
                    'moodle_user_id' => $existingId,
                    'branch_id' => $branchId ?? $student->branch_id,
                    'sync_status' => 'succeeded',
                ]);
            }
            return ['synced' => true, 'details' => 'Found existing Moodle account'];
        }

        // Create new Moodle account
        try {
            $created = $moodle->call('core_user_create_users', [
                'users' => [
                    'username' => 'ims-' . $student->student_no,
                    'email' => $student->email,
                    'firstname' => $student->first_name,
                    'lastname' => $student->last_name,
                    'auth' => 'oidc', // OIDC only, password never used
                ]
            ]);

            $first = $created[0] ?? null;
            $newMoodleUserId = $first['id'] ?? 0;

            if ($newMoodleUserId > 0) {
                // Create the mapping
                LrnUserMapping::create([
                    'moodle_user_id' => $newMoodleUserId,
                    'ims_student_id' => $student->id,
                    'branch_id' => $branchId ?? $student->branch_id,
                    'sync_status' => 'succeeded',
                ]);

                return ['synced' => true, 'details' => 'New Moodle acc
