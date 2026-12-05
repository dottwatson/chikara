<?php

namespace Chikara;

use Chikara\Entities\Crud;
use Chikara\Entities\Data;
use Chikara\Entities\Definition;
use Chikara\Entities\Filters;
use Chikara\Entities\Form;
use Chikara\Entities\FormOperation;
use Chikara\Entities\Listing;
use Chikara\Entities\Relations;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Esporta una lista già costruita da Index, senza passare da list(), listFilters() e listQuery().
 */
final class IndexResource extends Entity
{
    public function __construct(
        private string $modelName,
        string $singular,
        string $plural,
    ) {
        $this->singular = $singular;
        $this->plural = $plural;
    }

    public static function model(): string
    {
        throw new InvalidArgumentException('IndexResource legge il modello dal costruttore.');
    }

    public function modelClass(): string
    {
        return $this->modelName;
    }

    public function data(Data $data): void {}

    /**
     * @param  Closure(Builder): void  $listQuery
     * @return array<string, mixed>
     */
    public function export(Data $data, Listing $listing, Filters $filters, Closure $listQuery): array
    {
        $form = new Form(FormOperation::Create, '/', 'POST', []);
        $relations = new Relations($data);
        $crud = new Crud;

        return [
            'model' => $this->modelClass(),
            'singular' => $this->singular,
            'plural' => $this->plural,
            'attributes' => $this->attributeArrays($data),
            'list' => $this->listArray(new Definition($data, $listing, $filters, $form, $relations, $crud)),
            'filters' => $this->filterArrays($filters),
            'form' => [],
            'relations' => [],
            'crud' => [
                'list' => null,
                'read' => null,
                'create' => null,
                'update' => null,
                'delete' => null,
                'export' => null,
            ],
            'listQuery' => $listQuery,
        ];
    }
}
