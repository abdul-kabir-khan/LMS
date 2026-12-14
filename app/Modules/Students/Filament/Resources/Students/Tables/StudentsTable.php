<?php

declare(strict_types=1);

namespace App\Modules\Students\Filament\Resources\Students\Tables;

use App\Modules\Learning\Enums\LrnSyncState;
use App\Modules\Learning\Services\LearningSyncStatus;
use App\Modules\Platform\Filament\Actions\MoveToBranchAction;
use App\Modules\Platform\Models\Branch;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\DocumentReminders;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student_no')
                    ->label(__('academics.student.student_no'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('first_name')
                    ->label(__('academics.student.full_name'))
                    ->state(fn (Student $record): string => $record->fullName())
                    ->description(fn (Student $record): ?string => $record->phone)
                    ->searchable(auth()->user()?->hasAnyRole(['super_admin', 'branch_admin', 'admission_officer'])
                        ? ['first_name', 'last_name', 'email', 'cnic']
                        : ['first_name', 'last_name'])
                    ->sortable(),

                TextColumn::make('phone')
                    ->label(__('academics.student.phone'))
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('status')
                    ->label(__('academics.student.status'))
                    ->badge()
                    ->sortable(),

                TextColumn::make('enrollments_count')
                    ->label(__('academics.student.enrollments_count'))
                    ->counts('enrollments')
                    ->alignEnd(),

                // ROADMAP Phase 5: one place answers "is this person in Moodle?",
                // so the list cannot disagree with the batch roster.
                TextColumn::make('moodle_sync')
                    ->label(__('learning.sync.title'))
                    ->badge()
                    ->state(fn (Student $record): LrnSyncState => app(LearningSyncStatus::class)->forStudent($record)->state)
                    ->description(fn (Student $record): string => self::moodleDescription($record))
                    ->toggleable(),

                TextColumn::make('admitted_at')
                    ->label(__('academics.student.admitted_at'))
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('expiring')
                    ->label(__('assessment.due'))
                    ->visible(fn (): bool => auth()->user()?->can('students.document.view') === true)
                    ->query(function (Builder $query): Builder {
                        $actor = auth()->user();
                        abort_unless($actor && $actor->can('students.document.view'), 403);
                        $branches = Branch::query()->where('is_active', true)
                            ->when(! $actor->isSuperAdmin(), fn ($q) => $q->whereKey($actor->branch_id))->get();

                        return $query->where(function (Builder $students) use ($branches): void {
                            $students->whereRaw('1 = 0');
                            foreach ($branches as $branch) {
                                $students->orWhereIn('students.id', app(DocumentReminders::class)->due($branch)->select('student_id'));
                            }
                        });
                    }),
                SelectFilter::make('status')
                    ->label(__('academics.student.status'))
                    ->options(StudentStatus::class),
            ])
            ->recordActions([
                EditAction::make(),
                MoveToBranchAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('student_no');
    }

    /**
     * The detail line under the badge: the Moodle id, or why there is none.
     *
     * Branch scoping is the service's job; the table already lists only the
     * acting branch's students.
     */
    private static function moodleDescription(Student $record): string
    {
        $status = app(LearningSyncStatus::class)->forStudent($record);

        return $status->moodleUserId === null
            ? __('learning.sync.no_account')
            : __('learning.sync.student_detail', ['id' => $status->moodleUserId]);
    }
}
