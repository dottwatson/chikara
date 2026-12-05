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

    public function page(Context $context): View|Responsable;
}
