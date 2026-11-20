<?php

namespace Chikara\Actions;

use Chikara\Entities\AbilityChecker;
use InvalidArgumentException;

class EntityAction
{
    private string $icon;

    private string $method;

    private bool $opensNewTab = false;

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

    public static function create(string $url, ?string $ability = null): self
    {
        return new self(__('chikara::chikara.create'), 'plus', $url, 'GET', $ability);
    }

    public static function show(string $url, ?string $ability = null): self
    {
        return new self(__('chikara::chikara.show'), 'eye', $url, 'GET', $ability);
    }

    public static function edit(string $url, ?string $ability = null): self
    {
        return new self(__('chikara::chikara.edit'), 'pencil', $url, 'GET', $ability);
    }

    public static function delete(string $url, ?string $ability = null): self
    {
        return new self(__('chikara::chikara.delete'), 'trash', $url, 'DELETE', $ability);
    }

    public static function iconName(string $name): string
    {
        $name = strtolower(trim($name));
        $name = preg_replace('/^(?:ti[\s-]+)+/', '', $name) ?? '';

        if ($name === '' || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) !== 1) {
            throw new InvalidArgumentException('Nome di icona Tabler non valido.');
        }

        return $name;
    }

    public function blank(): static
    {
        $this->opensNewTab = true;

        return $this;
    }

    public function deletes(): bool
    {
        return $this->method === 'DELETE';
    }

    public function visible(AbilityChecker $access): bool
    {
        if ($this->ability === null) {
            return true;
        }

        return $access->allows($this->ability);
    }

    public function render(?string $id = null, bool $header = false): string
    {
        return $this->renderUsing($id, $header, false);
    }

    public function renderMenu(?string $id = null): string
    {
        return $this->renderUsing($id, false, true);
    }

    private function renderUsing(?string $id, bool $header, bool $menu): string
    {
        return view('chikara::components.action', [
            'label' => $this->label,
            'icon' => $this->icon,
            'url' => $this->urlFor($id),
            'method' => $this->method,
            'header' => $header,
            'menu' => $menu,
            'target' => $this->opensNewTab ? '_blank' : null,
        ])->render();
    }

    private function urlFor(?string $id): string
    {
        if ($id === null || ! str_contains($this->url, '__ID__')) {
            return $this->url;
        }

        return str_replace('__ID__', rawurlencode($id), $this->url);
    }

    private static function httpMethod(string $method): string
    {
        $method = strtoupper($method);

        if ($method !== 'GET' && $method !== 'DELETE') {
            throw new InvalidArgumentException('Il metodo dell\'azione non è GET o DELETE.');
        }

        return $method;
    }
}
