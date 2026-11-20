<?php

namespace Chikara\Http\Entities\View;

use Chikara\Http\Screen\Form;
use Chikara\Http\Screen\Record;
use Illuminate\View\View;

final class Present
{
    /**
     * @param  array<string, mixed>  $table
     */
    public static function list(array $table): View
    {
        return view('chikara::entity.index', $table);
    }

    /**
     * @param  array<string, string>  $returns
     */
    public static function form(Form $form, string $cancelUrl, array $returns): View
    {
        return view('chikara::entity.form', [
            'title' => $form->title,
            'model' => $form->model,
            'fields' => $form->fields,
            'layout' => $form->layout,
            'action' => $form->action,
            'method' => $form->method,
            'cancelUrl' => $cancelUrl,
            'returns' => $returns,
        ]);
    }

    public static function record(Record $record, ?string $editUrl, string $backUrl): View
    {
        return view('chikara::entity.show', [
            'title' => $record->title,
            'model' => $record->model,
            'fields' => $record->fields,
            'editUrl' => $editUrl,
            'backUrl' => $backUrl,
        ]);
    }
}
