# Form

Create and edit use `Create` and `Edit`. Each operation’s `scheme()` chooses **which** definition attributes appear and **how**.

```php
<?php

namespace App\Entities\Article;

use Chikara\Entities\FormLayout;
use Chikara\EntityCreate;

class Create extends EntityCreate
{
    public function scheme(): array
    {
        $scheme = $this->definition()->scheme();

        $scheme->attribute('title');
        $scheme->attribute('slug');
        $scheme->attribute('category_id')->field('relation_search');
        $scheme->attribute('published');
        $scheme->attribute('published_on');
        $scheme->attribute('price');
        $scheme->attribute('tags')
            ->field('select')
            ->setting('choices', [
                'news' => 'News',
                'guide' => 'Guide',
            ])
            ->setting('multiple', true);

        return array_values(array_filter(
            $scheme->all(),
            fn ($attribute) => $attribute->onForm,
        ));
    }

    public function layout(): ?FormLayout
    {
        return FormLayout::build(
            FormLayout::row('title', 'slug'),
            FormLayout::row('category_id', 'published_on'),
            'published',
            'price',
            'tags',
        );
    }
}
```

`Edit` has the same shape. The Screen create and edit controllers build the page form with `Form::create(Definition::class)->forScreen()` or `Form::update(Definition::class, $id)->forScreen()`, assign `$actions = $this->createHeading($form)` or `$this->editHeading($form)`, and return `resources/views/{slug}/create.blade.php` or `edit.blade.php`. Those views print `$form` and `{!! $actions !!}`. The group already contains Cancel and Save. Save uses `id()` of the form. The embed renders `chikara::embed.screen-form`, which includes the form component. The form component also prints save and cancel under the fields. `buildForm($id)` still loads the record for embeds and for `persist()`.

## Field types

The view is `chikara::form.fields.{type}`. A new type is `field('stars')` plus the Blade `form/fields/stars.blade.php` (after publishing views, in `resources/views/vendor/chikara/form/fields/`).

| Type | Control |
| --- | --- |
| `text` | Text |
| `textarea` | Area. `setting('rows', 3)` sets the rows; without the key: 3 |
| `email` | Input `type=email` |
| `password` | Password input. Does not reprint the value |
| `number` | Number |
| `decimal` | Text with `inputmode=decimal` |
| `boolean` | Switch. Off sends `0`, on sends `1` |
| `date` | Text with a calendar. Sent value `Y-m-d` |
| `datetime` | Text with calendar and time. Sent value `Y-m-d\TH:i` |
| `file` | File. The form uses `multipart/form-data` when any field is `file` |
| `select` | Dropdown on `setting('choices')` |
| `search` | Select2 dropdown on the same choices, without Ajax |
| `check` | Radio or checkbox on `choices` |
| `relation_select` | Dropdown of related records |
| `relation_search` | Select2 with Ajax search |
| `relation_check` | Radio or checkbox of related records |

`field('select')` (or another type) **replaces** the field and **clears** `settings`. Set type and settings in the same place.

A `file` field is a plain upload on the record. Multi-file galleries belong to [Attachments](08-attachments.md).

## AttributeField

| Method | Effect |
| --- | --- |
| `label($text)` | Control label |
| `hint($text)` | Text under the field. `null`: no hint |
| `prefix($value)` / `suffix($value)` | Text or `Htmlable` addon. `null` or `''` removes it. Not printed on `boolean`, `check`, `relation_check` |
| `setting($key, $value)` | One setting. Empty key: error |
| `settings($array)` | Replaces every setting |
| `required($on = true)` | Empty forbidden |
| `allowEmpty($on = true)` | Empty allowed |
| `default($value)` | Initial value |
| `disabled($on = true)` | Control disabled |
| `attr($name, $value = true)` | HTML attribute |
| `attrs($array)` | Several attributes |

Without `required()` or `allowEmpty()`, empty is allowed when the attribute is `nullable` or has a default.

### Known settings

