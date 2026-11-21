<?php

declare(strict_types=1);

namespace Tests;

use Closure;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Schema;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Arr;
use Livewire\Features\SupportTesting\Testable;

abstract class TestCase extends BaseTestCase
{
    /**
     * Filament's fillForm() ends with a Livewire refresh(), which remounts the
     * component and drops the state it just filled in. Fill the schema data
     * directly instead so form submissions in tests carry the intended values.
     */
    protected function setUpTraits(): array
    {
        $traits = parent::setUpTraits();

        Testable::macro('fillForm', function (array|Closure $state = [], ?string $form = null): Testable {
            $livewire = $this->instance();

            if ($livewire instanceof HasActions) {
                $form ??= $livewire->getMountedActionSchemaName();
            }

            $form ??= $livewire->getDefaultTestingSchemaName();

            /** @var Schema $schema */
            $schema = $livewire->{$form};

            if ($state instanceof Closure) {
                $state = $state($schema->getRawState());
            }

            $statePath = $schema->getStatePath();

            foreach (Arr::undot($state) as $key => $value) {
                $this->set(($statePath === '') ? $key : "{$statePath}.{$key}", $value);
            }

            return $this;
        });

        return $traits;
    }
}
