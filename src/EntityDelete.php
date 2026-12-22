<?php

namespace Chikara;

use Chikara\Embed\Fragment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Delete or archive one record.
 *
 * remove() permanently deletes the row, using forceDelete() when the model has it. archive() soft-
 * deletes the row and returns 404 when the definition is not a soft-delete model. Both load the
 * row through find(), so scopeRecords() applies. This class does not authorize: the controller
 * separates delete from softDelete. beforeDelete() and afterDelete() run inside the same
 * transaction and do nothing until a subclass overrides them.
 */
abstract class EntityDelete extends EntityContext
{
    /**
     * Permanently delete one row.
     *
     * @param  Request  $request  The delete request. The return URL is checked first. A fragment check or a fragment request throws a fragment response.
     * @param  string  $id  Primary key passed to find().
     * @return RedirectResponse Redirect with the deleted message.
     */
    public function remove(Request $request, string $id): RedirectResponse
    {
        $this->bindSignWith();
        $this->guardReturn($request);

        if (Fragment::checking($request)) {
            throw new HttpResponseException(Fragment::valid());
        }

        $this->deleteModel($this->find($id), true);

        if (Fragment::requested($request)) {
            throw new HttpResponseException(Fragment::succeeded($request));
        }

        return $this->redirectTo($request, __('chikara::chikara.deleted'));
    }

    /**
     * Soft-delete one row.
     *
     * @param  Request  $request  The archive request. The return URL is checked after the soft-delete guard.
     * @param  string  $id  Primary key passed to find().
     * @return RedirectResponse Redirect with the deleted message. Aborts 404 when the model does not use soft deletes.
     */
    public function archive(Request $request, string $id): RedirectResponse
    {
        abort_unless($this->definition->isSoftDelete(), 404);

        $this->bindSignWith();
        $this->guardReturn($request);

        if (Fragment::checking($request)) {
            throw new HttpResponseException(Fragment::valid());
        }

        $this->deleteModel($this->find($id), false);

        if (Fragment::requested($request)) {
            throw new HttpResponseException(Fragment::succeeded($request));
        }

        return $this->redirectTo($request, __('chikara::chikara.deleted'));
    }

    /**
     * Run before the row is deleted. The default does nothing.
     *
     * @param  Model  $model  The row about to be deleted.
     * @param  bool  $permanent  True for remove(), false for archive().
     */
    protected function beforeDelete(Model $model, bool $permanent): void {}

    /**
     * Run after the row is deleted. The default does nothing.
     *
     * @param  Model  $model  The row that was deleted.
     * @param  bool  $permanent  True for remove(), false for archive().
     */
    protected function afterDelete(Model $model, bool $permanent): void {}

    /**
     * Delete the row inside a transaction, between the two hooks.
     *
     * @param  Model  $model  The row to delete.
     * @param  bool  $permanent  True calls removePermanently(). False calls delete() on the model.
     */
    private function deleteModel(Model $model, bool $permanent): void
    {
        DB::transaction(function () use ($model, $permanent): void {
            $this->beforeDelete($model, $permanent);

            if ($permanent) {
                $this->removePermanently($model);
            } else {
                $model->delete();
            }

            $this->afterDelete($model, $permanent);
        });
    }

    /**
     * Delete the row for good.
     *
     * @param  Model  $model  The row to delete. forceDelete() is used when the model has that method, otherwise delete().
     */
    private function removePermanently(Model $model): void
    {
        if (method_exists($model, 'forceDelete')) {
            $model->forceDelete();

            return;
        }

        $model->delete();
    }
}
