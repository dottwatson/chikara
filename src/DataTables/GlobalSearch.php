<?php

namespace Chikara\DataTables;

use Chikara\Support\LikePattern;
use Chikara\Support\SchemaInspector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Apply the global search as an escaped LIKE.
 *
 * The keyword is request input search.value. Empty input or an empty column list does nothing.
 * With datatables.search.multi_term, each whitespace-separated word must match. Words are combined
 * with AND, and columns inside one word with OR. A collation ending in _ci is already case-
 * insensitive, so LOWER is not applied again. Otherwise LOWER is used when
 * datatables.search.case_insensitive is on. starts_with uses a prefix pattern. When smart search
 * is off, the comparison is equality instead of LIKE.
 */
final class GlobalSearch
{
    /**
     * Keep the schema reader used to detect case-insensitive collations.
     *
     * @param  SchemaInspector  $schema  Reads the column collation.
     * @return void
     */
    public function __construct(private SchemaInspector $schema) {}

    /**
     * Add the global search constraints to the query.
     *
     * @param  Builder  $query  List query.
     * @param  list<string>  $columns  Column names that participate. An empty list skips the search.
     */
    public function apply(Builder $query, array $columns): void
    {
        $keyword = trim((string) request()->input('search.value', ''));

        if ($keyword === '' || $columns === []) {
            return;
        }

        $terms = (bool) config('datatables.search.multi_term', true)
            ? (preg_split('/\s+/u', $keyword, -1, PREG_SPLIT_NO_EMPTY) ?: [])
            : [$keyword];

        foreach ($terms as $term) {
            $query->where(function (Builder $group) use ($columns, $term): void {
                foreach (array_values($columns) as $index => $name) {
                    $this->like($group, $name, $term, $index === 0 ? 'and' : 'or');
                }
            });
        }
    }

    /**
     * Add one column comparison for one search term.
     *
     * @param  Builder  $query  Group the comparison is added to.
     * @param  string  $column  Column name, qualified through the model.
     * @param  string  $term  One search term. It is lowercased only when this column is folded.
     * @param  string  $boolean  "and" for the first column of a term, "or" for the rest.
     */
    private function like(Builder $query, string $column, string $term, string $boolean): void
    {
        $model = $query->getModel();
        $qualified = $model->qualifyColumn($column);
        $wrapped = $query->getQuery()->getGrammar()->wrap($qualified);
        $fold = $this->folds($model, $column);
        $bound = $fold ? mb_strtolower($term, 'UTF-8') : $term;

        if ((bool) config('datatables.search.starts_with', false)) {
            $pattern = LikePattern::likePattern($bound, 'starts');
        } elseif (! (bool) config('datatables.search.smart', true)) {
            $query->where($qualified, '=', $bound, $boolean);

            return;
        } else {
            $pattern = LikePattern::likePattern($bound, 'contains');
        }

        $expression = ($fold ? 'lower('.$wrapped.')' : $wrapped).' like ?';
        $query->whereRaw($expression, [$pattern], $boolean);
    }

    /**
     * Decide whether this column needs an explicit lowercase comparison.
     *
     * @param  Model  $model  Model that owns the column.
     * @param  string  $column  Column name.
     * @return bool False when the collation ends in _ci. Otherwise the datatables.search.case_insensitive flag.
     */
    private function folds(Model $model, string $column): bool
    {
        $collation = $this->schema->collation($model, $column);

        if (is_string($collation) && str_ends_with(strtolower($collation), '_ci')) {
            return false;
        }

        return (bool) config('datatables.search.case_insensitive');
    }
}
