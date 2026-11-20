<?php

namespace Chikara;

use Chikara\Logging\Channel;
use Chikara\Menu\MenuItem;
use Illuminate\Support\Facades\Log;

class Chikara
{
    /** @var list<MenuItem> */
    protected static array $topbar = [];

    /** @var list<MenuItem> */
    protected static array $sidebar = [];

    public static function flush(): void
    {
        foreach ([static::$topbar, static::$sidebar] as $items) {
            foreach ($items as $item) {
                $item->release();
            }
        }

        static::$topbar = [];
        static::$sidebar = [];
    }

    public static function menu(MenuItem $item): void
    {
        static::topbar($item);
    }

    public static function topbar(MenuItem $item): void
    {
        static::place($item, 'topbar');
    }

    public static function sidebar(MenuItem $item): void
    {
        static::place($item, 'sidebar');
    }

    public static function topbarEnabled(): bool
    {
        return config('chikara.topbar') === null ? true : (bool) config('chikara.topbar');
    }

    public static function sidebarEnabled(): bool
    {
        return config('chikara.sidebar') === null ? true : (bool) config('chikara.sidebar');
    }

    /**
     * @return list<MenuItem>
     */
    public static function menuItems(): array
    {
        return static::topbarItems();
    }

    /**
     * @return list<MenuItem>
     */
    public static function topbarItems(): array
    {
        return static::$topbar;
    }

    /**
     * @return list<MenuItem>
     */
    public static function sidebarItems(): array
    {
        return static::$sidebar;
    }

    public static function logDebug(string|\Stringable $message, array $context = []): void
    {
        Log::channel(Channel::NAME)->debug($message, $context);
    }

    public static function logInfo(string|\Stringable $message, array $context = []): void
    {
        Log::channel(Channel::NAME)->info($message, $context);
    }

    public static function logWarning(string|\Stringable $message, array $context = []): void
    {
        Log::channel(Channel::NAME)->warning($message, $context);
    }

    public static function logError(string|\Stringable $message, array $context = []): void
    {
        Log::channel(Channel::NAME)->error($message, $context);
    }

    public static function log(string|\Stringable $message, array $context = []): void
    {
        $level = config('logging.channels.'.Channel::NAME.'.level', 'debug');

        Log::channel(Channel::NAME)->log($level, $message, $context);
    }

    protected static function place(MenuItem $item, string $menu): void
    {
        $item->assign($menu);

        if ($menu === 'topbar') {
            if (! in_array($item, static::$topbar, true)) {
                static::$topbar[] = $item;
            }

            return;
        }

        if (! in_array($item, static::$sidebar, true)) {
            static::$sidebar[] = $item;
        }
    }
}
