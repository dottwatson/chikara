<?php

namespace Chikara\Attachments;

use Chikara\EntityAttachment;
use Chikara\EntityDefinition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Copy a draft into permanent rows inside the save transaction.
 *
 * Called only from EntityCreate::persist and EntityEdit::persist, after the parent row has an
 * id. A missing folder leaves the existing rows alone. The folder is removed after commit.
 * Files copied during the transaction are removed if it rolls back.
 */
final class AttachmentPromoter
{
    public function __construct(private DraftStore $drafts) {}

    /**
     * Promote the draft posted with the form.
     *
     * An id that is not in the session aborts 404 and does not read the folder. No id, or an id
     * whose folder was never created, returns without changing attachment rows.
     *
     * @param  EntityDefinition  $definition  Definition whose slots are promoted.
     * @param  Model  $model  Parent row, already saved.
     * @param  Request  $request  Form request. The draft id is the attachment_draft input.
     */
    public function promote(EntityDefinition $definition, Model $model, Request $request): void
    {
        $classes = $definition->attachmentTypes();

        if ($classes === []) {
            return;
        }

        $id = $request->input(DraftStore::FIELD);

        if (! is_string($id) || $id === '') {
            return;
        }

        if (! $this->drafts->owns($id)) {
            abort(404);
        }

        if (! $this->drafts->hasDirectory($id)) {
            return;
        }

        $tracker = (object) [
            'copied' => [],
            'removed' => [],
        ];

        DB::afterRollBack(function () use ($tracker): void {
            foreach ($tracker->copied as [$disk, $path]) {
                Storage::disk($disk)->delete($path);
            }
        });

        DB::afterCommit(function () use ($tracker, $id): void {
            foreach ($tracker->removed as [$disk, $path]) {
                Storage::disk($disk)->delete($path);
            }

            $this->drafts->forget($id);
        });

        $bySlot = [];

        foreach ($classes as $class) {
            $attachment = new $class;
            $bySlot[$attachment->name()] = $attachment;
        }

        foreach ($this->drafts->read($id) as $item) {
            $attachment = $bySlot[$item['slot']] ?? null;

            if (! $attachment instanceof EntityAttachment) {
                continue;
            }

            if ($item['source'] === 'stored') {
                $this->updateStored($attachment, $model, $item, $tracker);

                continue;
            }

            if ($item['removed'] === true) {
                continue;
            }

            $this->storeDraft($attachment, $model, $id, $item, $tracker);
        }
    }

    /**
     * Update or remove a file that was already permanent.
     *
     * @param  AttachmentRecord|null  $row  Matching row, when it still belongs to this parent.
     * @param  array<string, mixed>  $item  Draft entry.
     * @param  object{copied: list<array{0: string, 1: string}>, removed: list<array{0: string, 1: string}>}  $tracker  Files whose fate depends on the transaction.
     */
    private function updateStored(EntityAttachment $attachment, Model $model, array $item, object $tracker): void
    {
        $row = AttachmentRecord::query()->find($item['stored_id']);

        if (! $row instanceof AttachmentRecord || ! $this->belongsToParent($row, $model, $attachment)) {
            return;
        }

        if ($item['removed'] === true) {
            $attachment->deleting($row);
            $tracker->removed[] = [(string) $row->disk, (string) $row->path];
            $row->delete();

            return;
        }

        $row->position = (int) $item['position'];
        $row->meta = is_array($item['meta']) ? $item['meta'] : [];
        $row->save();
        $this->rewriteReferences($row, $attachment);
    }

    /**
     * Insert a new row, then copy the temporary file to a path named from that id.
     *
     * @param  array<string, mixed>  $item  Draft entry whose source is draft.
     * @param  object{copied: list<array{0: string, 1: string}>, removed: list<array{0: string, 1: string}>}  $tracker  Copied files are deleted if the transaction rolls back.
     */
    private function storeDraft(EntityAttachment $attachment, Model $model, string $draftId, array $item, object $tracker): void
    {
        $temp = $item['temp'];

        if (! is_string($temp) || $temp === '') {
            throw new RuntimeException('Il file temporaneo manca.');
        }

        $relative = $this->drafts->temporary($draftId, $temp);

        if ($relative === null) {
            throw new RuntimeException('Il file temporaneo manca.');
        }

        $row = new AttachmentRecord;
        $row->type = $attachment::class;
        $row->slot = $attachment->name();
        $row->disk = $attachment->disk();
        $row->path = 'pending';
        $row->original_name = (string) $item['name'];
        $row->mime = (string) $item['mime'];
        $row->size = (int) $item['size'];
        $row->position = (int) $item['position'];
        $row->meta = is_array($item['meta']) ? $item['meta'] : [];
        $row->attachable()->associate($model);
        $row->save();

        $extension = $this->extension((string) $item['name'], (string) $item['mime']);
        $path = (string) $row->getKey().($extension === '' ? '' : '.'.$extension);
        $row->path = $path;
        $row->save();

        $stream = Storage::disk('local')->readStream($relative);

        if (! is_resource($stream)) {
            throw new RuntimeException('Il file temporaneo manca.');
        }

        try {
            if (Storage::disk($row->disk)->writeStream($path, $stream) !== true) {
                throw new RuntimeException('Il file definitivo non si scrive.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $tracker->copied[] = [(string) $row->disk, $path];
        $attachment->stored($row);
        $this->rewriteReferences($row, $attachment);
    }

    /**
     * Replace the belongsTo references of one row with the values now in meta.
     *
     * @param  AttachmentRecord  $row  Permanent row whose meta was just saved.
     * @param  EntityAttachment  $attachment  Slot that declares the fields.
     */
    private function rewriteReferences(AttachmentRecord $row, EntityAttachment $attachment): void
    {
        AttachmentReference::query()->where('attachment_id', $row->getKey())->delete();
        $scheme = $attachment->describedScheme();
        $meta = is_array($row->meta) ? $row->meta : [];

        foreach ($scheme->attributes() as $name => $attribute) {
            if ($scheme->onDelete($name) === null || ! is_string($attribute->relatedModel) || $attribute->relatedModel === '') {
                continue;
            }

            $value = $meta[$name] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            AttachmentReference::query()->create([
                'attachment_id' => $row->getKey(),
                'field' => $name,
                'related_type' => $attribute->relatedModel,
                'related_id' => $value,
            ]);
        }
    }

    /**
     * Report whether a row is one file of this parent and slot.
     *
     * @param  AttachmentRecord  $row  Candidate row.
     * @param  Model  $model  Parent that is being saved.
     * @param  EntityAttachment  $attachment  Slot being promoted.
     */
    private function belongsToParent(AttachmentRecord $row, Model $model, EntityAttachment $attachment): bool
    {
        return $row->type === $attachment::class
            && $row->slot === $attachment->name()
            && $row->attachable_type === $model->getMorphClass()
            && (string) $row->attachable_id === (string) $model->getKey();
    }

    /**
     * Choose a short extension for the permanent path.
     *
     * @param  string  $name  Original file name.
     * @param  string  $mime  Mime that was stored.
     * @return string Extension without a dot, or an empty string when none is safe.
     */
    private function extension(string $name, string $mime): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (preg_match('/^[a-z0-9]{1,8}$/', $extension) === 1) {
            return $extension;
        }

        return match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'text/plain' => 'txt',
            default => 'bin',
        };
    }
}
