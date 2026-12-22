# Build forms, detail pages, and delete flows

Create and Edit choose fields from the [resource definition](resources.md#describe-the-data); Show presents values and Delete handles removal. Use [Permissions](permissions.md) to control who can open or submit each operation.

## Choose and arrange form fields

### Select a form control

Inside `Create::scheme()` or `Edit::scheme()`, use the definition's attributes and return the form fields:

```php
public function scheme(): array
{
    $scheme = $this->definition()->scheme();
    $scheme->attribute('status')->field('select')->setting('choices', [
        'draft' => 'Draft',
        'published' => 'Published',
    ]);

    return array_values(array_filter(
        $scheme->all(),
        fn ($attribute) => $attribute->onForm,
    ));
}
```

Changing the field type replaces the control and clears its settings; set the type before its settings. Generated Screen forms use `chikara::embed.screen-form` and include the form view. The heading has Cancel and Save, with Save tied to the form id; the form component also renders those controls under the fields. `buildForm($id)` still loads the record for embeds and persistence.

### Controls and settings

| Control | Behavior |
| --- | --- |
| `text`, `email`, `password` | Text input, email input, password input (does not reprint the value) |
| `textarea` | Text area; `rows` defaults to 3 |
| `number`, `decimal` | Number input, or text input with `inputmode=decimal` |
| `boolean` | Switch; sends `0` or `1` |
| `date`, `datetime` | Calendar, optionally with time; sends `Y-m-d` or `Y-m-d\TH:i` |
| `file` | Plain record upload; the form switches to `multipart/form-data`. For galleries, use [Attachments](attachments.md). |
| `select`, `search`, `check` | Dropdown, Select2 without Ajax, or radio/checkbox |
| `relation_select`, `relation_search`, `relation_check` | Related-record dropdown, Ajax Select2, or radio/checkbox |

Default fields follow the blueprint: boolean → `boolean`, date → `date`, datetime → `datetime`, decimal → `decimal`, integer → `number`, foreign id with a related model → `relation_select`, and other types → `text`. The schema does not select `select`, `textarea`, or `relation_search` for you.

| `AttributeField` method | Input or default | Effect |
| --- | --- | --- |
| `label($text)`, `hint($text)` | Text; `null` removes hint | Label and help text |
| `prefix($value)`, `suffix($value)` | Text or `Htmlable`; `null` or `''` removes it | Addons; not rendered for `boolean`, `check`, or `relation_check` |
| `setting($key, $value)`, `settings($array)` | Non-empty key, or array | Set one entry or replace all entries |
| `required($on = true)`, `allowEmpty($on = true)` | bool | Require or allow an empty value; without either, nullable attributes or attributes with defaults may be empty |
| `default($value)` | Initial field value | Sets the initial value |
| `disabled($on = true)` | bool | Disables the control; use `manageable(false)` to exclude it from validation and save |
| `attr($name, $value = true)`, `attrs($array)` | HTML attributes | Set one or many; `false` or `null` removes one |

| Setting | Where | Type / default / requirement |
| --- | --- | --- |
| `choices` | `select`, `search`, `check` | Non-empty map of `value => label`, not a list |
| `multiple` | Choices and relations | bool; `true` requires JSON, not `foreignId` |
| `cols` | `check`, `relation_check` | Integer ≥ 1; default `1` |
| `rows` | `textarea` | Row count; default `3` |
| `query`, `label`, `text`, `url` | Relations | See [Relation search](#relation-search) |

`attr()` accepts strings, numbers, booleans, or `null`. Reserved: `name`, `id`, `value`, `type`, `checked`. `required`, `disabled`, `readonly`, `multiple`, `hidden`, `autofocus`, and `selected` accept only `true`, `false`, or `null`. `class` appends to control classes; `group_class` and `label_class` target the group and label.

> **Caution:** `checked` is always reserved and is rejected before the boolean-attribute check. Removing the HTML `required` attribute does not remove server validation. Use `allowEmpty()` when the server must accept empty input.

### Relation search

```php
$scheme->attribute('category_id')
    ->field('relation_search')
    ->setting('label', 'name')
    ->setting('query', function ($query): void {
        $query->where('active', true);
    });
```

| Setting | Type | Default / effect |
| --- | --- | --- |
| `label` | Column name | Overrides the related definition's `$label` |
| `query` | `fn (Builder $query): void` | Adds a lookup constraint |
| `text` | `fn (Model $row): string\|Htmlable` | Custom text for each result |
| `url` | URL | Set by the form for `chikara.relations` |

The field needs a `belongsTo()` declaration. The endpoint requires create or edit on the form's screen, or a matching embed mark whose declaration the user passes; it does not require list access to the related resource. It looks for the relation in Create first, then Edit. Set the search text in the `q` query parameter; results are JSON objects with `id`, `text`, and `html` (nullable). Related scope still applies. Terms shorter than two characters are treated as empty: at most 10 matches for an empty term, 25 for a non-empty term.

For several tags, declare `tag_ids` as JSON with `belongsTo('tags', Tag::class)` in the blueprint. In the operation scheme, set:

```php
$scheme->attribute('tag_ids')
    ->field('relation_search')
    ->setting('multiple', true)
    ->setting('label', 'name');
```

The field then accepts several related ids. The same setting on a `foreignId` throws.

### Layout

```php
return FormLayout::build(
    FormLayout::tabs(
        FormLayout::tab('Content', FormLayout::row('title', 'slug')),
        FormLayout::tab('Publishing', 'published_on', 'price'),
    ),
    FormLayout::attachment(CoverAttachment::class),
);
```

With `Chikara\Entities\FormLayout` imported and the slot declared on the definition, return this from `layout()`. A `null` layout stacks the fields in scheme order. Field name strings are case-sensitive; an array of names groups them into a row. Repeated names keep their first placement; remaining fields appear at the end.

| Node | Input | Effect or limit |
| --- | --- | --- |
| `build(...$children)`, `col(...$children)`, `row(...$children)` | Field names or nodes | Root, vertical stack, and columns that stack below `lg` |
| `tabs(...$tabs)`, `tab($title, ...$children)` | Only tab nodes; non-empty title | Tabbed layout |
| `section($title, ...$children)` | Title and children | Titled section |
| `html($content)` | Trusted string, `HtmlString`, or closure on the model | Prints trusted content without escaping |
| `alert($type, $content)` | `info`, `warning`, `danger`, `success` | Alert |
| `attachment($class)` | Declared slot | Undeclared slot throws when bound |

## Validate and save

### Rules and cross-field checks

`persist()` validates manageable fields in the operation scheme. Automatic rules cover column type and length, nullable/required, declared uniqueness, choices (`Rule::in`), related records (`exists`), and arrays plus `field.*` for multiple values. On update, uniqueness ignores the currently loaded record.

```php
$scheme->attribute('title')->validate('min:3', 'max:180');
```

```php
protected function validationMessages(): array
{
    return ['title.min' => 'The title is too short.'];
}

protected function afterValidation(Validator $validator, Request $request, ?Model $record): void
{
    if ($request->input('published') && ! $request->input('published_on')) {
        $validator->errors()->add('published_on', 'Enter the publication date.');
    }
}
```

Import `Illuminate\Validation\Validator`, `Illuminate\Http\Request`, and `Illuminate\Database\Eloquent\Model`. The attribute label is used in messages. In the example, the date may stay nullable in the blueprint; publishing without a date adds an error. This is operation validation, not a requirement for using a Laravel Form Request in an application controller.

### Persistence hooks and redirects

```php
protected function beforeSave(Model $model, array $attributes, Request $request): array
{
    if (($attributes['slug'] ?? '') === '') {
        $attributes['slug'] = str($attributes['title'])->slug()->toString();
    }

    return $attributes;
}
```

With `Model` and `Request` imported as above, this hook generates a slug when the input is omitted, `null`, or an empty string. The slug must be allowed to pass validation empty for this to happen. The transaction runs `beforeSave()` → fillable check and fill → save → `afterSave()` → attachment promotion on a full form save. An exception in a hook rolls back the transaction. Chikara explicitly converts an empty string to `null` on the single-attribute write; full form saves validate `$request->all()` as delivered by Laravel middleware, then pass the validated result to the hook.

| Hook or field | Input | Result |
| --- | --- | --- |
| `beforeSave(Model $model, array $attributes, Request $request): array` | Model, attributes, request | Returns the attributes to save; may add or remove keys |
| `afterSave(Model $model, array $attributes, Request $request): void` | Model, attributes, request | Runs after `save()`; no effect by default |
| `after=index` | Save and back | List |
| `after=stay` | Save and continue | Edit, only when that route exists; `__ID__` is substituted on create |
| `after=create` | Save and new | Create, only when that route exists |

The browser stores the last choice in `chikara-save-after`. Cancel goes to the list. Save reads `return_{after}` with a fallback to `return`, and redirects to the list if no target is supplied. A non-empty target must be absolute and use the request's origin (scheme, host, and port); rejected targets return 422 before saving. Save flashes `status`. [Fragment submits](embeds.md#submit-and-refresh-a-fragment) return a different response.

> **Note:** To generate a slug without accepting operator input, omit it from the managed scheme or set `manageable(false)` and assign it from the title in `beforeSave()`. Values added in `beforeSave()` are not revalidated by the operation, and still need to be fillable.

## Show a record

```php
public function scheme(): array
{
    return $this->definition()->getCreateDefinition()->scheme();
}
```

This is the generated `EntityShow` scheme. `fields()` normally returns disabled `Chikara\Form\Field` values for `onForm` attributes; adding `id` to the scheme alone does not display it if `form(false)` remains. `canShow` protects the page, while the Edit link needs the route and `canEdit`.

| Value | Default display |
| --- | --- |
| Boolean `true`, `1`, `'1'`, `'on'`, or `'true'` | Yes; other boolean values show No |
| `null`, empty string, array, object | Empty, apart from the documented date-object handling |
| Date or `DateTimeInterface` on a date field | `Y-m-d` |
| `DateTimeInterface` on other types | `Y-m-d H:i:s` |
| Select with options | Option label |
| Select without options or relation | Stored key or id |

Override `fields()` to resolve values yourself, for example return `Field::select('status', 'Status', $choices)->disabled()` for a labelled status. Field factories include `select()`, `date()`, `decimal()`, `boolean()`; methods include `required()`, `hint()`, `disabled()`, `display()`, and `isOn()`. The list locale formatter does not rewrite the default detail datetime.

Show ignores field layout. `boards($model)` reads `layout()` only for attachment nodes: `null` shows every slot; a layout shows only its attachment nodes, in order; a layout with none shows no boards. Boards are read-only and open no draft.

## Delete or archive

Enable the Delete operation. To make archive available, use the Eloquent `SoftDeletes` trait and a deletion timestamp column (normally `deleted_at`, represented by `$scheme->softDeletes()` in the definition). The route also needs the directory's `soft_deletes` flag and a delete controller with `softDelete()`. The scaffolder detects `deleted_at` when generating the model and controller; for hand-written controllers, refresh the directory after adding the method.

```php
protected function beforeDelete(Model $model, bool $permanent): void
{
    if (! $permanent && $model->published) {
        abort(422, 'Archive a draft only, or unpublish first.');
    }
}
```

In an `EntityDelete` subclass with `Illuminate\Database\Eloquent\Model` imported, this example refuses to archive a published article.

| Method | Required inputs | Behavior |
| --- | --- | --- |
| `remove($request, $id)` | Request, numeric record id | Permanent delete; uses `forceDelete()` if present, otherwise `delete()` |
| `archive($request, $id)` | Request, numeric record id | Archives using `SoftDeletes`; otherwise 404 |
| `beforeDelete($model, $permanent)`, `afterDelete($model, $permanent)` | Model, bool (`true` on `remove`) | Hooks in the transaction; an exception rolls back |

List Delete prefers archive when it is registered and `canSoftDelete` passes; permanent delete needs `canDelete`. Normal deletion flashes `status` and uses a same-origin `return`, otherwise the list; a supplied target on a different origin is rejected with 422. An embed delete always calls permanent removal and can send JSON or refreshed HTML. Chikara emits no separate package delete event. Its Eloquent listeners leave attachment rows, files, metadata, and references untouched on archive. Permanent deletion of a registered parent calls each slot's `deleting()` hook before deleting its attachment rows and defers file removal until commit. See [attachment deletion behavior](attachments.md#deletion-and-metadata-references).