| Key | Where | Values |
| --- | --- | --- |
| `choices` | `select`, `search`, `check` | map `value => label`, non-empty, not a list |
| `multiple` | choices and relations | bool. `true` only on a `json` column. On `foreignId`: error |
| `cols` | `check`, `relation_check` | integer ≥ 1. Default `1` |
| `query` | relations | `fn (Builder $query): void` |
| `label` | relations | label column, when different from `Definition::$label` |
| `text` | relations | `fn (Model $row): string\|Htmlable` displayed text |
| `url` | `relation_search` | set by the form to the `chikara.relations` route |
| `rows` | `textarea` | number of rows |

```php
$scheme->attribute('category_id')
    ->field('relation_search')
    ->setting('label', 'name')
    ->setting('query', function ($query): void {
        $query->where('active', true);
    })
    ->setting('text', function ($category): string {
        return $category->name;
    });
```

The search route is `GET {prefix}/relations/{screen}/{column}` (`chikara.relations`). It needs `canCreate` **or** `canEdit` on the form’s screen. It does not need `list` on the related entity’s screen. An embed form mark can also authorize the lookup. A search shorter than two characters is treated as empty. An empty term returns at most 10 matches; a non-empty term returns at most 25.

Related records also pass through the related definition’s `scopeRecords()`.

### HTML attributes

`attr()` accepts a string, a number, `true` (boolean attribute), `null`, or `false` (removes the attribute).

Reserved, always rejected: `name`, `id`, `value`, `type`, `checked`. Change the type with `field()`, not with `attr('type', ...)`.

Booleans allowed only as `true`, `false`, or `null`: `required`, `disabled`, `readonly`, `multiple`, `hidden`, `autofocus`, `checked`, `selected`.

`class` is appended to the view classes. `group_class` and `label_class` go on the group and the label, not on the control.

`attr('required', false)` removes the asterisk and the HTML attribute. Server rules from the scheme **stay**. Use `allowEmpty()` when the server must accept an empty value.

## Layout

`layout()` is optional. `null`: fields stack in `scheme()` order.

| Method | Effect |
| --- | --- |
| `FormLayout::build(...$children)` | Root. Return it from `layout()` |
| `tabs(...$tabs)` | Only `tab` nodes. Any other argument: error |
| `tab($title, ...$children)` | Tab. Empty title: error |
| `col(...$children)` | Stacks the children |
| `row(...$children)` | Each argument is a column. Below `lg` the columns stack |
| `section($title, ...$children)` | Title and children |
| `html($content)` | Trusted markup, printed raw. String, `HtmlString`, or `Closure` on the model |
| `alert($type, $content)` | Types: `info`, `warning`, `danger`, `success` |
| `attachment($class)` | Attachment slot declared in `Definition::attachments()` |

In a vertical container:

- a string is a full-width field (attribute name, case-sensitive);
- an array of strings is a row of side-by-side fields;
- a node nests.

Unknown or repeated name: the first occurrence wins. Attributes not named land at the end, one per row.

An attachment node whose class is not declared on the definition fails when the layout is bound.

```php
return FormLayout::build(
    FormLayout::alert('info', 'The slug is generated from the title if you leave it empty.'),
    FormLayout::tabs(
        FormLayout::tab('Content', 'title', 'slug', FormLayout::row('category_id', 'published')),
        FormLayout::tab('Publishing', 'published_on', 'price', 'tags'),
    ),
    FormLayout::attachment(CoverAttachment::class),
);
```

The Show page does **not** use this layout for fields. Show may still declare `layout()` to choose which attachment boards appear. See [Detail and delete](07-detail-and-delete.md).

## Validation

`persist()` validates only the `manageable` attributes of the operation `scheme()`.

Automatic rules:

- column type (string and `max`, integer, decimal, boolean, date, JSON array);
- `nullable` or `required` according to presence and overrides;
- `unique` when declared;
- `Rule::in` when `choices` is set;
- `exists` when a related model is set;
- with `multiple`, an `array` rule and constraints on `field.*`.

Add rules with `validate()` on the definition or on the attribute in the operation `scheme()`:

```php
$scheme->attribute('title')->validate('min:3', 'max:180');
```

Custom messages and cross-field checks:

