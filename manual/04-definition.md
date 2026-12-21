# Definition

`Definition` describes the data. It does not contain permissions or page titles.

```php
<?php

namespace App\Entities\Article;

use App\Models\Article;
use App\Models\Category;
use Chikara\Entities\EntityBlueprint;
use Chikara\EntityDefinition;
use Illuminate\Database\Eloquent\Builder;

class Definition extends EntityDefinition
{
    public static ?string $model = Article::class;

    // Column used as the text in relation fields.
    public static ?string $label = 'title';

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;

        $scheme->id();
        $scheme->string('title', 180)->label('Title')->validate('min:3');
        $scheme->string('slug', 180)->label('Slug')->unique();
        $scheme->foreignId('category_id')
            ->label('Category')
            ->belongsTo('category', Category::class);
        $scheme->boolean('published')->label('Published')->default(false);
        $scheme->date('published_on')->label('Date')->nullable();
        $scheme->decimal('price', 10, 2)->label('Price')->nullable();
        $scheme->json('tags')->label('Tags')->nullable();
        $scheme->timestamps();

        return $scheme;
    }

    public function scopeRecords(Builder $query): void
    {
        // Example: only articles of the current tenant.
        // $query->where('account_id', auth()->id());
    }
}
```

## Definition methods

| Method | Default | When to override |
| --- | --- | --- |
| `scheme()` | required | Always: declare the attributes |
| `scopeRecords($query)` | no constraint | Limit records in the list and by id |
| `attachments()` | `[]` | Declare attachment slots |
| `slug()` | asked of the Screen | Definition without a Screen (embed) |
| `labelColumn()` | reads `$label` | Almost never: set `$label` |
| `isSoftDelete()` | true only with the `SoftDeletes` trait | Do not override: add the trait to the model |

`$label` is required when a relation field must show text and the field does not set `setting('label', ...)`.

Lookup helpers:

| Method | Effect |
| --- | --- |
| `EntityDefinition::findForModel($model)` | Registered definition, or `null` |
| `EntityDefinition::forModel($model)` | Registered definition, or an error |
| `table()` | Table name of the model |
| `attachmentTypes()` | Validated list of attachment classes |

A definition is registered when a Screen in the directory exposes it.

## Blueprint

Each method adds an attribute and returns it, so you can chain.

| Method | Notes |
| --- | --- |
| `id($column = 'id')` | Key. Not on the form and not `manageable`. |
| `string($column, $length = null)` | Default length `255`. Below `1`: error. |
| `integer($column, $autoIncrement = false, $unsigned = false)` | |
| `foreignId($column)` | Integer. With `belongsTo()` and a registered model the default field is `relation_select`. |
| `decimal($column, $total = 8, $places = 2)` | `total` ≥ 1; `places` from `0` to `total`. |
| `boolean($column)` | |
| `date($column)` | |
| `dateTime($column, $precision = null)` | |
| `json($column)` | Not `listable`. Used for multiple values. |
| `timestamps($precision = null)` | `created_at` and `updated_at`, off the form, not `manageable`. |
| `softDeletes($column = 'deleted_at', $precision = null)` | Nullable, off the list and the form, not `manageable`. |
| `has($column)` | `true` if the attribute is declared. |
| `attribute($column)` | Returns the attribute. Unknown name: error. |
| `all()` | Map of name → attribute, in declaration order. |

An empty or repeated name throws.

## Attribute

| Method | Effect |
| --- | --- |
| `nullable($value = true)` | Allows `null` |
| `default($value)` | Default value; the field may stay empty on create |
| `unsigned($value = true)` | Schema metadata |
| `index($name = null)` | Schema metadata. `index(false)` clears it |
| `unique($name = null)` | Adds the `unique` rule in validation; on update it ignores the current record. `unique(false)` clears it |
| `comment($text)` | Schema metadata |
| `listable($on = true)` | Appears among candidate list columns |
| `form($on = true)` | Appears among candidate form fields |
| `api($on = true)` | Flag stored on the attribute. The package list, form, and show flows do not read it. The application may. |
| `manageable($on = true)` | Enters validation and save. `false`: the form does not write it |
| `label($text)` | Label in list, form, filters, and validation messages. Empty label: error |
| `field($type = null)` | Control type. Without an argument it materializes the default of the column type |
| `validate(...$rules)` | Extra Laravel rules. Type rules stay. Nested rule arrays are accepted one level deep |
| `belongsTo($relation, $relatedModel)` | Only on `foreignId` or `json` |
| `resolvedLabel()` | `label()` if set, otherwise the column name |

### Default visibility

| Attribute | listable | form | manageable |
| --- | --- | --- | --- |
| `id()` | yes | no | no |
| ordinary types | yes | yes | yes |
| `json()` | no | yes | yes |
| `timestamps()` | yes | no | no |
| `softDeletes()` | no | no | no |

