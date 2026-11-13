<?php

declare(strict_types=1);

namespace App\Modules\Students\Filament\Resources\Students\RelationManagers;

use App\Modules\Students\Enums\DocumentType;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentDocument;
use App\Modules\Students\Services\StudentDocumentService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Documents for a student. The bytes never leave the private disk: the download
 * action asks the service for a signed, expiring URL and opens it.
 */
class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('academics.document.plural');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('document_type')
                    ->label(__('academics.document.type'))
                    ->options(DocumentType::class)
                    ->required(),

                DatePicker::make('expires_at')
                    ->label(__('academics.document.expires_at'))
                    ->native(false)
                    ->helperText(__('academics.document.expires_at_hint')),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('document_type')
                    ->label(__('academics.document.type'))
                    ->badge(),

                TextColumn::make('file.original_name')
                    ->label(__('academics.document.file'))
                    ->limit(40),

                TextColumn::make('expires_at')
                    ->label(__('academics.document.expires_at'))
                    ->badge()
                    ->date()
                    ->placeholder(__('academics.document.no_expiry'))
                    ->color(fn (StudentDocument $record): string => $record->isExpired() ? 'danger' : 'gray'),

                IconColumn::make('verified_by')
                    ->label(__('academics.document.verified'))
                    ->boolean()
                    ->state(fn (StudentDocument $record): bool => $record->isVerified()),

                TextColumn::make('created_at')
                    ->label(__('academics.document.uploaded_at'))
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->headerActions([
                $this->uploadAction(),
            ])
            ->recordActions([
                Action::make('download')
                    ->label(__('academics.document.download'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (StudentDocument $record): string => app(StudentDocumentService::class)
                        ->temporaryDownloadUrl($record))
                    ->openUrlInNewTab(),

                Action::make('verify')
                    ->label(__('academics.document.verify'))
                    ->icon('heroicon-o-check-badge')
                    ->visible(fn (StudentDocument $record): bool => ! $record->isVerified())
                    ->action(function (StudentDocument $record): void {
                        $record->update(['verified_by' => auth()->id()]);

                        Notification::make()->success()->title(__('academics.document.verified_now'))->send();
                    }),

                EditAction::make(),

                Action::make('remove')
                    ->label(__('academics.document.delete'))
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('academics.document.delete_help'))
                    ->action(function (StudentDocument $record): void {
                        app(StudentDocumentService::class)->delete($record);

                        Notification::make()->success()->title(__('academics.document.deleted'))->send();
                    }),
            ]);
    }

    private function uploadAction(): Action
    {
        return Action::make('upload')
            ->label(__('academics.document.upload'))
            ->icon('heroicon-o-arrow-up-tray')
            ->schema([
                Select::make('document_type')
                    ->label(__('academics.document.type'))
                    ->options(DocumentType::class)
                    ->required(),

                DatePicker::make('expires_at')
                    ->label(__('academics.document.expires_at'))
                    ->native(false)
                    ->helperText(__('academics.document.expires_at_hint')),

                FileUpload::make('file')
                    ->label(__('academics.document.file'))
                    ->storeFiles(false)
                    ->maxSize(10240)
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                    ->required(),
            ])
            ->modalDescription(__('academics.document.upload_help'))
            ->action(function (array $data): void {
                $upload = $data['file'] ?? null;

                if (! $upload instanceof UploadedFile) {
                    Notification::make()->danger()->title(__('academics.document.upload_failed'))->send();

                    return;
                }

                try {
                    app(StudentDocumentService::class)->store(
                        $this->student(),
                        $upload,
                        DocumentType::from((string) $data['document_type']),
                        blank($data['expires_at'] ?? null)
                            ? null
                            : CarbonImmutable::parse((string) $data['expires_at']),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title(collect($exception->errors())->flatten()->first())
                        ->send();

                    return;
                }

                Notification::make()->success()->title(__('academics.document.uploaded'))->send();
            });
    }

    private function student(): Student
    {
        /** @var Student $student */
        $student = $this->getOwnerRecord();

        return $student;
    }
}
