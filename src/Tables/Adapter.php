<?php

namespace Chikara\Tables;

use Chikara\Entities\AbilityChecker;
use Chikara\Entity;
use Chikara\EntityContext;
use Chikara\EntityDefinition;
use Chikara\EntityList;
use Chikara\Http\Lists\Context;
use Chikara\Http\Lists\Engine;
use Chikara\Support\Authorizes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Motore della lista. Le colonne arrivano dall'Index oppure da un entity().
 */
abstract class Adapter implements Engine
{
    private ?EntityList $entityList = null;

    private ?EntityContext $boundIndex = null;

    /**
     * @param  class-string<self>  $class
     */
    public static function open(EntityDefinition $definition, string $class): self
    {
        $adapter = new $class;

        if (! $adapter instanceof self) {
            throw new InvalidArgumentException($class.' deve estendere '.self::class.'.');
        }

        $adapter->forIndex($definition->getIndexDefinition());

        return $adapter;
    }

    /**
     * Lista dell'entità: scheme, order, filters e query stanno sull'Index.
     */
    public function forIndex(EntityContext $index): void
    {
        $this->boundIndex = $index;
        $this->entityList = null;
    }

    public function query(): Builder
    {
        return $this->entityList()->query();
    }

    /**
     * Vista della tabella, inclusa da x-chikara.table.
     */
    abstract public static function view(): string;

    abstract public function table(Context $context): array;

    public function page(Context $context): View
    {
        return view('chikara::entity.index', [
            ...$this->table($context),
            'adapter' => static::class,
        ]);
    }

    protected function entity(): ?Entity
    {
        return null;
    }

    protected function index(): ?EntityContext
    {
        return $this->boundIndex;
    }

    protected function entityList(): EntityList
    {
        if ($this->entityList !== null) {
            return $this->entityList;
        }

        $index = $this->index();

        if ($index !== null) {
            $this->entityList = EntityList::fromIndex($index, $this->access());

            return $this->entityList;
        }

        $resource = $this->entity();

        if ($resource === null) {
            throw new InvalidArgumentException('Manca entity().');
        }

        $this->entityList = EntityList::from($resource, $this->access());

        return $this->entityList;
    }

    protected function access(): AbilityChecker
    {
        return new class implements AbilityChecker
        {
            public function allows(?string $ability): bool
            {
                return Authorizes::can($ability);
            }
        };
    }
}
