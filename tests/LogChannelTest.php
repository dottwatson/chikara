<?php

namespace Chikara\Tests;

use Chikara\Logging\Channel;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\NullHandler;
use Monolog\Handler\TestHandler;
use Monolog\Logger;

class LogChannelTest extends TestCase
{
    public function test_the_level_comes_from_chikara_log_level(): void
    {
        config([
            'logging.channels.chikara' => null,
            'chikara.log.enabled' => true,
            'chikara.log.level' => 'warning',
        ]);

        Channel::register();

        $this->assertSame('daily', config('logging.channels.chikara.driver'));
        $this->assertSame('warning', config('logging.channels.chikara.level'));
    }

    public function test_a_host_channel_is_left_in_place(): void
    {
        config([
            'logging.channels.chikara' => [
                'driver' => 'single',
                'path' => storage_path('logs/host-chikara.log'),
                'level' => 'error',
            ],
        ]);

        Channel::register();

        $this->assertSame('single', config('logging.channels.chikara.driver'));
        $this->assertSame('error', config('logging.channels.chikara.level'));
    }

    public function test_a_disabled_channel_discards_with_a_null_handler(): void
    {
        config([
            'logging.channels.chikara' => null,
            'chikara.log.enabled' => false,
            'chikara.log.level' => 'error',
        ]);

        Channel::register();

        $this->assertSame('null', config('logging.channels.chikara.driver'));
        $this->assertSame('error', config('logging.channels.chikara.level'));

        $logger = Log::channel('chikara');
        $this->assertInstanceOf(NullHandler::class, $logger->getHandlers()[0]);
    }

    public function test_an_existing_null_driver_is_not_replaced(): void
    {
        Log::extend('null', static function (): Logger {
            return new Logger('host', [new TestHandler]);
        });

        config([
            'logging.channels.chikara' => null,
            'chikara.log.enabled' => false,
            'chikara.log.level' => 'error',
        ]);

        Channel::register();

        $this->assertSame(NullHandler::class, config('logging.channels.chikara.handler'));

        $host = Log::build([
            'driver' => 'null',
            'level' => 'debug',
        ]);

        $this->assertInstanceOf(TestHandler::class, $host->getHandlers()[0]);
    }
}
