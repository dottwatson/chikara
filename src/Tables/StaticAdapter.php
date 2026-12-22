<?php

namespace Chikara\Tables;

use Chikara\Actions\Action;
use Chikara\Actions\ActionGroup;
use Chikara\Http\Lists\Context;
use Chikara\Support\TableLimit;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Renders every row of a list in one HTML table.
 *
 * There is no Ajax, no column filter, no export, and no pagination. availablePlugins() is empty.
 * availableSettings() lists actions: tail is the default, and head puts the Actions column first.
 * The query is capped by
 * TableLimit. Hidden columns are omitted. A cell with a render closure prints that result, and an
 * Htmlable result is marked raw so the view does not escape it. Other cells print the scalar
 * attribute or an empty string. Row actions use the same ActionGroup as DatatablesAdapter, and
 * they are included only when row actions are shown and at least one current row still has
 * something to show. The Actions column sits at the end unless the resolved actions setting is
 * head.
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
     * List the settings this table reads, with the values it accepts.
     *
     * actions places the Actions column. tail is the default, at the end of the displayed
     * columns. head puts it at the start. Any other value is ignored.
     *
     * @return array<string, array{default: string, values: list<string>}> Setting name, its default, and the accepted values.
     */
    public static function availableSettings(): array
    {
        return [
            'actions' => [
                'default' => 'tail',
                'values' => ['tail', 'head'],
            ],
        ];
    }

    /**
     * Build the static table payload.
     *
     * When row actions are hidden, show, edit, and destroy are treated as absent and neither
     * Index::rowActions() nor Adapter::rowActions() is called. Otherwise a fresh row group is
     * built for each record from those URLs, the bound index may change it, this adapter may
     * change it after that, and the Actions column is kept only when at least one current row
     * still has a visible item. Each row then carries the rendered group HTML.
     *
     * @param  Context  $context  Title and row URLs.
     * @return array<string, mixed> title, actions, actionsAtStart, columns, and rows. Each row has cells and the actions HTML. actionsAtStart is true when the resolved actions setting is head.
     */
    public function table(Context $context): array
    {
        $columns = array_values(array_filter(
            $this->displayColumns(),
            fn (array $column): bool => ($column['hidden'] ?? false) !== true,
        ));
        $models = $this->limitedQuery()->get();
        $showActions = $this->showsRowActions();
        $rows = [];
        $visible = false;

        foreach ($models as $model) {
            $html = '';

            if ($showActions) {
                $group = $this->rowGroup($context->showUrl, $context->editUrl, $context->destroyUrl, $model);

                if ($group->hasVisible()) {
                    $html = $this->withReturnField($group->render(
                        (string) $model->getKey(),
                        start: $this->actionsAtStart(),
                    ));
                    $visible = $visible || $html !== '';
                }
            }

            $rows[] = [
                'cells' => array_map(fn (array $column): array => $this->cell($model, $column), $columns),
                'actions' => $html,
            ];
        }

        if (! $visible) {
            foreach ($rows as $index => $row) {
                $rows[$index]['actions'] = '';
            }
        }

        return [
            'title' => $context->title,
            'actions' => $visible,
            'actionsAtStart' => $visible && $this->actionsAtStart(),
            'columns' => array_map(fn (array $column): array => [
                'name' => $column['name'],
                'label' => $column['label'],
            ], $columns),
            'rows' => $rows,
        ];
    }

    /**
     * Build the row actions for one record.
     *
     * Show, edit, and delete are added when their URLs are a non-empty string and an index is bound.
     * Each URL may contain __ID__, replaced per row when the row is rendered. The index then
     * receives the group through rowActions(), and this adapter receives it after that, so a
     * subclass can still change what the Index did. Hidden row actions do not call this method.
     * The current record is passed to those hooks.
     *
     * @param  string|null  $show  Detail URL, or null when show is absent.
     * @param  string|null  $edit  Edit URL, or null when edit is absent.
     * @param  string|null  $delete  Delete URL, or null when delete is absent.
     * @param  object  $row  Current record passed to the row-action hooks.
     * @return ActionGroup The row group for this record.
     */
    private function rowGroup(?string $show, ?string $edit, ?string $delete, object $row): ActionGroup
    {
        $group = new ActionGroup;
        $index = $this->index();

        if ($index !== null) {
            $items = [];

            if (is_string($show) && $show !== '') {
                $items[] = Action::show($show, null);
            }

            if (is_string($edit) && $edit !== '') {
                $items[] = Action::edit($edit, null);
            }

            if (is_string($delete) && $delete !== '') {
                $items[] = Action::delete($delete, null);
            }

            if ($items !== []) {
                $group->add(...$items);
            }
        }

        $this->applyRowActionHooks($group, $row);

        return $group;
    }

    /**
     * Keep the current page as the delete redirect target.
     *
     * Action delete forms do not carry a return URL. Static tables sit on embeds and Screen
     * pages, so each delete form posts the current URL and EntityDelete can redirect back here.
     *
     * @param  string  $html  Rendered row actions.
     * @return string The same HTML, with a hidden return field in every delete form.
     */
    private function withReturnField(string $html): string
    {
        if ($html === '' || ! str_contains($html, 'data-chikara-delete')) {
            return $html;
        }

        $field = '<input type="hidden" name="return" value="'.e(url()->current()).'">';

        return str_replace('</form>', $field.'</form>', $html);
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
}
