# Add file attachments to a resource

Use an attachment slot for files with their own order, metadata, galleries, or grids. Run the package migrations first; use a plain [form file field](forms.md#controls-and-settings) when the uploaded path is an ordinary model attribute.

## Declare and register a slot

```php
use App\Models\Article;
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
}
```

In the definition, register the class:

```php
public function attachments(): array
{
    return [CoverAttachment::class];
}
```

This creates one cover slot that accepts a JPEG, PNG, or WebP of up to 2 MiB. `name()` and `mime()` cannot be empty, and `entity()` must match `Definition::$model`. `attachmentTypes()` validates the declared classes.

## Slot options and file processing

| Method | Return or input | Default | Required | Effect |
| --- | --- | --- | --- | --- |
| `entity()`, `name()`, `mime()` | Class-string, string, MIME list | — | Yes | Declare ownership, name, and allowed file types |
| `view()` | `grid` or `gallery` | `grid` | No | Other values throw |
| `switchable()` | bool | `false` | No | Operator can switch views; choice not saved on server |
| `columns()` | Integer ≥ 1 | `4` | No | Cards per gallery row; ignored by grid |
| `max()` | Integer or `null` | `null` | No | Max files not marked removed; `null` means no limit |
| `maxBytes()` | Integer ≥ 1 or `null` | `null` | No | Max bytes for one file |
| `chunkBytes()`, `chunk()` | Bytes or `null` override; resolved bytes | Configured chunk / resolved size | No | Effective piece size accounts for PHP `upload_max_filesize` and `post_max_size` |
| `disk()` | Disk name | Config or `public` | No | Permanent storage; drafts are on `local` |
| `sortable()`, `deletable()`, `uploadable()`, `editable()` | bool | `true` | No | Visibility of reorder, remove, upload, and metadata controls |
| `itemView()` | Blade view name | `chikara::attachments.item` | No | Template for a card or row |
| `scheme($scheme)` | `AttachmentScheme` | Empty | No | Declares metadata |
| `process($path)` | Assembled path; returns `AttachmentOutcome` | `keep()` | No | Accepts, transforms, or rejects an upload |
| `stored($row)`, `deleting($row)` | Attachment row | No effect | No | After promotion and before permanent removal, respectively |

### Reject a file after inspecting it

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

Import `Chikara\Attachments\AttachmentOutcome`. MIME is checked before and after `process()`. If you transform a file, overwrite the assembled file at `$path`. `reject($message)` discards it and displays the message. `deleting()` does not prevent normal file removal from disk.

> **Caution:** The four UI flags do not authorize requests. Draft ownership, the create/edit gate or matching embed mark, MIME, size, and `process()` are checked on the server.

## Add metadata

```php
public function scheme(AttachmentScheme $scheme): void
{
    $scheme->string('kind', 40)
        ->label('Kind')
        ->field('select')
        ->setting('choices', ['hero' => 'Hero', 'thumb' => 'Thumbnail']);

    $scheme->belongsTo('photographer_id', Photographer::class)
        ->nullable()
        ->onDelete('nullify')
        ->label('Photographer');
}
```

Use `Chikara\Attachments\AttachmentScheme` and your related model. Dates, numbers, files, decimals, and JSON are not supported as slot metadata.

| Method | Input or default | Result / limit |
| --- | --- | --- |
| `string($name, $length = null)` | Name required; default length 255 | `text` or `select` with choices |
| `boolean($name)` | Name required | `boolean` control |
| `belongsTo($name, $relatedModel)` | Name and model required | `SchemeRelation`; `relation_select` or `relation_search` |
| `nullable($value = true)` | bool | Optional relation |
| `onDelete($action)` | Required: `restrict` or `nullify` | `nullify` requires a nullable relation; returns the metadata attribute for chaining |
| `label($text)` | Text | Caption |

## Render, save, and download

### Place the slot in a form

```php
return FormLayout::build(
    'title',
    'slug',
    FormLayout::attachment(CoverAttachment::class),
);
```

Use `Chikara\Entities\FormLayout` in Create or Edit. A form with a declared slot opens a draft even without a layout node; the draft folder is created on the first Ajax interaction, and `attachment_draft` identifies it. New uploads stay in the draft until save; an edit draft starts from permanent files. Removing a stored file marks it `removed` until save. Inline writes do not promote attachments.

Images get a PNG thumbnail when PHP GD can read and write it. If thumbnail generation is unavailable, the upload can still succeed without a thumbnail preview. [Detail boards](forms.md#show-a-record) are read-only and open no draft. Draft endpoints follow the form operation or a matching embed mark.

### Download permanent files

The permanent download route uses the first registered screen that matches the attachment's model and declares its slot class. It requires `canShow` or `canEdit` on that screen; an embed declaration alone does not grant access.

> **Caution:** The permanent download route checks screen permissions but does not load the parent record or apply `scopeRecords()`. If access to files depends on the parent record, enforce that rule separately. A public storage URL does not go through the download controller.

### Deletion and metadata references

Archiving a parent or a referenced model leaves rows, files, metadata, and references intact. On permanent parent deletion Chikara calls `deleting()` before removing attachment rows for slots declared by the parent's registered screens; disk cleanup runs after commit. For a permanent deletion of a metadata target, `restrict` prevents the delete. `nullify` sets the metadata value to `null` and removes the reference. These rules are applied to Eloquent model deletion events.

### Use private storage

```php
public function disk(): string
{
    return 'local';
}
```

Use `attachments.disk` for a global override. A private disk has no public URL; download through `chikara.attachments.file`. For the `public` disk, check `php artisan storage:link` if files are not accessible.

### Read upload responses

Send a multipart request to `chikara.attachments.upload` with the following fields:

| Field | Type | Required | Meaning |
| --- | --- | --- | --- |
| `slot` | string | Yes | Slot name declared on the definition |
| `file` | uploaded file | Yes | This piece, or the whole file if it fits |
| `name` | string | Yes | Original filename |
| `size` | non-negative integer | Yes | Declared total bytes |
| `offset` | non-negative integer | Yes | Byte offset; start at `0` |
| `temp` | string | Subsequent pieces | Temporary identifier from the previous pending response |

JSON includes `status`, `message`, `meta`, `file`, `preview`, `icon`, `type`, and `fileSize`. While the upload is incomplete, it also includes `received` and `temp`. On completion it returns the file data. Validation failures usually return 422; unowned or unknown drafts and unknown items return 404. See [attachment routes](reference.md#attachment-routes).
