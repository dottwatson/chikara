<?php

namespace Chikara\Logging;

use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\NullHandler;
use Monolog\Logger;
use ReflectionProperty;

/**
 * The chikara log channel.
 *
 * register() writes logging.channels.chikara when the host has not defined that channel already.
 * An enabled channel is a daily file under storage/logs, kept for chikara.log.retention days, at
 * chikara.log.level. A disabled channel discards records. NAME is the channel name "chikara".
 */
class Channel
{
    public const NAME = 'chikara';

    /**
     * Install the channel config unless the host already has one.
     *
     * @param  string|null  $path  Log file path. Null uses storage/logs/chikara.log.
     * @return void Does nothing when logging.channels.chikara is already an array. Otherwise forgets any cached channel.
     */
    public static function register(?string $path = null): void
    {
        $key = 'logging.channels.'.self::NAME;

        if (is_array(config($key))) {
            return;
        }

        $level = config('chikara.log.level', 'debug');

        $channel = (bool) config('chikara.log.enabled', true)
            ? [
                'driver' => 'daily',
                'path' => $path ?? storage_path('logs/'.self::NAME.'.log'),
                'level' => $level,
                'days' => (int) config('chikara.log.retention', 14),
            ]
            : self::disabled($level);

        config([$key => $channel]);

        Log::forgetChannel(self::NAME);
    }

    /**
     * Build a channel config that discards records.
     *
     * @param  mixed  $level  Level stored on the channel. It is not interpreted here.
     * @return array{driver: string, handler?: class-string, level: mixed} A null driver when that creator can be added, otherwise a monolog channel with a NullHandler.
     */
    private static function disabled(mixed $level): array
    {
        if (self::extendNullDriver()) {
            return [
                'driver' => 'null',
                'level' => $level,
            ];
        }

        return [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
            'level' => $level,
        ];
    }

    /**
     * Register a null log driver once, without replacing a creator the host already added.
     *
     * @return bool True when the null creator is available after this call, including when it already existed. False when the log manager cannot be read.
     */
    private static function extendNullDriver(): bool
    {
        $manager = Log::getFacadeRoot();

        if (! $manager instanceof LogManager) {
            return false;
        }

        $creators = (new ReflectionProperty($manager, 'customCreators'))->getValue($manager);

        if (isset($creators['null'])) {
            return false;
        }

        $name = self::NAME;

        Log::extend('null', static function ($app, array $config) use ($name): Logger {
            return new Logger($name, [
                new NullHandler(Logger::toMonologLevel($config['level'] ?? 'debug')),
            ]);
        });

        return true;
    }
}
