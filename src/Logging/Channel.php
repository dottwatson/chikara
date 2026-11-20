<?php

namespace Chikara\Logging;

use Illuminate\Support\Facades\Log;
use Monolog\Handler\NullHandler;
use Monolog\Logger;

class Channel
{
    public const NAME = 'chikara';

    public static function register(?string $path = null): void
    {
        if ((bool) config('chikara.log.enabled', true)) {
            $channel = [
                'driver' => 'daily',
                'path' => $path ?? storage_path('logs/'.self::NAME.'.log'),
                'level' => 'debug',
                'days' => (int) config('chikara.log.retention', 14),
            ];
        } else {
            $name = self::NAME;

            // extend() rebinds the closure onto LogManager, which has no null driver.
            // Without this creator an unknown driver name falls back to the emergency log file.
            Log::extend('null', static function ($app, array $config) use ($name): Logger {
                return new Logger($name, [
                    new NullHandler($config['level'] ?? 'debug'),
                ]);
            });

            $channel = [
                'driver' => 'null',
                'level' => 'debug',
            ];
        }

        config(['logging.channels.'.self::NAME => $channel]);

        Log::forgetChannel(self::NAME);
    }
}
