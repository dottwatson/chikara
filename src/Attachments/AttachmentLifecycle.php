<?php

namespace Chikara\Attachments;

use Chikara\EntityAttachment;
use Chikara\EntityDefinition;
use Chikara\Http\Entities\Screen;
use Chikara\Http\Entities\Screens;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use SplObjectStorage;
use Throwable;

/**
 * Delete attachment files when a parent or a related row is deleted for good.
 *
 * A soft-delete archive leaves rows, files, meta, and references in place. The listeners are
 * registered for every Eloquent model. Attachment rows themselves are ignored here: the caller
 * that deletes them also decides when the file goes away.
 */
final class AttachmentLifecycle
{
    /** @var SplObjectStorage<Model, list<array{0: string, 1: string}>> */
    private SplObjectStorage $files;

    /** @var SplObjectStorage<Model, true> */
    private SplObjectStorage $opened;

    public function __construct()
    {
        $this->files = new SplObjectStorage;
        $this->opened = new SplObjectStorage;
    }

    /**
     * Apply attachment rules before the row is deleted.
     *
     * Archive returns immediately. A definitive delete removes attachment rows of a registered
     * parent and applies restrict or nullify to references that point at the row.
     *
     * @param  Model  $model  Model that is being deleted.
     */
    public function deleting(Model $model): void
    {
        if ($model instanceof AttachmentRecord || $model instanceof AttachmentReference || $this->archived($model)) {
            return;
        }

        if (! Schema::hasTable('entity_attachments') || ! Schema::hasTable('entity_attachment_refs')) {
            return;
        }

        if (DB::transactionLevel() === 0) {
            DB::beginTransaction();
            $this->opened->attach($model);
        }

        try {
            $this->releaseParent($model);
            $this->releaseReferences($model);
        } catch (Throwable $exception) {
            $this->abandon($model);

            throw $exception;
        }
    }

    /**
     * Delete permanent files after the parent row has actually been removed.
     *
     * Files wait for the commit. When this listener opened the transaction, it commits here,
     * after the file deletion has been deferred.
     *
     * @param  Model  $model  Model that was deleted.
     */
    public function deleted(Model $model): void
    {
        if ($this->files->contains($model)) {
            /** @var list<array{0: string, 1: string}> $files */
            $files = $this->files[$model];
            $this->files->detach($model);
            $this->forgetFiles($files);
        }

        if ($this->opened->contains($model)) {
            $this->opened->detach($model);
            DB::commit();
        }
    }

    /**
     * Drop a transaction this listener opened when the delete is rejected.
     *
     * A caller-owned transaction is left open so the caller can roll it back.
     *
     * @param  Model  $model  Model whose delete did not finish.
     */
    private function abandon(Model $model): void
    {
        if ($this->files->contains($model)) {
            $this->files->detach($model);
        }

        if (! $this->opened->contains($model)) {
            return;
        }

        $this->opened->detach($model);
        DB::rollBack();
    }

    /**
     * Delete files after commit, or immediately when no transaction is open.
     *
     * @param  list<array{0: string, 1: string}>  $files  Disk and path pairs.
     */
    private function forgetFiles(array $files): void
    {
        if ($files === []) {
            return;
        }

        $delete = function () use ($files): void {
            foreach ($files as [$disk, $path]) {
                if ($disk !== '' && $path !== '') {
                    Storage::disk($disk)->delete($path);
                }
            }
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($delete);

            return;
        }

        $delete();
    }

    /**
     * Remove the attachment rows of a parent that declares them.
     *
     * @param  Model  $model  Parent row.
     */
    private function releaseParent(Model $model): void
    {
        $classes = $this->classesFor($model::class);

        if ($classes === []) {
            return;
        }

        $rows = AttachmentRecord::query()
            ->where('attachable_type', $model->getMorphClass())
            ->where('attachable_id', $model->getKey())
            ->whereIn('type', $classes)
            ->get();
        $files = [];

        foreach ($rows as $row) {
            if (! $row instanceof AttachmentRecord) {
                continue;
            }

            $type = $row->type;

            if (is_string($type) && is_a($type, EntityAttachment::class, true)) {
                (new $type)->deleting($row);
            }

            $files[] = [(string) $row->disk, (string) $row->path];
            $row->delete();
        }

        $this->files[$model] = $files;
    }

    /**
     * Apply onDelete of every reference that points at this row.
     *
     * restrict rejects the delete before any reference is changed. nullify clears that meta key
     * and removes the reference. A reference whose field is no longer a belongsTo is left as it is.
     *
     * @param  Model  $model  Related row being deleted for good.
     */
    private function releaseReferences(Model $model): void
    {
        $types = array_values(array_unique([$model::class, $model->getMorphClass()]));
        $references = AttachmentReference::query()
            ->whereIn('related_type', $types)
            ->where('related_id', $model->getKey())
            ->get();

        if ($references->isEmpty()) {
            return;
        }

        $plan = [];

        foreach ($references as $reference) {
            if (! $reference instanceof AttachmentReference) {
                continue;
            }

            $action = $this->action($reference);

            if ($action === null) {
                continue;
            }

            if ($action === 'restrict') {
                throw new RuntimeException("L'allegato [{$reference->field}] impedisce la cancellazione.");
            }

            $plan[] = $reference;
        }

        foreach ($plan as $reference) {
            $row = AttachmentRecord::query()->find($reference->attachment_id);

            if ($row instanceof AttachmentRecord) {
                $meta = is_array($row->meta) ? $row->meta : [];
                $meta[$reference->field] = null;
                $row->meta = $meta;
                $row->save();
            }

            $reference->delete();
        }
    }

    /**
     * Read the onDelete rule currently declared for this reference.
     *
     * @param  AttachmentReference  $reference  Stored belongsTo value.
     * @return string|null restrict, nullify, or null when the field is no longer declared.
     */
    private function action(AttachmentReference $reference): ?string
    {
        $row = $reference->attachment;

        if (! $row instanceof AttachmentRecord) {
            $row = AttachmentRecord::query()->find($reference->attachment_id);
        }

        if (! $row instanceof AttachmentRecord || ! is_string($row->type) || ! is_a($row->type, EntityAttachment::class, true)) {
            return null;
        }

        return (new $row->type)->describedScheme()->onDelete($reference->field);
    }

    /**
     * Collect attachment classes whose entity() is this model and that a definition declares.
     *
     * @param  class-string  $model  Parent model class.
     * @return list<class-string<EntityAttachment>>
     */
    private function classesFor(string $model): array
    {
        $classes = [];

        foreach (app(Screens::class)->map() as $screen) {
            if (! is_a($screen, Screen::class, true) || $screen::model() !== $model) {
                continue;
            }

            $definition = $screen::definition();

            if (! is_string($definition) || ! is_a($definition, EntityDefinition::class, true)) {
                continue;
            }

            $instance = app($definition);

            if (! $instance instanceof EntityDefinition || $instance->getModel() !== $model) {
                continue;
            }

            foreach ($instance->attachmentTypes() as $class) {
                $classes[$class] = $class;
            }
        }

        return array_values($classes);
    }

    /**
     * Report whether this delete is a soft-delete archive.
     *
     * @param  Model  $model  Model being deleted.
     */
    private function archived(Model $model): bool
    {
        if (! in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            return false;
        }

        return method_exists($model, 'isForceDeleting') && $model->isForceDeleting() === false;
    }
}
