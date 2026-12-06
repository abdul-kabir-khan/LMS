<?php

declare(strict_types=1);

namespace Tests;

use Closure;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Schema;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Arr;
use Livewire\Features\SupportTesting\Testable;

abstract class TestCase extends BaseTestCase
{
    /**
     * PHPUnit's `<php><env>` block writes $_ENV, but Laravel reads $_SERVER
     * first, so an environment variable exported by the shell wins over
     * phpunit.xml. The Compose `app` container exports DB_CONNECTION=pgsql and
     * CACHE_STORE=redis, so a suite started there would ignore the test
     * configuration and run `migrate:fresh` against the development database.
     * Mirroring $_ENV onto $_SERVER makes phpunit.xml authoritative wherever the
     * suite runs.
     */
    public function createApplication(): Application
    {
        foreach ($_ENV as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $_SERVER[$key] = $value;
            }
        }

        /** @var Application $app */
        $app = parent::createApplication();

        return $app;
    }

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
