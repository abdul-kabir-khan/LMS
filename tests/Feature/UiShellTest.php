<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class UiShellTest extends TestCase
{
    public function test_the_home_page_renders_in_ltr_english(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('dir="ltr"', false)
            ->assertSee('lang="en"', false)
            ->assertSee(config('app.name'), false)
            ->assertSee(__('ui.home.heading'), false);
    }

    public function test_the_shell_switches_direction_for_an_rtl_locale(): void
    {
        app()->setLocale('ur');

        $this->get('/')
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('lang="ur"', false);
    }

    public function test_the_layout_uses_logical_spacing_only(): void
    {
        $html = $this->get('/')->getContent();

        // Physical direction utilities would break RTL; logical ones must be used.
        foreach (['ml-', 'mr-', 'pl-', 'pr-', 'text-left', 'text-right', 'left-0', 'right-0'] as $physical) {
            $this->assertStringNotContainsString($physical, (string) $html, "Found physical utility [{$physical}] in the layout.");
        }
    }

    public function test_the_not_found_page_is_self_contained(): void
    {
        $response = $this->get('/this-page-does-not-exist');

        $response->assertNotFound()
            ->assertSee('404', false)
            ->assertSee(__('ui.errors.back_home'), false)
            // Error pages must not depend on built assets.
            ->assertDontSee('/build/', false);
    }

    public function test_the_error_page_respects_rtl(): void
    {
        app()->setLocale('ur');

        $this->get('/this-page-does-not-exist')
            ->assertNotFound()
            ->assertSee('dir="rtl"', false);
    }
}
