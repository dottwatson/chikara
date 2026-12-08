<?php

namespace Chikara\Tests;

use Chikara\ChikaraServiceProvider;
use Illuminate\Support\Facades\DB;

class PackageBootsTest extends TestCase
{
    public function test_package_boots_with_config_on_sqlite(): void
    {
        $provider = $this->app->getProvider(ChikaraServiceProvider::class);

        $this->assertInstanceOf(ChikaraServiceProvider::class, $provider);
        $this->assertIsArray(config('chikara'));
        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }
}
