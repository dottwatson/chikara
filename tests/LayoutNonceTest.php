<?php

namespace Chikara\Tests;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;

class LayoutNonceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app['view']->share('errors', new ViewErrorBag);

        Route::get('/login', fn () => 'login')->name('chikara.login');
        Route::post('/login', fn () => 'login')->name('chikara.login.store');
        Route::get('/forgot', fn () => 'forgot')->name('chikara.password.request');
    }

    public function test_the_layout_has_no_nonce_attribute_unless_the_container_has_one(): void
    {
        $html = view('chikara::auth.login')->render();

        $this->assertStringContainsString('<script>', $html);
        $this->assertStringNotContainsString('nonce', $html);

        app()->instance('csp-nonce', '');
        $empty = view('chikara::auth.login')->render();

        $this->assertStringNotContainsString('nonce', $empty);

        app()->instance('csp-nonce', 'nonce-1');
        $withNonce = view('chikara::auth.login')->render();

        $this->assertSame(2, substr_count($withNonce, '<script nonce="nonce-1">'));
        $this->assertStringNotContainsString('nonce=""', $withNonce);
    }
}
