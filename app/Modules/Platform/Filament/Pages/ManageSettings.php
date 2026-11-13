<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Pages;

use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Edits settings. Values are written through the Settings service rather than the
 * model so the cache is flushed with every change.
 *
 * Scope follows the actor: a super administrator edits the institute default,
 * while anyone else edits their own branch's values. Saving from branch A must
 * never change what branch B reads, which is why the branch id is derived from
 * the authenticated user rather than from the form.
 *
 * @property-read Schema $form
 */
class ManageSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 90;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('platform.setting.manage');
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return 'settings';
    }

    public function getTitle(): string|Htmlable
    {
        return __('academics.settings.title');
    }

    public function mount(): void
    {
        $this->form->fill($this->effectiveValues(app(Settings::class)));
    }

    /**
     * The values this actor currently sees: branch overrides laid over the
     * institute defaults. The form starts from these, so a save must compare
     * against them or every inherited value would become a pinned override.
     *
     * @return array<string, int|string>
     */
    private function effectiveValues(Settings $settings): array
    {
        return [
            'currency' => $settings->currency(),
            'fee_grace_days' => $settings->feeGraceDays(),
            'student_number_prefix' => $settings->studentNumberPrefix(),
            'student_number_padding' => $settings->studentNumberPadding(),
            'attendance_threshold_percent' => $settings->attendanceThresholdPercent(),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('academics.settings.institute'))
                    ->description(__('academics.settings.institute_help'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('currency')
                            ->label(__('academics.settings.currency'))
                            ->required()
                            ->maxLength(3),

                        TextInput::make('fee_grace_days')
                            ->label(__('academics.settings.fee_grace_days'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(365),

                        TextInput::make('student_number_prefix')
                            ->label(__('academics.settings.student_number_prefix'))
                            ->required()
                            ->maxLength(10),

                        TextInput::make('student_number_padding')
                            ->label(__('academics.settings.student_number_padding'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(10),

                        TextInput::make('attendance_threshold_percent')
                            ->label(__('academics.settings.attendance_threshold_percent'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(100),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    // Not 'form': the topbar renders its own form with that id and
                    // the submit would be routed to that component instead.
                    ->id('settings-form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label(__('academics.settings.save'))
                                ->submit('save'),
                        ]),
                    ]),
            ]);
    }

    public function save(): void
    {
        /** @var array<string, mixed> $data */
        $data = $this->form->getState();
        $settings = app(Settings::class);

        $user = auth()->user();
        $branchId = $user instanceof User && ! $user->isSuperAdmin() ? $user->branch_id : null;

        /** @var list<string> $integerKeys */
        $integerKeys = ['fee_grace_days', 'student_number_padding', 'attendance_threshold_percent'];

        // Only write what actually changed. Writing the whole form would turn every
        // inherited value into a branch override, so a later institute-wide change
        // would silently stop reaching this branch.
        $effective = $this->effectiveValues($settings);

        foreach ($data as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $normalized = in_array($key, $integerKeys, true) ? (int) $value : (string) $value;

            if (array_key_exists($key, $effective) && $normalized === $effective[$key]) {
                continue;
            }

            $settings->set($key, $normalized, $branchId);
        }

        Notification::make()
            ->success()
            ->title(__('academics.settings.saved'))
            ->send();
    }
}
