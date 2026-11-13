<?php

namespace Chikara;

use Chikara\Menu\MenuItem;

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
