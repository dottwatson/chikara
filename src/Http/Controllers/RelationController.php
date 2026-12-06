<?php

namespace Chikara\Http\Controllers;

use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\EntityUpdate;
use Chikara\Http\Entities\Screen;
use Chikara\Http\Entities\Screens;
use Chikara\Support\Authorizes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RelationController
{
    public function __invoke(Request $request, string $screen, string $column): JsonResponse
    {
        $class = Screens::find($screen);

        abort_unless(is_string($class), 404);
        abort_unless($this->allows($class, 'create') || $this->allows($class, 'update'), 403);

        $definition = $class::definition();

        if ($definition === null || ! is_a($definition, EntityDefinition::class, true)) {
            abort(404);
        }

        $attribute = $this->searchableAttribute(new $definition, $column);

        abort_unless($attribute instanceof EntityBlueprintAttribute, 404);

        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            $term = '';
        }

        return response()->json($attribute->field()->relationMatches($term));
    }

    /**
     * @param  class-string<Screen>  $screen
     */
    private function allows(string $screen, string $operation): bool
    {
        $operations = $screen::operations();

        if ($operations !== null && ! in_array($operation, $operations, true)) {
            return false;
        }

        return Authorizes::can($screen::permission());
    }

    private function searchableAttribute(EntityDefinition $definition, string $column): ?EntityBlueprintAttribute
    {
        $namespace = substr($definition::class, 0, (int) strrpos($definition::class, '\\'));
        $schemes = [];

        if (is_subclass_of($namespace.'\\Create', EntityCreate::class)) {
            $schemes[] = $definition->getCreateDefinition()->scheme();
        }

        if (is_subclass_of($namespace.'\\Update', EntityUpdate::class)) {
            $schemes[] = $definition->getEditDefinition()->scheme();
        }

        foreach ($schemes as $attributes) {
            foreach ($attributes as $attribute) {
                if ($attribute->name === $column && is_string($attribute->relatedModel)) {
                    return $attribute;
                }
            }
        }

        return null;
    }
}
