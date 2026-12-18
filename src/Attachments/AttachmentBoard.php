<?php

namespace Chikara\Attachments;

use Chikara\Embed\Sign;
use Chikara\Entities\ColumnType;
use Chikara\Entities\Form;
use Chikara\EntityAttachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/**
 * View data of one attachment board.
 *
 * Create and edit read the draft folder when it exists, and the permanent rows before the first
 * gesture. Show reads only the permanent rows and forces the four flags off. It does not open a draft.
 */
final class AttachmentBoard
{
    /**
     * Build the board placed on a create or edit form.
     *
     * @param  Form  $form  Form that may carry a draft id and, on edit, the parent row.
     * @param  class-string<EntityAttachment>  $class  Slot class named by the layout.
     * @return array<string, mixed> Data for chikara::attachments.board.
     */
    public static function forForm(Form $form, string $class): array
    {
        $attachment = new $class;
        $draft = $form->attachmentDraft;
        $items = [];

        if (is_string($draft) && $draft !== '') {
            $store = app(DraftStore::class);

            if ($store->hasDirectory($draft)) {
                foreach ($store->read($draft) as $item) {
                    if ($item['slot'] === $attachment->name() && $item['removed'] !== true) {
                        $items[] = $item;
                    }
                }
            } elseif ($form->model instanceof Model) {
                $items = $store->entriesFrom($form->model, $class);
            }
        }

        return self::payload($attachment, $items, false, is_string($draft) ? $draft : null);
    }

    /**
     * Build the read-only board of a detail page.
     *
     * @param  EntityAttachment  $attachment  Slot to show.
     * @param  Model  $model  Parent row.
     * @return array<string, mixed> Data for chikara::attachments.board. Every flag is false.
     */
    public static function forShow(EntityAttachment $attachment, Model $model): array
    {
        $items = app(DraftStore::class)->entriesFrom($model, $attachment::class);

        return self::payload($attachment, $items, true, null);
    }

    /**
     * Assemble the board and one view-model per file.
     *
     * @param  list<array<string, mixed>>  $items  Entries that are still visible.
     * @param  bool  $readonly  True on the detail page.
     * @param  string|null  $draft  Draft id, or null when the board cannot change.
     * @return array<string, mixed>
     */
    private static function payload(EntityAttachment $attachment, array $items, bool $readonly, ?string $draft): array
    {
        $sortable = ! $readonly && $attachment->sortable();
        $deletable = ! $readonly && $attachment->deletable();
        $uploadable = ! $readonly && $attachment->uploadable();
        $editable = ! $readonly && $attachment->editable();
        $max = $attachment->max();
        $reached = $max !== null && count($items) >= $max;
        $fields = self::fields($attachment);
        $uploadUrl = self::url('chikara.attachments.upload', $draft, []);
        $orderUrl = self::url('chikara.attachments.order', $draft, []);
        usort($items, fn (array $left, array $right): int => ((int) $left['position']) <=> ((int) $right['position']));
        $viewItems = [];

        foreach ($items as $item) {
            $preview = self::preview($item, $draft);
            $icon = is_string($item['icon'] ?? null) ? $item['icon'] : AttachmentIcon::forMime((string) ($item['mime'] ?? ''));
            $viewItems[] = [
                'file' => $item,
                'meta' => is_array($item['meta'] ?? null) ? $item['meta'] : [],
                'layout' => $attachment->view(),
                'preview' => $preview,
                'icon' => $preview === null ? $icon : null,
                'type' => AttachmentFacts::type((string) ($item['name'] ?? ''), (string) ($item['mime'] ?? '')),
                'fileSize' => AttachmentFacts::fileSize((int) ($item['size'] ?? 0)),
                'sortable' => $sortable,
                'deletable' => $deletable,
                'uploadable' => $uploadable,
                'editable' => $editable,
                'fields' => self::filled($fields, is_array($item['meta'] ?? null) ? $item['meta'] : []),
                'view' => $attachment->itemView(),
                'metaUrl' => self::url('chikara.attachments.meta', $draft, ['item' => $item['id']]),
                'deleteUrl' => self::url('chikara.attachments.destroy', $draft, ['item' => $item['id']]),
                'downloadUrl' => self::downloadUrl($item, $draft),
            ];
        }

        return [
            'slot' => $attachment->name(),
            'layout' => $attachment->view(),
            'columns' => $attachment->columns(),
            'switchable' => ! $readonly && $attachment->switchable(),
            'max' => $max,
            'maxBytes' => $attachment->maxBytes(),
            'chunk' => $attachment->chunk(),
            'mime' => array_values($attachment->mime()),
            'reached' => $reached,
            'sortable' => $sortable,
            'deletable' => $deletable,
            'uploadable' => $uploadable && ! $reached,
            'editable' => $editable,
            'readonly' => $readonly,
            'draft' => $draft,
            'uploadUrl' => $uploadUrl,
            'orderUrl' => $orderUrl,
            'fields' => $fields,
            'items' => $viewItems,
        ];
    }

