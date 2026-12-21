# Detail and delete

## Detail

`Show` extends `Chikara\EntityShow`. It declares which attributes to show.

The generated stub returns the create scheme:

```php
<?php

namespace App\Entities\Article;

use Chikara\EntityShow;

class Show extends EntityShow
{
    public function scheme(): array
    {
        return $this->definition()->getCreateDefinition()->scheme();
    }
}
```

You can also list attributes yourself, for example every form field plus `id`:

```php
public function scheme(): array
{
    $scheme = $this->definition()->scheme();

    return array_values(array_filter(
        $scheme->all(),
        fn ($attribute) => $attribute->onForm || $attribute->name === 'id',
    ));
}
```

`fields()` builds read-only fields (`Chikara\Form\Field`). Override it only when the presentation must differ from the scheme.

| Method | Default | When to override |
| --- | --- | --- |
| `scheme()` | required | Always |
| `fields()` | disabled fields from the scheme | Custom presentation |
| `layout()` | `null` | Choose which attachment boards appear, and in which order |
| `boards($model)` | boards from the layout, or every slot when `layout()` is `null` | Custom board list |

The Screen show controller builds `$show` with `Form::show(Definition::class, $id)->forScreen()`, assigns `$actions = $this->showHeading($id)`, and returns `resources/views/{slug}/show.blade.php`. That group already contains Edit when the route and `canEdit` exist. The view prints `$show`, `{!! $actions !!}`, and the back link. The embed prints label and value, then the attachment boards. Field layout (`FormLayout` rows, tabs, sections) is not used for the values.

`fields()` keeps only attributes with `onForm`. An `id` with `form(false)` does not appear unless you override `fields()`.

| Value | What you see |
| --- | --- |
| boolean on (`true`, `1`, `'1'`, `'on'`, `'true'`) | Yes |
| other boolean value | No |
| `null` or empty string | empty |
| date field | `Y-m-d` when the value has that shape |
| `DateTimeInterface` on a date field | `Y-m-d` |
| `DateTimeInterface` on another type | `Y-m-d H:i:s` |
| select with options set on the field | option label |
| select without options, and relations | stored value (key or id), without resolving the label |
| array or object | empty |

Datetime fields that stay as the default `datetime` type are **not** rewritten by the list locale formatter. Override `fields()` if you need a formatted datetime or a resolved relation name.

If the user may edit, the Edit link appears. Permission: `canShow` to open, `canEdit` for the link.

### Resolved labels on the detail page

```php
use Chikara\Form\Field;

public function fields(): array
{
    return [
        Field::select('status', 'Status', [
            'draft' => 'Draft',
            'published' => 'Published',
        ])->disabled(),
        (new Field('category_id', 'Category'))->disabled(),
    ];
}
```

`Field::select()` resolves the stored key through `display()`. For a relation, override `fields()` and supply the text yourself, or accept the stored id.

`Field` factories: `select()`, `date()`, `decimal()`, `boolean()`. Methods: `required()`, `hint()`, `disabled()`, `display()`, `isOn()`.

## Attachments on the detail page

`boards($model)` builds read-only boards. No draft is opened.

- `layout()` is `null`: every slot declared in `attachments()` is shown.
- `layout()` returns a `FormLayout` that contains `attachment()` nodes: those slots, in layout order.
- `layout()` returns a `FormLayout` with **no** attachment nodes: **no** boards. There is no fallback to every slot.

```php
use App\Entities\Article\CoverAttachment;
use Chikara\Entities\FormLayout;

public function layout(): ?FormLayout
{
    return FormLayout::build(
        FormLayout::attachment(CoverAttachment::class),
    );
}
```

On Show, field names in the layout are ignored for the value list. Only attachment nodes matter.

## Delete

`Delete` extends `Chikara\EntityDelete`.

| Method | Effect |
| --- | --- |
| `remove($request, $id)` | Permanent delete. Uses `forceDelete()` when it exists, otherwise `delete()`. |
| `archive($request, $id)` | Archive. 404 when the model does not use `SoftDeletes`. |
| `beforeDelete($model, $permanent)` | Before the delete, inside the transaction. `$permanent` is true on `remove()`. |
| `afterDelete($model, $permanent)` | After. An exception rolls the transaction back. |

```php
<?php

namespace App\Entities\Article;

use Chikara\EntityDelete;
use Illuminate\Database\Eloquent\Model;

class Delete extends EntityDelete
{
    protected function beforeDelete(Model $model, bool $permanent): void
    {
        if (! $permanent && $model->published) {
            abort(422, 'Archive a draft only, or unpublish first.');
        }
    }

    protected function afterDelete(Model $model, bool $permanent): void
    {
        // Related cleanup. Stays in the same transaction.
    }
}
```

The package does not emit its own delete events. Eloquent observers on the model stay those of the application.

After delete, the `status` flash shows the confirmation message. The redirect uses `return` when it is present and on the same host; otherwise it goes to the **list** (`chikara.{slug}.index`). An off-host return URL is 422.

An embed fragment delete returns JSON or refreshed HTML instead of this redirect. See [Embeds](09-embeds.md).

## Permissions

| Action | Check |
| --- | --- |
| Open the detail page | `canShow` → `{slug}_entity_show` |
| Permanent delete | `canDelete` → `{slug}_entity_delete` |
| Archive | `canSoftDelete` → `{slug}_entity_soft_delete` |

The Delete button in the list follows `canSoftDelete` when archive is available, otherwise `canDelete`. There is no single resource permission.

## Attachments on delete

When a model is deleted, the package handles linked attachments. Slot `deleting()` hooks run before the attachment row is removed. See [Attachments](08-attachments.md).

## Scenarios

### Detail page that shows the category name

Override `fields()` and build a text field whose value you resolve from the loaded model, or eager-load the relation in a custom Show controller. The default page prints the stored `category_id`.

### Show cover images, hide the technical sheet

Declare both slots on the definition. On `Show::layout()`, name only `CoverAttachment`. The technical-sheet board stays off the detail page. Create and Edit still show every slot unless their own layout places them.

### Block archive of a published article

Use `beforeDelete()` as in the example above. `$permanent` is false on archive and true on hard delete, so you can allow a hard delete that archive would refuse, or the reverse.

### Delete from a modal embed

`Form::delete(Definition::class, $id)->refresh('#article-list')` posts to permanent delete, not archive. After success the list selector is refreshed. See [Embeds](09-embeds.md).

## QA

**The detail page is 404.**  
The record is outside `scopeRecords()`, soft-deleted, the id is not numeric, or the Show operation / `Show` class is missing from the directory.

**Delete in the list archives instead of deleting.**  
The model uses `SoftDeletes` and the user has `canSoftDelete`. Permanent delete needs the `delete` permission and an action that calls `remove()`.

**`archive()` returns 404.**  
The `SoftDeletes` trait is missing. The `deleted_at` column alone is not enough.

**The detail page shows the category id, not the name.**  
That is the default: the page prints the stored value. For resolved text, override `fields()` and set `display()` or a custom field list.

**`afterDelete` fails and the record stays.**  
The hook is in the same transaction. Fix the exception, or move the effect out if it must survive an error.

**Show has a layout and the attachments disappeared.**  
A layout with no `attachment()` nodes shows no boards. Add the nodes, or return `null` from `layout()` to show every declared slot.

**After delete I expected the previous page and landed on the list.**  
Without a same-host `return` value, delete redirects to the index route.
