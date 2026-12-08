<?php

namespace Chikara\Actions;

use Chikara\Entities\AbilityChecker;
use InvalidArgumentException;

/**
 * One button or link rendered in a list header or on a row.
 *
 * The label and the URL are required and must not be empty. The icon is a Tabler name. The HTTP
 * method is only GET or DELETE. $ability is a named ability: null shows the action to anyone who
 * can see its container, and an empty string is rejected. blank() makes the link open a new tab. A
 * URL may contain the token __ID__, replaced with the row id when the action is rendered for a
 * row.
 */
class EntityAction
{
    private string $icon;

    private string $method;

    private bool $opensNewTab = false;

    /**
     * Store the action and normalize the icon and the HTTP method.
     *
     * @param  string  $label  Text shown on the action. Empty is rejected.
     * @param  string  $icon  Tabler icon name. A leading "ti" is stripped. An invalid name is rejected.
     * @param  string  $url  Destination. Empty is rejected. "__ID__" is replaced per row at render time.
     * @param  string  $method  "GET" or "DELETE", case-insensitive. Any other method is rejected. Defaults to GET.
     * @param  string|null  $ability  Named ability. Null means no extra ability. An empty string is rejected.
     * @return void
     */
    public function __construct(
        public string $label,
        string $icon,
        private string $url,
        string $method = 'GET',
        private ?string $ability = null,
    ) {
        if ($label === '') {
            throw new InvalidArgumentException('L\'etichetta dell\'azione è vuota.');
        }

        if ($url === '') {
            throw new InvalidArgumentException('L\'URL dell\'azione è vuoto.');
        }

        if ($this->ability === '') {
            throw new InvalidArgumentException('L\'ability è vuota.');
        }

        $this->icon = self::iconName($icon);
        $this->method = self::httpMethod($method);
    }

    /**
     * Build the standard create action.
     *
     * @param  string  $url  Destination of the create link.
     * @param  string|null  $ability  Named ability. Null means no extra ability.
     * @return self A GET action labelled with the create translation and the plus icon.
     */
    public static function create(string $url, ?string $ability = null): self
    {
        return new self(__('chikara::chikara.create'), 'plus', $url, 'GET', $ability);
    }

    /**
     * Build the standard detail action.
     *
     * @param  string  $url  Destination of the detail link.
     * @param  string|null  $ability  Named ability. Null means no extra ability.
     * @return self A GET action labelled with the show translation and the eye icon.
     */
    public static function show(string $url, ?string $ability = null): self
    {
        return new self(__('chikara::chikara.show'), 'eye', $url, 'GET', $ability);
    }

    /**
     * Build the standard edit action.
     *
     * @param  string  $url  Destination of the edit link.
     * @param  string|null  $ability  Named ability. Null means no extra ability.
     * @return self A GET action labelled with the edit translation and the pencil icon.
     */
    public static function edit(string $url, ?string $ability = null): self
    {
        return new self(__('chikara::chikara.edit'), 'pencil', $url, 'GET', $ability);
    }

    /**
     * Build the standard delete action.
     *
     * @param  string  $url  Destination of the delete request.
     * @param  string|null  $ability  Named ability. Null means no extra ability.
     * @return self A DELETE action labelled with the delete translation and the trash icon.
     */
    public static function delete(string $url, ?string $ability = null): self
    {
        return new self(__('chikara::chikara.delete'), 'trash', $url, 'DELETE', $ability);
    }

    /**
     * Normalize a Tabler icon name.
     *
     * @param  string  $name  Raw icon name. Leading "ti" tokens are removed and the rest is lowercased.
     * @return string The bare icon name, letters, digits, and single hyphens. Invalid input throws InvalidArgumentException.
     */
    public static function iconName(string $name): string
    {
        $name = strtolower(trim($name));
        $name = preg_replace('/^(?:ti[\s-]+)+/', '', $name) ?? '';

        if ($name === '' || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) !== 1) {
            throw new InvalidArgumentException('Nome di icona Tabler non valido.');
        }

        return $name;
    }

    /**
     * Open this action in a new browser tab.
     *
     * @return static This action, so the call can be chained.
     */
    public function blank(): static
    {
        $this->opensNewTab = true;

        return $this;
    }

    /**
     * Decide whether this action is shown.
     *
     * @param  AbilityChecker  $access  The named-ability check. A null ability on the action is allowed.
     * @return bool True when the action has no ability or $access allows it.
     */
    public function visible(AbilityChecker $access): bool
    {
        if ($this->ability === null) {
            return true;
        }

        return $access->allows($this->ability);
    }

    /**
     * Render this action as HTML.
     *
     * @param  string|null  $id  Row id substituted for "__ID__" in the URL. Null leaves the URL unchanged. Defaults to null.
     * @param  bool  $header  True when the action sits in the list header. Defaults to false.
     * @return string The rendered chikara::components.action view.
     */
    public function render(?string $id = null, bool $header = false): string
    {
        return view('chikara::components.action', [
            'label' => $this->label,
            'icon' => $this->icon,
            'url' => $this->urlFor($id),
            'method' => $this->method,
            'header' => $header,
            'target' => $this->opensNewTab ? '_blank' : null,
        ])->render();
    }

    /**
     * Resolve the URL for one row.
     *
     * @param  string|null  $id  Row id. When it is null, or the URL has no "__ID__" token, the stored URL is returned as-is.
     * @return string The URL, with "__ID__" replaced by the rawurlencoded id when both are present.
     */
    private function urlFor(?string $id): string
    {
        if ($id === null || ! str_contains($this->url, '__ID__')) {
            return $this->url;
        }

        return str_replace('__ID__', rawurlencode($id), $this->url);
    }

    /**
     * Accept only GET and DELETE.
     *
     * @param  string  $method  Method name, compared after uppercasing.
     * @return string "GET" or "DELETE". Any other value throws InvalidArgumentException.
     */
    private static function httpMethod(string $method): string
    {
        $method = strtoupper($method);

        if ($method !== 'GET' && $method !== 'DELETE') {
            throw new InvalidArgumentException('Il metodo dell\'azione non è GET o DELETE.');
        }

        return $method;
    }
}
