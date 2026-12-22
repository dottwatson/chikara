<?php

namespace Chikara;

use Chikara\Attachments\DraftStore;
use Chikara\Embed\Constraint;
use Chikara\Embed\Sign;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Entities\FormLayout;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Validator;

/**
 * Base of Index, Create, Edit, Delete, and Show. The constructor receives the EntityDefinition.
 *
 * Route names are chikara.{slug}.{action}, using the definition slug. find() applies
 * scopeRecords() and looks up the primary key. validateAttributes() collects rules only from
 * manageable attributes. fillValidated() rejects a scheme attribute that is not in the model
 * $fillable. The redirect after a save follows the return input only when that URL is on the same
 * host. layout() is null until a form overrides it. formView() is chikara::form.
 * getWith() returns the embed bag bound for this request. An unbound context returns an empty
 * Collection. App code reads the bag through getWith() and does not decrypt Sign or Constraint.
 */
abstract class EntityContext
{
    /** @var array<string, mixed> */
    private array $with = [];

    /**
     * Store the definition this operation belongs to.
     *
     * @param  EntityDefinition  $definition  Definition that supplies the model, the slug, and the record scope.
     * @return void
     */
    public function __construct(protected EntityDefinition $definition) {}

    /**
     * Return the embed bag bound to this context.
     *
     * @return Collection<string, mixed> The bag from with(). Empty when with() was never called or no bag was bound.
     */
    public function getWith(): Collection
    {
        return collect($this->with);
    }

    /**
     * Bind the embed bag used by getWith().
     *
     * Listing and Form call this before scheme() and rowActions(). persist(), remove(), and
     * archive() bind the bag from the request Sign. App code does not call this method.
     *
     * @param  array<string, mixed>  $bag  JSON-safe associative bag already accepted by the embed.
     */
    public function useWith(array $bag): void
    {
        $this->with = $bag;
    }

    /**
     * Bind the bag from the form Sign on the current request, when one is present.
     *
     * A missing Sign leaves the bag unchanged, so a Screen POST without a mark keeps an empty
     * Collection. A Sign for another definition is ignored here: authorization already rejected it.
     */
    protected function bindSignWith(): void
    {
        $sign = Sign::fromRequest();

        if ($sign instanceof Sign && $sign->definition === $this->definition()::class) {
            $this->useWith($sign->with);
        }
    }

    /**
     * Bind the bag from the listing token on the current request, when one is present.
     *
     * Screen DataTables rows and inline requests without a token leave the bag empty.
     */
    protected function bindListingWith(): void
    {
        if (! app()->bound('request')) {
            return;
        }

        $token = request()->query(Constraint::QUERY);

        if (! is_string($token) || $token === '') {
            $token = request()->input(Constraint::QUERY);
        }

        if (! is_string($token) || $token === '') {
            return;
        }

        $constraint = Constraint::decrypt($token);

        if ($constraint->definition === $this->definition()::class) {
            $this->useWith($constraint->with);
        }
    }

    /**
     * Return the definition this operation was built with.
     *
     * @return EntityDefinition The stored definition.
     */
    public function definition(): EntityDefinition
    {
        return $this->definition;
    }

    /**
     * Return the Eloquent class of the definition.
     *
     * @return class-string<Model> The model class name.
     */
    public function getModel(): string
    {
        return $this->definition->getModel();
    }

    /**
     * Build one named route of this entity.
     *
     * @param  string  $action  Route suffix, such as "index" or "store".
     * @return string chikara.{slug}.{action}.
     */
    protected function routeName(string $action): string
    {
        return 'chikara.'.$this->routeSlug().'.'.$action;
    }

    /**
     * Resolve one entity route when it is registered.
     *
     * @param  string  $action  Route suffix, such as "index" or "edit".
     * @param  array<string, mixed>  $parameters  Route parameters. Defaults to an empty array.
     * @return string|null The URL, or null when the route is not registered.
     */
    protected function registeredRoute(string $action, array $parameters = []): ?string
    {
        $name = $this->routeName($action);

        if (! Route::has($name)) {
            return null;
        }

        return route($name, $parameters);
    }

