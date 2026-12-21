<?php

namespace Chikara\Actions;

use Chikara\Support\Allowable;
use InvalidArgumentException;

/**
 * One button or link rendered in a list header or on a row.
 *
 * The constructor stores nothing. Each attribute is read by calling its method with no arguments
 * and written by calling it with a value; a write returns this action. The label and the icon may
 * each be empty. Render of a link or a delete button requires at least one of them, and it requires
 * a URL. The icon, when set, is a Tabler name. The HTTP method is only GET or DELETE, and
 * it starts as GET. $ability is a named ability: null shows the action to anyone who can see its
 * container, and an empty string is rejected. blank(true) makes the link open a new tab. outline(true)
 * draws a header button as btn-outline-secondary. A URL may contain the token __ID__, replaced with
 * the row id when the action is rendered for a row. name() is an optional key. The create, show, edit,
 * delete, cancel, and save factories set those names. Save is a submit control bound to a form id and
 * has no URL. An empty name is rejected.
 */
final class Action
{
    use Allowable;

    private string $label = '';

    private string $icon = '';

    private string $url = '';

    private string $method = 'GET';

    private ?string $ability = null;

    private bool $blank = false;

    private bool $outline = false;

    private bool $save = false;

    private string $formId = '';

    /** @var list<string> */
    private array $saveChoices = [];

    private ?string $name = null;

    /**
     * Read or write the text shown on the action.
     *
     * @param  string  $label  Text to store. Empty leaves the action without text. Omit the argument to read the stored text.
     * @return string|static The stored label when called with no arguments, or this action after a write.
     */
    public function label(string $label = ''): string|static
    {
        if (func_num_args() === 0) {
            return $this->label;
        }

        $this->label = $label;

        return $this;
    }

    /**
     * Read or write the Tabler icon name.
     *
     * @param  string  $icon  Raw icon name. Empty stores no icon. A leading "ti" is stripped. Any other invalid name is rejected. Omit the argument to read the stored name.
     * @return string|static The stored icon when called with no arguments, or this action after a write.
     */
    public function icon(string $icon = ''): string|static
    {
        if (func_num_args() === 0) {
            return $this->icon;
        }

        if ($icon === '') {
            $this->icon = '';

            return $this;
        }

        $this->icon = self::iconName($icon);

        return $this;
    }

    /**
     * Read or write the destination.
     *
     * @param  string  $url  Destination. Empty is rejected. "__ID__" is replaced per row at render time. Omit the argument to read the stored URL.
     * @return string|static The stored URL when called with no arguments, or this action after a write.
     */
    public function url(string $url = ''): string|static
    {
        if (func_num_args() === 0) {
            return $this->url;
        }

        if ($url === '') {
            throw new InvalidArgumentException('L\'URL dell\'azione è vuoto.');
        }

        $this->url = $url;

        return $this;
    }

    /**
     * Read or write the HTTP method.
     *
     * @param  string  $method  "GET" or "DELETE", case-insensitive. Any other method is rejected. Omit the argument to read the stored method, which starts as GET.
     * @return string|static The stored method when called with no arguments, or this action after a write.
     */
    public function method(string $method = ''): string|static
    {
        if (func_num_args() === 0) {
            return $this->method;
        }

        $this->method = self::httpMethod($method);

        return $this;
    }

    /**
     * Read or write the named ability.
     *
     * @param  string|null  $ability  Named ability. Null means no extra ability. An empty string is rejected. Omit the argument to read the stored ability.
     * @return string|static|null The stored ability when called with no arguments, or this action after a write.
     */
    public function ability(?string $ability = null): string|static|null
    {
        if (func_num_args() === 0) {
            return $this->ability;
        }

        if ($ability === '') {
            throw new InvalidArgumentException('L\'ability è vuota.');
        }

        $this->ability = $ability;

        return $this;
    }

    /**
     * Read or write whether the link opens a new tab.
     *
     * @param  bool  $blank  True opens a new tab. Omit the argument to read the stored flag, which starts as false.
     * @return bool|static The stored flag when called with no arguments, or this action after a write.
     */
    public function blank(bool $blank = false): bool|static
    {
        if (func_num_args() === 0) {
            return $this->blank;
        }

        $this->blank = $blank;

        return $this;
    }

