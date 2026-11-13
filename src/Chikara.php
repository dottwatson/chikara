<?php

namespace Chikara;

use Chikara\Menu\MenuItem;

class Chikara
{
    /** @var list<MenuItem> */
    protected static array $menu = [];

    public static function flush(): void
    {
        static::$menu = [];
    }

    public static function menu(MenuItem $item): void
    {
        static::$menu[] = $item;
    }

    /**
     * @return list<MenuItem>
     */
    public static function menuItems(): array
    {
        return static::$menu;
    }
}