    /**
     * Read the return URL chosen by the form.
     *
     * after names return_index, return_stay, or return_create. A missing or empty choice falls
     * back to the return input used by delete. An empty result means the caller uses the index route.
     *
     * @param  Request  $request  Request that may carry after, return_{after}, and return.
     * @return string|null The chosen URL, or null when neither input is a non-empty string.
     */
    private function returnTarget(Request $request): ?string
    {
        $after = $request->input('after');

        if (is_string($after) && $after !== '') {
            $chosen = $request->input('return_'.$after);

            if (is_string($chosen) && $chosen !== '') {
                return $chosen;
            }
        }

        $posted = $request->input('return');

        return is_string($posted) && $posted !== '' ? $posted : null;
    }

    /**
     * Return the slug used in route names.
     *
     * @return string The definition slug.
     */
    protected function routeSlug(): string
    {
        return $this->definition->slug();
    }

    /**
     * Make an unsaved model instance.
     *
     * @return Model A new instance of the definition model.
     */
    protected function newModel(): Model
    {
        $class = $this->getModel();

        return new $class;
    }

    /**
     * Fill the model with validated attributes that the model accepts.
     *
     * @param  Model  $model  Row to fill.
     * @param  array<string, mixed>  $validated  Validated values keyed by attribute name.
     * @return void Throws MassAssignmentException when a key is not fillable on the model.
     */
    protected function fillValidated(Model $model, array $validated): void
    {
        $rejected = [];

        foreach (array_keys($validated) as $key) {
            if (! is_string($key) || $model->isFillable($key)) {
                continue;
            }

            $rejected[] = $key;
        }

        if ($rejected !== []) {
            throw new MassAssignmentException('Chikara: gli attributi ['.implode(', ', $rejected).'] sono nello scheme ma il modello non li accetta.');
        }

        $model->fill($validated);
    }

    /**
     * Load one row by primary key inside the definition scope.
     *
     * @param  string  $id  Primary key value.
     * @return Model The row. Throws the query's model-not-found exception when the scope excludes it.
     */
    protected function find(string $id): Model
    {
        $model = $this->newModel();
        $query = $model->newQuery();
        $this->definition->scopeRecords($query);

        return $query->where($model->getKeyName(), $id)->firstOrFail();
    }

    /**
     * Reject a return URL that is not on this host.
     *
     * @param  Request  $request  Request that may carry after and a return URL. An empty choice is ignored.
     * @return void Aborts 422 when the chosen URL is set and is not internal.
     */
    protected function guardReturn(Request $request): void
    {
        $target = $this->returnTarget($request);

        if ($target === null) {
            return;
        }

        abort_unless($this->isInternalReturn($request, $target), 422);
    }

    /**
     * Redirect to the return URL or back to the list.
     *
     * @param  Request  $request  Request that may carry after and return_* inputs, or a return input.
     * @param  string  $status  Flash message stored as status.
     * @param  Model|null  $model  Saved row. When present, __ID__ in the return URL is replaced with its key. Defaults to null.
     * @return RedirectResponse Redirect to the internal return URL, or to the index route. Aborts 422 when the return URL is not internal.
     */
    protected function redirectTo(Request $request, string $status, ?Model $model = null): RedirectResponse
    {
        $target = $this->returnTarget($request);

        if (is_string($target) && $target !== '') {
            if ($model instanceof Model) {
                $target = str_replace('__ID__', rawurlencode((string) $model->getKey()), $target);
            }

            abort_unless($this->isInternalReturn($request, $target), 422);

            return redirect()->to($target)->with('status', $status);
        }

        return redirect()->route($this->routeName('index'))->with('status', $status);
    }

    /**
     * Accept only a URL on the request host.
     *
     * @param  Request  $request  Request whose scheme and host are the allowed origin.
     * @param  string  $target  Candidate URL. A __ID__ token is replaced with 0 before the check.
     * @return bool True when the target is the origin or starts with the origin and a slash.
     */
    protected function isInternalReturn(Request $request, string $target): bool
    {
        $target = str_replace('__ID__', '0', $target);
        $origin = $request->getSchemeAndHttpHost();

        return $target === $origin || str_starts_with($target, $origin.'/');
    }