To drop a column from the list: `->listable(false)`. To show it in the list but not on the form: `->form(false)`. For a read-only field on the form: `->manageable(false)` (it is not validated and not saved). `disabled(true)` on the field still shows a control; `manageable(false)` is the save-side lock.

### Default filter type

| Column type | Filter |
| --- | --- |
| string | `text` |
| integer, decimal | `number` |
| boolean | `boolean` |
| date, datetime | `date` |
| foreign id | `relation` |
| id, json | none |

### Default form control

| Column type | Field |
| --- | --- |
| boolean | `boolean` |
| date | `date` |
| datetime | `datetime` |
| decimal | `decimal` |
| integer | `number` |
| foreign id with a model | `relation_select` |
| foreign id without a model | `text` |
| others | `text` |

The table schema does **not** choose `select`, `textarea`, or `relation_search` by itself. Set the type in `Create::scheme()` and `Edit::scheme()`. See [Form](06-form.md).

## Relations

```php
$scheme->foreignId('category_id')
    ->label('Category')
    ->belongsTo('category', Category::class);
```

Validation adds `exists` on the related model. Soft-deleted records of the related model are excluded.

To show text, the field uses `setting('label', 'column_name')` when present. Otherwise it uses `$label` of the definition registered for the related model. That definition enters the registry only when a Screen in the directory exposes it. Without a definition and without `setting('label')`, the field throws.

The related definition’s `scopeRecords()` also applies to the lookup query.

Multiple values: `json` column, `belongsTo()`, `setting('multiple', true)`. A `foreignId` holds a single id.

## Scope

```php
public function scopeRecords(Builder $query): void
{
    $query->where('published', true);
}
```

The scope applies to the list, to `find()` of edit/detail/delete/inline, to embeds, and to relation-field queries. A constraint that applies only to the list belongs in `Index::query()`.

## Soft deletes

Two conditions, both required:

1. a `deleted_at` column (declare it with `softDeletes()`);
2. the `SoftDeletes` trait on the model.

The column alone does **not** turn archiving on. `isSoftDelete()` is true only when the model uses the trait. `chikara:doctor` reports models that have `deleted_at` and no trait.

With soft deletes on, the Delete button in the list points at archive when the user has `canSoftDelete`. Permanent delete stays on `canDelete`.

## Linked operations

| Method | Expected class |
| --- | --- |
| `getIndexDefinition()` | `{Namespace}\Index` extending `EntityIndex` |
| `getCreateDefinition()` | `Create` extending `EntityCreate` |
| `getEditDefinition()` | `Edit` extending `EntityEdit` |
| `getShowDefinition()` | `Show` extending `EntityShow` |
| `getDeleteDefinition()` | `Delete` extending `EntityDelete` |

These methods return an **instance**, not a class name. A missing class, or a class that does not extend the right type, is an explicit error.

## Scenarios

### Unique slug that may stay the same on edit

```php
$scheme->string('slug', 180)->label('Slug')->unique();
```

On create, the value must be unique. On update, the current record is ignored, provided Edit loaded that record and the id is numeric.

### Tenant scope on every operation

```php
public function scopeRecords(Builder $query): void
{
    $query->where('account_id', auth()->user()->account_id);
}
```

A guessed id that belongs to another tenant is 404, not 403. A filter that should apply only to the list goes in `Index::query()`.

### Read-only computed column

```php
$scheme->string('sku', 40)
    ->label('SKU')
    ->form(true)
    ->manageable(false);
```

The form can show the value. Save does not write it. Add it to `$fillable` only if some other code path mass-assigns it.

### Multiple tags stored as JSON

```php
$scheme->json('tag_ids')->label('Tags')->nullable()
    ->belongsTo('tags', Tag::class);
```

On the form:

```php
$scheme->attribute('tag_ids')
    ->field('relation_search')
    ->setting('multiple', true)
    ->setting('label', 'name');
```

`multiple` on a `foreignId` is an error. Use `json`.

### Archive instead of hard delete

1. Column `deleted_at` and the `SoftDeletes` trait.
2. `$scheme->softDeletes();` in the definition.
3. Delete operation on.
4. Permissions `delete` and `soft_delete`.

## QA

**“does not name the label column”.**  
Set `Definition::$label`, or `setting('label', '...')` on the relation field.

**The form saves but the value does not change.**  
The attribute is not in `$fillable`, or it is `manageable(false)`, or it is not in the Create/Edit `scheme()`.

**The list does not show a column.**  
The attribute is `listable(false)`, or `Index::scheme()` does not include it, or `Index::order()` does not name it and the column is not among the remaining listable ones.

**`unique()` fails on update of the same record.**  
It must receive the current model. That happens when update validation does not load the record: check that the Edit operation exists and that the id is numeric.

**Soft delete does not archive.**  
The `SoftDeletes` trait is missing. `softDeletes()` in the blueprint alone is not enough.

**A record exists in the database but the detail page is 404.**  
`scopeRecords()` excludes it, or it is soft-deleted, or `{id}` is not the primary key.
