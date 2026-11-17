<?php

namespace Chikara;

use Chikara\Resource\AbilityChecker;
use Chikara\Resource\Crud;
use Chikara\Resource\Data;
use Chikara\Resource\FieldPermissions;
use Chikara\Resource\Filters;
use Chikara\Resource\Form;
use Chikara\Resource\Listing;
use Chikara\Resource\Relations;
use Chikara\Resource\Resolved;
use Chikara\Resource\Resolver;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

abstract class Resource
{
    protected string $singular;

    protected string $plural;

    /**
     * @return class-string<Model>
     */
    abstract public static function model(): string;

    abstract public function data(Data $data): void;

    public function table(): string
    {
        $model = static::model();

        if (! is_a($model, Model::class, true)) {
            throw new InvalidArgumentException('model() deve restituire una classe Eloquent.');
        }

        return (new $model)->getTable();
    }

    public function list(Listing $list): void {}

    public function listFilters(Filters $filters): void {}

    public function form(Form $form): void {}

    public function fieldPermissions(FieldPermissions $permissions): void {}

    public function relations(Relations $relations): void {}

    public function crud(Crud $crud): void {}

    public function resolve(AbilityChecker $access): Resolved
    {
        if ($this->singular === '' || $this->plural === '') {
            throw new InvalidArgumentException('Il nome singolare e plurale della risorsa non possono essere vuoti.');
        }

        $data = new Data;
        $this->data($data);

        $form = new Form($data);
        $this->form($form);

        $listing = new Listing($data);
        $this->list($listing);

        $filters = new Filters($data);
        $this->listFilters($filters);

        $permissions = new FieldPermissions($data);
        $this->fieldPermissions($permissions);

        $relations = new Relations($data);
        $this->relations($relations);

        $crud = new Crud;
        $this->crud($crud);

        return (new Resolver)->resolve(
            $this->table(),
            $this->singular,
            $this->plural,
            $data,
            $listing,
            $filters,
            $form,
            $relations,
            $crud,
            $access,
        );
    }
}
