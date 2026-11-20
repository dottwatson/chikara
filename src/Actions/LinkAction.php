<?php

namespace Chikara\Actions;

final class LinkAction extends EntityAction
{
    public function __construct(string $label, string $icon, string $url, ?string $ability = null)
    {
        parent::__construct($label, $icon, $url, 'GET', $ability);
    }
}
