<?php

namespace Chikara\Http\Controllers;

use Chikara\Embed\Allow;
use Chikara\Embed\Sign;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\EntityEdit;
use Chikara\Http\Entities\Screens;
use Chikara\Support\Allowable;
use Chikara\Support\OperationGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON lookup for a relation field on a create or edit form.
 *
 * The caller is the Screen named in the URL. The request is allowed when that Screen passes
 * canCreate() or canEdit(). The column must be a relation attribute on the Create or Edit scheme
 * of that Screen. The response is id, text, and optional html from the field matches. A search
 * shorter than two characters is treated as empty. This does not require list permission on the
 * related model.
 */
class RelationController
{
    use Allowable;

    /**
     * Return the relation matches for one form column.
     *
     * @param  Request  $request  The lookup request. The q query parameter is the search text.
     * @param  string  $screen  Screen slug. An unknown slug is 404.
     * @param  string  $column  Attribute name. A column that is not a relation on the create or edit scheme is 404.
     * @return JsonResponse A list of id, text, and html. 403 when the Screen may neither create nor edit.
     */
    public function __invoke(Request $request, string $screen, string $column): JsonResponse
    {
        $class = Screens::find($screen);

        abort_unless(is_string($class), 404);

        $gate = app(OperationGate::class);
        $allowed = $gate->allows($class, 'create') || $gate->allows($class, 'edit');
        $sign = Sign::fromRequest($request);

        if ($sign instanceof Sign) {
            $sign->assertScreen($class);
            $allowed = $allowed || (
                $sign->allow instanceof Allow
                && $this->allowDeclared($sign->allow->method->value, $sign->allow->permissions, $sign->allow->roles)
            );
        }

        abort_unless($allowed, 403);

        $definition = $class::definition();

        if ($definition === null || ! is_a($definition, EntityDefinition::class, true)) {
            abort(404);
        }

        $entity = app()->make($definition);
        $attribute = $this->searchableAttribute($entity, $column, $sign instanceof Sign ? $sign->with : []);

        abort_unless($attribute instanceof EntityBlueprintAttribute, 404);

        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            $term = '';
        }

        return response()->json(array_map(
            static fn (array $match): array => [
                'id' => $match['id'],
                'text' => $match['text'],
                'html' => $match['html'] ?? null,
            ],
            $attribute->field()->relationMatches($term),
        ));
    }

    /**
     * Find the relation attribute in the create or edit scheme.
     *
     * @param  EntityDefinition  $definition  Definition of the calling Screen.
     * @param  string  $column  Attribute name to find.
     * @param  array<string, mixed>  $bag  Bag from the form Sign, bound before scheme() is read.
     * @return EntityBlueprintAttribute|null The matching relation attribute, or null when neither scheme has it. A missing Create or Edit class is skipped.
     */
    private function searchableAttribute(EntityDefinition $definition, string $column, array $bag): ?EntityBlueprintAttribute
    {
        $namespace = substr($definition::class, 0, (int) strrpos($definition::class, '\\'));
        $schemes = [];

        if (is_subclass_of($namespace.'\\Create', EntityCreate::class)) {
            $create = $definition->getCreateDefinition();
            $create->useWith($bag);
            $schemes[] = $create->scheme();
        }

        if (is_subclass_of($namespace.'\\Edit', EntityEdit::class)) {
            $edit = $definition->getEditDefinition();
            $edit->useWith($bag);
            $schemes[] = $edit->scheme();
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
