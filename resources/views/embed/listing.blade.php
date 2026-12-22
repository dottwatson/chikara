<div data-chikara-listing="{{ $token }}">
    <x-chikara.table
        :adapter="$adapter"
        :columns="$columns"
        :filters="$filters ?? []"
        :url="$dataUrl ?? null"
        :rows="$rows ?? []"
        :show-url="$showUrl ?? null"
        :edit-url="$editUrl ?? null"
        :destroy-url="$destroyUrl ?? null"
        :inline-url="$inlineUrl ?? null"
        :editors="$editors ?? []"
        :editor-assets="$editorAssets ?? ''"
        :export="$export ?? false"
        :actions="$actions ?? true"
        :actions-at-start="$actionsAtStart ?? false"
        :colvis="$colvis ?? true"
        :paging="$paging ?? 'bottom'"
        :scroll="$scroll ?? ($settings['scroll'] ?? false)"
        :responsive="$responsive ?? false"
        :compact="$compact ?? ($settings['compact'] ?? false)"
    />
</div>
