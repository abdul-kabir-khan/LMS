<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Batches\RelationManagers;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The batch roster. Enrolling goes through EnrollmentService so seat, branch,
 * status and duplicate checks cannot be bypassed by the panel.
 */
class EnrollmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'enrollments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('academics.enrollment.plural');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('enrolled_at')
                    ->label(__('academics.enrollment.enrolled_at'))
                    ->required()
                    ->native(false),

                Select::make('status')
                    ->label(__('academics.enrollment.status'))
                    ->options(EnrollmentStatus::class)
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student.student_no')
                    ->label(__('academics.student.student_no'))
                    ->searchable(),

                TextColumn::make('student.first_name')
                    ->label(__('academics.student.full_name'))
                    ->state(fn (Enrollment $record): string => $record->student?->fullName() ?? '')
                    ->searchable(['first_name', 'last_name']),

                TextColumn::make('enrolled_at')
                    ->label(__('academics.enrollment.enrolled_at'))
                    ->date()
                    ->sortable(),

                TextColumn::make('status')
                    ->label(__('academics.enrollment.status'))
                    ->badge(),
            ])
            ->defaultSort('enrolled_at')
            ->headerActions([
                $this->enrollAction(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    private function enrollAction(): Action
    {
        return Action::make('enroll')
            ->label(__('academics.enrollment.enroll'))
            ->icon('heroicon-o-user-plus')
            ->schema([
                Select::make('student_id')
                    ->label(__('academics.enrollment.student'))
                    ->options(fn (): array => $this->availableStudents())
                    ->searchable()
                    ->required(),

                DatePicker::make('enrolled_at')
                    ->label(__('academics.enrollment.enrolled_at'))
                    ->default(fn (): string => now()->toDateString())
                    ->required()
                    ->native(false),
            ])
            ->modalDescription(__('academics.enrollment.enroll_help'))
            ->action(function (array $data): void {
                $student = Student::query()->findOrFail($data['student_id']);

                try {
                    app(EnrollmentService::class)->enroll(
                        $student,
                        $this->batch(),
                        CarbonImmutable::parse((string) $data['enrolled_at']),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title(collect($exception->errors())->flatten()->first())
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title(__('academics.enrollment.enrolled', ['name' => $student->fullName()]))
                    ->send();
            });
    }

    /**
     * Branch students who are active and not already in this batch.
     *
     * @return array<int, string>
     */
    private function availableStudents(): array
    {
        $batch = $this->batch();

        return Student::query()
            ->where('branch_id', $batch->branch_id)
            ->where('status', 'active')
            ->whereDoesntHave('enrollments', fn ($query) => $query->where('batch_id', $batch->id))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get()
            ->mapWithKeys(fn (Student $student): array => [
                $student->id => $student->student_no.' — '.$student->fullName(),
            ])
            ->all();
    }

    private function batch(): Batch
    {
        /** @var Batch $batch */
        $batch = $this->getOwnerRecord();

        return $batch;
    }
}
