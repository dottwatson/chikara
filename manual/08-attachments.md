# Attachments

An attachment is a file hung on a record, in a **slot**. The slot is an application class that extends `Chikara\EntityAttachment`.

The package migration (`entity_attachments`, `entity_attachment_refs`) is required.

Use a slot when a record owns one or more files with optional metadata, order, and a gallery or grid. Use a form `file` field when the record stores a single uploaded path as a normal attribute.

## Declare the slot

```php
<?php

namespace App\Entities\Article;

use App\Models\Article;
use Chikara\Attachments\AttachmentOutcome;
use Chikara\Attachments\AttachmentScheme;
use Chikara\EntityAttachment;

class CoverAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return Article::class;
    }

    public function name(): string
    {
        return 'cover';
    }

    public function mime(): array
    {
        return ['image/jpeg', 'image/png', 'image/webp'];
    }

    public function view(): string
    {
        return 'gallery';
    }

    public function max(): ?int
    {
        return 1;
    }

    public function maxBytes(): ?int
    {
        return 2 * 1024 * 1024;
    }

    public function scheme(AttachmentScheme $scheme): void
    {
        $scheme->string('caption', 120)->label('Caption')->nullable();
        $scheme->boolean('featured')->label('Featured');
    }

    public function process(string $path): AttachmentOutcome
    {
        // keep() keeps the assembled file. reject() discards it and shows the message.
        return AttachmentOutcome::keep();
    }
}
```

On the definition:

```php
public function attachments(): array
{
    return [CoverAttachment::class];
}
```

`entity()` must match the definition model. `mime()` cannot be empty. `name()` cannot be empty. `attachmentTypes()` validates the list.

## Slot options

| Method | Default | Values and effect |
| --- | --- | --- |
| `view()` | `grid` | `gallery` or `grid`. Any other value: error |
| `switchable()` | `false` | `true`: the operator may switch gallery and grid. The choice is not stored on the server |
| `columns()` | `4` | Gallery cards per row. Integer ≥ 1. Grid ignores this number |
| `max()` | `null` | Maximum files not marked removed. `null`: no ceiling |
| `maxBytes()` | `null` | Ceiling in bytes for one file. Integer ≥ 1, or `null` |
| `chunkBytes()` | `null` | Upload piece in bytes. `null`: `config('chikara.attachments.chunk')` |
| `chunk()` | resolved size | Effective piece after PHP `upload_max_filesize` and `post_max_size` |
| `disk()` | config or `public` | Disk of the permanent file |
| `sortable()` | `true` | Reorder in the page. UI flag |
| `deletable()` | `true` | Remove in the page. UI flag |
| `uploadable()` | `true` | Upload in the page. UI flag |
| `editable()` | `true` | Edit metadata in the page. UI flag |
| `itemView()` | `chikara::attachments.item` | Blade of one card or row |
| `scheme($scheme)` | empty | Extra metadata |
| `process($path)` | `keep()` | Accept, transform, or reject the assembled file |
| `stored($row)` | no effect | After a new file is promoted |
| `deleting($row)` | no effect | Before the permanent row is deleted. The file on disk is still removed |

The four UI flags (`sortable`, `deletable`, `uploadable`, `editable`) hide controls. They are **not** server authorization. The server checks the create/edit gate (or a matching embed mark), draft ownership, mime, size, and `process()`.

The Ajax draft lives on the `local` disk. The permanent file goes to the disk of `disk()`.

`process()` receives the assembled path. If you rewrite the file, write it back to that path. After `process()`, the mime is checked again. A transform that changes the type can still be rejected.

`AttachmentOutcome::keep()` accepts the file. `AttachmentOutcome::reject($message)` discards it and returns `$message` to the operator.

## Metadata

`AttachmentScheme` accepts:

| Method | Notes |
| --- | --- |
| `string($name, $length = null)` | Default length 255 |
| `boolean($name)` | |
| `belongsTo($name, $relatedModel)` | Returns `SchemeRelation`. `onDelete()` is required |

On `SchemeRelation`:

| Method | Values |
| --- | --- |
| `nullable($value = true)` | Optional relation |
| `onDelete($action)` | `restrict` or `nullify`. `nullify` only when the field is nullable |
| `label($text)` | Caption. `onDelete()` returns the attribute, so you can chain |

Date, number, file, decimal, and json are **not** allowed in metadata.

Types allowed when the scheme is finished: string `text`, string `select` (with `choices`), boolean `boolean`, relation `relation_select` or `relation_search`. Any other type throws.

```php
public function scheme(AttachmentScheme $scheme): void
{
    $scheme->string('kind', 40)
        ->label('Kind')
        ->field('select')
        ->setting('choices', [
            'hero' => 'Hero',
            'thumb' => 'Thumbnail',
        ]);

    $scheme->belongsTo('photographer_id', Photographer::class)
        ->nullable()
        ->onDelete('nullify')
        ->label('Photographer');
}
```

