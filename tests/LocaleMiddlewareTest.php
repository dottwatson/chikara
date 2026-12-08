<?php

namespace Chikara\Tests;

use Chikara\Http\Middleware\SetLocale;
use Chikara\Tests\Fixtures\User;
use Illuminate\Http\Request;

class LocaleMiddlewareTest extends TestCase
{
    public function test_a_well_formed_user_locale_is_applied(): void
    {
        $this->handle('fr_FR');

        $this->assertSame('fr_FR', app()->getLocale());
    }

    public function test_a_locale_with_a_region_is_applied(): void
    {
        $this->handle('en-US');

        $this->assertSame('en-US', app()->getLocale());
    }

    public function test_a_malformed_locale_is_ignored(): void
    {
        $fallback = app()->getLocale();

        $this->handle('../passwd');

        $this->assertSame($fallback, app()->getLocale());
    }

    public function test_a_malformed_locale_falls_back_to_the_panel_locale(): void
    {
        config(['chikara.locale' => 'it']);

        $this->handle('abcd');

        $this->assertSame('it', app()->getLocale());
    }

    public function test_a_model_without_locale_keeps_the_application_locale(): void
    {
        $fallback = app()->getLocale();
        $request = Request::create('/');
        $request->setUserResolver(fn () => new User);

        (new SetLocale)->handle($request, fn () => response('ok'));

        $this->assertSame($fallback, app()->getLocale());
    }

    public function test_a_model_locale_attribute_is_applied(): void
    {
        $user = new User;
        $user->setAttribute('locale', 'it');
        $request = Request::create('/');
        $request->setUserResolver(fn () => $user);

        (new SetLocale)->handle($request, fn () => response('ok'));

        $this->assertSame('it', app()->getLocale());
    }

    private function handle(string $locale): void
    {
        $request = Request::create('/');
        $request->setUserResolver(fn () => (object) ['locale' => $locale]);

        (new SetLocale)->handle($request, fn () => response('ok'));
    }
}
