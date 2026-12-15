<?php

namespace Chikara\Tables;

use Chikara\Http\Lists\Context;
use Chikara\Support\TableLimit;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Renders every row of a list in one HTML table.
 *
 * There is no Ajax, no column filter, no export, and no pagination. availablePlugins() and
 * availableSettings() are empty. The query is capped by
 * TableLimit. Hidden columns are omitted. A cell with a render closure prints that result, and an
 * Htmlable result is marked raw so the view does not escape it. Other cells print the scalar
 * attribute or an empty string. Row links are included only when row actions are shown.
 */
class StaticAdapter extends Adapter
{
    /**
     * Return the Blade view of this table.
     *
     * @return string chikara::tables.static.
     */
    public static function view(): string
    {
        return 'chikara::tables.static';
    }

    /**
     * List the plugins this table can turn on or off.
     *
     * @return array<string, bool> Empty. This table has no plugins.
     */
    public static function availablePlugins(): array
    {
        return [];
    }

    /**
     * List the settings this table reads.
     *
     * @return array<string, array{default: string, values: list<string>}> Empty. This table has no settings.
     */
    public static function availableSettings(): array
    {
        return [];
    }

    /**
     * Build the static table payload.
     *
     * @param  Context  $context  Title, create URL, header actions, and row URLs.
     * @return array<string, mixed> title, createUrl, headerActions, actions, columns, and rows. Each row has cells plus show, edit, and destroy URLs.
     */
    public function table(Context $context): array
    {
        $columns = array_values(array_filter(
            $this->displayColumns(),
            fn (array $column): bool => ($column['hidden'] ?? false) !== true,
        ));
        $actions = $this->showsRowActions();

        return [
            'title' => $context->title,
            'createUrl' => $context->createUrl,
            'headerActions' => $this->header($context),
            'actions' => $actions,
            'columns' => array_map(fn (array $column): array => [
                'name' => $column['name'],
                'label' => $column['label'],
            ], $columns),
            'rows' => $this->limitedQuery()->get()->map(function (Model $model) use ($columns, $context, $actions): array {
                return [
                    'cells' => array_map(fn (array $column): array => $this->cell($model, $column), $columns),
                    'showUrl' => $actions ? $this->url($context->showUrl, $model) : null,
                    'editUrl' => $actions ? $this->url($context->editUrl, $model) : null,
                    'destroyUrl' => $actions ? $this->url($context->destroyUrl, $model) : null,
                ];
            })->all(),
        ];
    }

    /**
     * Render one cell.
     *
     * @param  Model  $model  Row the cell belongs to.
     * @param  array<string, mixed>  $column  Column definition, including name and an optional render closure.
     * @return array{value: string, raw: bool} The text and whether the view may print it unescaped. raw is true only for an Htmlable render result.
     */
    private function cell(Model $model, array $column): array
    {
        $render = $column['render'] ?? null;

        if ($render instanceof Closure) {
            $value = $render($model);

            if ($value instanceof Htmlable) {
                return [
                    'value' => $value->toHtml(),
                    'raw' => true,
                ];
            }

            return [
                'value' => (string) $value,
                'raw' => false,
            ];
        }

        $value = $model->getAttribute($column['name']);

        return [
            'value' => is_scalar($value) ? (string) $value : '',
            'raw' => false,
        ];
    }

    /**
     * Return the list query with the page cap applied.
     *
     * @return Builder The query. An existing limit lower than the cap is kept. A missing limit or a higher one becomes the cap.
     */
    private function limitedQuery(): Builder
    {
        $query = $this->query();
        $cap = TableLimit::cap();
        $existing = $query->getQuery()->limit;

        $query->limit(is_int($existing) ? min($existing, $cap) : $cap);

        return $query;
    }

    /**
     * Substitute the row id into a URL template.
     *
     * @param  string|null  $url  URL that may contain __ID__. Null or an empty string stays null.
     * @param  Model  $model  Row whose key replaces __ID__.
     * @return string|null The URL, or null when there was none.
     */
    private function url(?string $url, Model $model): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        return str_replace('__ID__', rawurlencode((string) $model->getKey()), $url);
    }

    /**
     * Render the header actions.
     *
     * @param  Context  $context  Context whose headerActions are rendered as header buttons.
     * @return string The concatenated HTML. Empty when there are no header actions.
     */
    private function header(Context $context): string
    {
        $parts = [];

        foreach ($context->headerActions as $action) {
            $parts[] = $action->render(header: true);
        }

        return implode('', $parts);
    }
}