```php
protected function validationMessages(): array
{
    return [
        'title.min' => 'The title is too short.',
    ];
}

protected function afterValidation($validator, $request, $record): void
{
    if ($request->input('published') && ! $request->input('published_on')) {
        $validator->errors()->add('published_on', 'Enter the publication date.');
    }
}
```

Message names use the attribute label.

## Save and redirect

The Save button remembers the last choice in the browser (`chikara-save-after`).

| Item | `after` field | Destination |
| --- | --- | --- |
| Save and back | `index` | List |
| Save and continue | `stay` | Edit of the saved record |
| Save and new | `create` | Create form |

“Stay” and “new” appear only when the `edit` and `create` routes exist. Cancel returns to the list.

The return URL must be on the same host. An off-host URL is 422. After create, `__ID__` in the stay URL is replaced with the new key.

After save, the `status` flash shows the confirmation message. With no valid return URL, the redirect goes to the list.

An embed fragment save does not use this redirect. See [Embeds](09-embeds.md).

## Hooks

On Create and Edit, inside the transaction:

```php
protected function beforeSave($model, array $attributes, $request): array
{
    // You may remove or add keys. Return the array to save.
    $attributes['slug'] = $attributes['slug'] ?: str($attributes['title'])->slug();

    return $attributes;
}

protected function afterSave($model, array $attributes, $request): void
{
    // Effects after save(). An exception rolls the transaction back.
}
```

Order: `beforeSave` → `$fillable` check and `fill` → `save` → `afterSave` → attachment promotion (form save only, not inline).

An empty string on an inline attribute write is stored as `null` before validation.

## Form view

Default `formView()`: `chikara::form`. Override it only when you need another Blade.

Login, password, and account use `<x-chikara::form.input>` (`name`, `label`, `type` default `text`, `value`, `required`). Entity forms include the `form/fields` views.

## Scenarios

### Generate the slug when the operator leaves it empty

```php
protected function beforeSave($model, array $attributes, $request): array
{
    if (($attributes['slug'] ?? '') === '') {
        $attributes['slug'] = str($attributes['title'])->slug()->toString();
    }

    return $attributes;
}
```

Keep `slug` `manageable` so the hook can write it. If the operator must never edit it, set `manageable(false)` and assign the slug in `beforeSave` from the title only.

### Searchable category, active records only

```php
$scheme->attribute('category_id')
    ->field('relation_search')
    ->setting('label', 'name')
    ->setting('query', fn ($query) => $query->where('active', true));
```

The user needs create or edit on Article. Category does not need a list permission.

### Status as a dropdown, not a free text

```php
$scheme->attribute('status')
    ->field('select')
    ->setting('choices', [
        'draft' => 'Draft',
        'published' => 'Published',
    ]);
```

Call `setting('choices', ...)` **after** `field('select')`. Changing the type clears settings.

### Two-column publishing block

```php
return FormLayout::build(
    FormLayout::section('Identity', 'title', 'slug'),
    FormLayout::row('category_id', 'published'),
    FormLayout::section('Publishing', 'published_on', 'price'),
    'body',
);
```

### Require a date only when published

Use `afterValidation()` as in the validation section. The scheme can keep `published_on` nullable; the cross-field check adds the error.

### Read-only SKU on edit

On the definition: `->manageable(false)`. On Edit, you may still include the attribute so the operator sees it. Save will not write it.

## QA

**The relation field is a text box.**  
`belongsTo()` is missing, or the related model has no registered definition. Alternatively set `field('relation_select')` after `belongsTo()`.

**Select2 does not search.**  
The type must be `search` or `relation_search`. For a relation you need `belongsTo()`, and the form sets the URL.

**`multiple` throws.**  
Use a `json` column. A `foreignId` cannot be multiple.

**Save: MassAssignmentException.**  
Add the attribute to `$fillable`.

**The layout ignores a field.**  
The name must match the attribute, not the label. Fields not named land at the end.

**After Save I always return to the list.**  
The browser has no choice yet, or the `edit` route does not exist and “continue” is unavailable.

**`field('select')` lost its choices.**  
Changing the type clears settings. Call `setting('choices', ...)` after `field()`.

**Relation search returns nothing for one letter.**  
The endpoint treats a term shorter than two characters as empty and returns the default short list, not a one-letter match.