    /**
     * Return a custom form layout.
     *
     * @return FormLayout|null Null, so the form lays the fields out in scheme order. A subclass may return a layout.
     */
    public function layout(): ?FormLayout
    {
        return null;
    }

    /**
     * Return the layout after it has been tied to this definition.
     *
     * An attachment node whose class is not declared fails here.
     *
     * @return FormLayout|null The bound layout, or null when layout() is null.
     */
    protected function boundLayout(): ?FormLayout
    {
        $layout = $this->layout();

        if ($layout instanceof FormLayout) {
            $layout->bind($this->definition());
        }

        return $layout;
    }

    /**
     * Open a draft when this definition declares at least one attachment.
     *
     * The folder is not created. A definition with no slots returns null.
     *
     * @param  string  $operation  create or edit.
     * @param  Model|null  $model  Row being edited. Null on create.
     * @return string|null The draft id stored in the session, or null when there is nothing to attach.
     */
    protected function attachmentDraft(string $operation, ?Model $model = null): ?string
    {
        if ($this->definition()->attachmentTypes() === []) {
            return null;
        }

        return app(DraftStore::class)->open($this->definition(), $operation, $model);
    }

    /**
     * Return the Blade view that renders the form.
     *
     * @return string chikara::form.
     */
    protected function formView(): string
    {
        return 'chikara::form';
    }

    /**
     * Keep the attributes that belong on a form.
     *
     * @param  array<array-key, EntityBlueprintAttribute>  $attributes  Candidate attributes.
     * @return list<EntityBlueprintAttribute> Attributes whose onForm flag is true, reindexed.
     */
    protected function formAttributes(array $attributes): array
    {
        return array_values(array_filter(
            $attributes,
            fn (EntityBlueprintAttribute $attribute): bool => $attribute->onForm,
        ));
    }

    /**
     * Point each relation field at the panel relation route.
     *
     * @param  list<EntityBlueprintAttribute>  $attributes  Form attributes. Relation fields receive a url setting. The same list is returned.
     * @return list<EntityBlueprintAttribute> The same attributes, with relation URLs written onto their fields.
     */
    protected function withRelationUrls(array $attributes): array
    {
        foreach ($attributes as $attribute) {
            $field = $attribute->field();

            if (is_string($attribute->relatedModel)) {
                $field->setting('url', route('chikara.relations', [
                    'screen' => $this->routeSlug(),
                    'column' => $attribute->name,
                ]));
            }
        }

        return $attributes;
    }

    /**
     * Validate the request against the manageable attributes.
     *
     * @param  Request  $request  Submitted input.
     * @param  list<EntityBlueprintAttribute>  $attributes  Attributes whose rules are collected. Non-manageable attributes are skipped.
     * @param  Model|null  $record  Existing row, passed to attribute rules and to afterValidation(). Null builds a new model for the rules.
     * @return array<string, mixed> The validated input.
     */
    protected function validateAttributes(Request $request, array $attributes, ?Model $record = null): array
    {
        $model = $record ?? $this->newModel();
        $rules = [];
        $names = [];

        foreach ($attributes as $attribute) {
            if (! $attribute->manageable) {
                continue;
            }

            $rules[$attribute->name] = $attribute->rules($model);
            $names[$attribute->name] = $attribute->resolvedLabel();

            foreach ($attribute->itemRules() as $key => $itemRules) {
                $rules[$key] = $itemRules;
                $names[$key] = $attribute->resolvedLabel();
            }
        }

        $validator = validator($request->all(), $rules, $this->validationMessages(), $names);

        $validator->after(function (Validator $validator) use ($request, $record): void {
            $this->afterValidation($validator, $request, $record);
        });

        return $validator->validate();
    }

    /**
     * Custom validation messages. The default is none.
     *
     * @return array<string, string> Message map passed to the validator. Empty by default.
     */
    protected function validationMessages(): array
    {
        return [];
    }

    /**
     * Add checks after the attribute rules. The default does nothing.
     *
     * @param  Validator  $validator  Validator that is about to run. Failures are added to it.
     * @param  Request  $request  Submitted request.
     * @param  Model|null  $record  Existing row, or null on create.
     */
    protected function afterValidation(Validator $validator, Request $request, ?Model $record): void {}
}