## Form and detail

Without a layout node, the form still opens the draft when the definition declares slots. The draft folder is created on the first Ajax gesture, not when the form opens. The hidden field is `attachment_draft`.

To place the slot:

```php
use App\Entities\Article\CoverAttachment;
use Chikara\Entities\FormLayout;

public function layout(): ?FormLayout
{
    return FormLayout::build(
        'title',
        'slug',
        FormLayout::attachment(CoverAttachment::class),
    );
}
```

The slot must be in `Definition::attachments()`.

On create, files stay in the draft until the record is saved. On edit, the draft starts from files that are already permanent. Saving one cell inline does **not** promote attachments.

On the detail page, `Show::boards($model)` shows the boards. See [Detail and delete](07-detail-and-delete.md) for the layout rules.

Images get an automatic PNG thumbnail. The board payload includes preview URLs.

## Routes

Under the panel prefix, authenticated:

| Name | Method and path | Use |
| --- | --- | --- |
| `chikara.attachments.upload` | `POST attachments/{draft}` | Upload a piece or a file |
| `chikara.attachments.order` | `PUT attachments/{draft}/order` | Reorder |
| `chikara.attachments.meta` | `PATCH attachments/{draft}/items/{item}` | Save metadata |
| `chikara.attachments.destroy` | `DELETE attachments/{draft}/items/{item}` | Remove from the draft |
| `chikara.attachments.download` | `GET attachments/{draft}/items/{item}` | Download a draft file |
| `chikara.attachments.file` | `GET attachments/files/{attachment}` | Download a permanent file |

Upload JSON includes `status`, `message`, `meta`, `file`, `preview`, `icon`, `type`, `fileSize`. A chunked upload also returns `received` and `temp`. Failures are usually 422; an unknown draft or item is 404.

Removing a stored file on an edit form marks it `removed` until save. The permanent row is deleted when the form is saved.

## Permissions

Draft upload, reorder, metadata, and draft download use the draft operation: `create` or `edit` on the definition, or a matching embed mark. See [Embeds](09-embeds.md).

Permanent download (`chikara.attachments.file`) needs `canShow` **or** `canEdit` on the declaring screen. An embed extra declaration does not open that route.

## Scenarios

### Single cover image, gallery, 2 MiB

Use the `CoverAttachment` example: `view()` `gallery`, `max()` 1, `maxBytes()` 2 MiB, image mime types. Place it with `FormLayout::attachment()`.

### Photo gallery the operator can switch to a grid

```php
public function view(): string
{
    return 'gallery';
}

public function switchable(): bool
{
    return true;
}

public function columns(): int
{
    return 3;
}

public function max(): ?int
{
    return 12;
}
```

The switch is browser-only. `columns()` affects gallery only.

### Reject a file after a custom check

```php
public function process(string $path): AttachmentOutcome
{
    $size = @getimagesize($path);

    if ($size === false || $size[0] < 800) {
        return AttachmentOutcome::reject('The image must be at least 800 pixels wide.');
    }

    return AttachmentOutcome::keep();
}
```

Mime is checked before `process()`. Keep the rewritten file on `$path` if you transform it.

### Read-only gallery on the detail page

Do nothing extra when `Show::layout()` is `null`: every declared slot appears, with upload, reorder, delete, and metadata turned off. Permanent download still needs show or edit.

### Private disk

```php
public function disk(): string
{
    return 'local';
}
```

Or set `attachments.disk` for every slot that does not override it. A private disk has no public URL; operators download through `chikara.attachments.file`.

## QA

**“declares an attachment that is not a class” / “does not belong to the model”.**  
`attachments()` must return a list of class-strings that extend `EntityAttachment`, with `entity()` equal to `Definition::$model`.

**Upload rejected for mime.**  
The file type must be in the `mime()` list. `process()` runs after that check, and mime is checked again afterwards.

**Files stay in the draft and do not appear on the record.**  
The form was not saved, or save failed. On create, promotion happens after `save()`.

**`onDelete` missing.**  
Every metadata `belongsTo` must call `onDelete('restrict')` or `onDelete('nullify')`.

**The public disk does not show the files.**  
Run `php artisan storage:link` if you use the `public` disk. Check `attachments.disk` and any `disk()` override on the slot.

**Upload piece too large.**  
Lower `attachments.chunk` or `chunkBytes()`. The effective value is still limited by `upload_max_filesize` and `post_max_size`.

**I set `uploadable()` to false and a crafted request still uploads.**  
That flag hides the control. Authorization is the create/edit gate. Keep the gate correct.