    /**
     * Read or write whether a header button uses the secondary outline style.
     *
     * @param  bool  $outline  True draws btn-outline-secondary in the page heading. Omit the argument to read the stored flag, which starts as false.
     * @return bool|static The stored flag when called with no arguments, or this action after a write.
     */
    public function outline(bool $outline = false): bool|static
    {
        if (func_num_args() === 0) {
            return $this->outline;
        }

        $this->outline = $outline;

        return $this;
    }

    /**
     * Read or write the key that identifies this action in a group.
     *
     * @param  string|null  $name  Key used by ActionGroup::remove(). Null clears it. An empty string is rejected. Omit the argument to read the stored key, which starts as null.
     * @return string|static|null The stored key when called with no arguments, or this action after a write.
     */
    public function name(?string $name = null): string|static|null
    {
        if (func_num_args() === 0) {
            return $this->name;
        }

        if ($name === '') {
            throw new InvalidArgumentException('Il nome dell\'azione è vuoto.');
        }

        $this->name = $name;

        return $this;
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
        return (new self)
            ->name('create')
            ->label(__('chikara::chikara.create'))
            ->icon('plus')
            ->url($url)
            ->ability($ability);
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
        return (new self)
            ->name('show')
            ->label(__('chikara::chikara.show'))
            ->icon('eye')
            ->url($url)
            ->ability($ability);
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
        return (new self)
            ->name('edit')
            ->label(__('chikara::chikara.edit'))
            ->icon('pencil')
            ->url($url)
            ->ability($ability);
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
        return (new self)
            ->name('delete')
            ->label(__('chikara::chikara.delete'))
            ->icon('trash')
            ->url($url)
            ->method('DELETE')
            ->ability($ability);
    }

    /**
     * Build the standard cancel action.
     *
     * @param  string  $url  Destination of the cancel link.
     * @param  string|null  $ability  Named ability. Null means no extra ability.
     * @return self A GET action labelled with the cancel translation and the secondary outline style.
     */
    public static function cancel(string $url, ?string $ability = null): self
    {
        return (new self)
            ->name('cancel')
            ->label(__('chikara::chikara.cancel'))
            ->url($url)
            ->outline(true)
            ->ability($ability);
    }

    /**
     * Build the standard save action.
     *
     * @param  string  $formId  HTML id of the form the submit button targets. Empty is rejected.
     * @param  list<string>  $choices  After-save destinations among index, stay, and create. Unknown values are dropped. An empty result is rejected.
     * @return self A submit action named save, bound to that form.
     */
    public static function save(string $formId, array $choices): self
    {
        if ($formId === '') {
            throw new InvalidArgumentException('L\'id del form è vuoto.');
        }

        $kept = [];

        foreach ($choices as $choice) {
            if (in_array($choice, ['index', 'stay', 'create'], true) && ! in_array($choice, $kept, true)) {
                $kept[] = $choice;
            }
        }

        if ($kept === []) {
            throw new InvalidArgumentException('Le scelte di salvataggio sono vuote.');
        }

        $action = new self;
        $action->name('save');
        $action->label(__('chikara::chikara.save'));
        $action->save = true;
        $action->formId = $formId;
        $action->saveChoices = $kept;

        return $action;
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
     * Decide whether this action is shown.
     *
     * @return bool True when the action has no ability or allowUntil() accepts the named ability.
     */
    public function visible(): bool
    {
        return $this->allowUntil(permissions: $this->ability);
    }

    /**
     * Render this action as HTML.
     *
     * @param  string|null  $id  Row id substituted for "__ID__" in the URL. Null leaves the URL unchanged. Defaults to null.
     * @param  bool  $header  True when the action sits in the list header. Defaults to false.
     * @param  bool  $menu  True when the action is a dropdown entry instead of a button. Defaults to false.
     * @return string The rendered action view. Save returns chikara::form.save.
     */
    public function render(?string $id = null, bool $header = false, bool $menu = false): string
    {
        if ($this->save) {
            return view('chikara::form.save', [
                'formId' => $this->formId,
                'saveChoices' => $this->saveChoices,
            ])->render();
        }

        if ($this->label === '' && $this->icon === '') {
            throw new InvalidArgumentException('L\'azione non ha etichetta né icona.');
        }

        if ($this->url === '') {
            throw new InvalidArgumentException('L\'URL dell\'azione è vuoto.');
        }

        return view('chikara::components.action', [
            'label' => $this->label,
            'icon' => $this->icon,
            'url' => $this->urlFor($id),
            'method' => $this->method,
            'header' => $header,
            'menu' => $menu,
            'outline' => $this->outline,
            'target' => $this->blank ? '_blank' : null,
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
