<?php

namespace Chikara\Entities;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final readonly class Resolved
{
    /**
     * @param  array<string, list<string|object>>  $rules
     * @param  array<string, string>  $casts
     * @param  list<ListColumn>  $listColumns
     * @param  list<FormField>  $createForm
     * @param  list<FormField>  $updateForm
     * @param  list<ResolvedFilter>  $filters
     * @param  list<string>  $show
     * @param  list<string>  $apiRead
     * @param  list<string>  $apiCreate
     * @param  list<string>  $apiUpdate
     * @param  list<RelationLink>  $belongsTo
     * @param  list<RelationLink>  $hasMany
     * @param  class-string<Model>  $model
     * @param  list<string>  $with
     * @param  Closure(Builder): void  $constrain
     */
    public function __construct(
        public string $table,
        public string $singular,
        public string $plural,
        public array $rules,
        public array $casts,
        public array $listColumns,
        public array $createForm,
        public array $updateForm,
        public array $filters,
        public array $show,
        public array $apiRead,
        public array $apiCreate,
        public array $apiUpdate,
        public array $belongsTo,
        public array $hasMany,
        public Operations $operations,
        public string $model,
        public array $with,
        public Closure $constrain,
    ) {}

    public function listQuery(): Builder
    {
        $model = $this->model;
        $query = $model::query();

        if ($this->with !== []) {
            $query->with($this->with);
        }

        ($this->constrain)($query);

        return $query;
    }
}
