<?php

namespace Chikara\Tables;

use Chikara\Http\Lists\Context;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Tutte le righe in una tabella HTML, senza Ajax, filtri, export o paginazione.
 */
class StaticAdapter extends Adapter
{
    public static function view(): string
    {
        return 'chikara::tables.static';
    }

    public function table(Context $context): array
    {
        $columns = array_values(array_filter(
            $this->entityList()->columns(),
            fn (array $column): bool => ($column['hidden'] ?? false) !== true,
        ));

        return [
            'title' => $context->title,
            'createUrl' => $context->createUrl,
            'headerActions' => $this->header($context),
            'columns' => array_map(fn (array $column): array => [
                'name' => $column['name'],
                'label' => $column['label'],
            ], $columns),
            'rows' => $this->query()->get()->map(function (Model $model) use ($columns, $context): array {
                return [
                    'cells' => array_map(fn (array $column): array => $this->cell($model, $column), $columns),
                    'showUrl' => $this->url($context->showUrl, $model),
                    'editUrl' => $this->url($context->editUrl, $model),
                    'destroyUrl' => $this->url($context->destroyUrl, $model),
                ];
            })->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $column
     * @return array{value: string, raw: bool}
     */
    private function cell(Model $model, array $column): array
    {
        $render = $column['render'] ?? null;

        if ($render instanceof Closure) {
            return [
                'value' => (string) $render($model),
                'raw' => true,
            ];
        }

        $value = $model->getAttribute($column['name']);

        return [
            'value' => is_scalar($value) ? (string) $value : '',
            'raw' => false,
        ];
    }

    private function url(?string $url, Model $model): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        return str_replace('__ID__', rawurlencode((string) $model->getKey()), $url);
    }

    private function header(Context $context): string
    {
        $parts = [];

        foreach ($context->headerActions as $action) {
            $parts[] = $action->render(header: true);
        }

        return implode('', $parts);
    }
}
