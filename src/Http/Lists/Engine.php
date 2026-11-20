<?php

namespace Chikara\Http\Lists;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\View\View;

interface Engine
{
    /**
     * @return array<string, mixed>
     */
    public function table(Context $context): array;

    /**
     * @param  array<string, mixed>  $table
     * @param  list<string>  $actions
     * @return array<string, mixed>
     */
    public function omitRowActions(array $table, array $actions): array;

    public function page(Context $context): View|Responsable;
}
