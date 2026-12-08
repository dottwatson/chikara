<?php

namespace Chikara\Actions;

/**
 * A navigation action. It is an EntityAction fixed to GET.
 *
 * The label, icon, and URL are required. The ability is optional: null means the action is shown
 * to anyone who can see the place that renders it.
 */
final class LinkAction extends EntityAction
{
    /**
     * Build a GET action that opens $url.
     *
     * @param  string  $label  Text shown on the action. An empty label is rejected by EntityAction.
     * @param  string  $icon  Tabler icon name, with or without a leading "ti".
     * @param  string  $url  Destination. An empty URL is rejected. A "__ID__" token is replaced when the action is rendered for a row.
     * @param  string|null  $ability  Named ability checked by AbilityChecker. Null means no extra ability.
     * @return void
     */
    public function __construct(string $label, string $icon, string $url, ?string $ability = null)
    {
        parent::__construct($label, $icon, $url, 'GET', $ability);
    }
}
