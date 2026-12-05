<?php

namespace Chikara;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class EntityDelete extends EntityContext
{
    public function remove(Request $request, string $id): RedirectResponse
    {
        $this->guardReturn($request);

        $this->removePermanently($this->find($id));

        return $this->redirectTo($request, __('chikara::chikara.deleted'));
    }

    public function archive(Request $request, string $id): RedirectResponse
    {
        abort_unless($this->definition->isSoftDelete(), 404);

        $this->guardReturn($request);

        $this->find($id)->delete();

        return $this->redirectTo($request, __('chikara::chikara.deleted'));
    }

    private function removePermanently(Model $model): void
    {
        if (method_exists($model, 'forceDelete')) {
            $model->forceDelete();

            return;
        }

        $model->delete();
    }
}