    /**
     * Describe the metadata fields without a stored value.
     *
     * @return list<array{name: string, label: string, type: string, required: bool, choices: array<int|string, string>}>
     */
    private static function fields(EntityAttachment $attachment): array
    {
        $fields = [];

        foreach ($attachment->describedScheme()->attributes() as $attribute) {
            $type = $attribute->field()->type();
            $kind = match (true) {
                $attribute->type === ColumnType::Boolean => 'boolean',
                $type === 'select' => 'select',
                $attribute->type === ColumnType::ForeignId => 'relation',
                default => 'text',
            };
            $choices = [];

            if ($kind === 'select') {
                $choices = $attribute->field()->choices();
            }

            $fields[] = [
                'name' => $attribute->name,
                'label' => $attribute->field()->caption(),
                'type' => $kind,
                'required' => ! $attribute->field()->allowsEmpty(),
                'choices' => $choices,
            ];
        }

        return $fields;
    }

    /**
     * Copy the field list and set each value from meta.
     *
     * @param  list<array{name: string, label: string, type: string, required: bool, choices: array<int|string, string>}>  $fields  Field descriptors.
     * @param  array<string, mixed>  $meta  Stored metadata.
     * @return list<array{name: string, label: string, type: string, required: bool, choices: array<int|string, string>, value: mixed}>
     */
    private static function filled(array $fields, array $meta): array
    {
        $filled = [];

        foreach ($fields as $field) {
            $field['value'] = $meta[$field['name']] ?? null;
            $filled[] = $field;
        }

        return $filled;
    }

    /**
     * Build a data URL for an image thumbnail.
     *
     * A draft uses the PNG written beside the temporary file. A stored file is scaled here, and
     * only that PNG is embedded. The original bytes are not placed in the page.
     *
     * @param  array<string, mixed>  $item  Draft or stored entry.
     * @param  string|null  $draft  Draft id used to read a thumbnail. Null on the detail page.
     * @return string|null Data URL, or null when the file is not an image or the thumbnail cannot be built.
     */
    private static function preview(array $item, ?string $draft): ?string
    {
        $mime = (string) ($item['mime'] ?? '');

        if (! str_starts_with($mime, 'image/')) {
            return null;
        }

        if (($item['source'] ?? null) === 'draft' && is_string($draft) && is_string($item['thumb'] ?? null)) {
            try {
                $bytes = app(DraftStore::class)->bytes($draft, $item['thumb']);
            } catch (\Throwable) {
                return null;
            }

            return AttachmentThumbnail::dataUrl('image/png', $bytes);
        }

        if (($item['source'] ?? null) !== 'stored') {
            return null;
        }

        $row = AttachmentRecord::query()->find($item['stored_id'] ?? null);

        if (! $row instanceof AttachmentRecord) {
            return null;
        }

        try {
            $absolute = Storage::disk((string) $row->disk)->path((string) $row->path);
        } catch (\Throwable) {
            return null;
        }

        $png = app(AttachmentThumbnail::class)->png($absolute);

        if (! is_string($png)) {
            return null;
        }

        return AttachmentThumbnail::dataUrl('image/png', $png);
    }

    /**
     * Download address of one file.
     *
     * A draft, including a stored entry opened for edit, uses the draft item route. A detail page
     * has no draft, so a stored file uses the numeric file route. Anything else has no address.
     *
     * @param  array<string, mixed>  $item  Draft or stored entry.
     * @param  string|null  $draft  Draft id, or null on the detail page.
     */
    private static function downloadUrl(array $item, ?string $draft): ?string
    {
        if (is_string($draft) && $draft !== '') {
            return self::url('chikara.attachments.download', $draft, ['item' => $item['id'] ?? null]);
        }

        $storedId = $item['stored_id'] ?? null;
        $numeric = is_int($storedId) || (is_string($storedId) && preg_match('/^[0-9]+$/', $storedId) === 1);

        if (($item['source'] ?? null) !== 'stored' || ! $numeric || ! Route::has('chikara.attachments.file')) {
            return null;
        }

        return route('chikara.attachments.file', ['attachment' => $storedId]);
    }

    /**
     * Resolve a package route when the draft and the name exist.
     *
     * @param  string  $name  Route name.
     * @param  string|null  $draft  Draft id.
     * @param  array<string, mixed>  $parameters  Extra route parameters.
     */
    private static function url(string $name, ?string $draft, array $parameters): ?string
    {
        if (! is_string($draft) || $draft === '' || ! Route::has($name)) {
            return null;
        }

        return Sign::attach(route($name, ['draft' => $draft, ...$parameters]));
    }
}
