import './jquery.js';
import $ from 'jquery';
import { Modal, Offcanvas } from 'bootstrap';
import DataTable from 'datatables.net-bs5';
import 'datatables.net-buttons-bs5';
import 'datatables.net-buttons/js/buttons.html5';
import 'datatables.net-buttons/js/buttons.print';
import 'datatables.net-buttons/js/buttons.colVis';
import 'datatables.net-columncontrol-bs5';
import 'datatables.net-responsive-bs5';
import 'datatables.net-scroller-bs5';
import flatpickr from 'flatpickr';
import jszip from 'jszip';
import { calendarAltFormat, calendarLocale } from './calendar.js';

window.JSZip = jszip;

const processingMarkup = (label) => `<span class="chikara-processing"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>${label}</span></span>`;

const englishTable = {
    decimal: '.',
    thousands: ',',
    empty: 'No data available',
    info: 'Showing _START_ to _END_ of _TOTAL_ entries',
    info_empty: 'Showing 0 to 0 of 0 entries',
    info_filtered: '(filtered from _MAX_ total entries)',
    length: 'Show _MENU_ entries',
    loading: 'Loading...',
    processing: 'Processing...',
    search: 'Search:',
    zero: 'No matching records found',
    first: 'First',
    previous: 'Previous',
    next: 'Next',
    last: 'Last',
    copy: 'Copy',
    csv: 'CSV',
    excel: 'Excel',
    print: 'Print',
    columns: 'Columns',
    equal: 'Equals',
    not_equal: 'Does not equal',
    greater: 'Greater than',
    greater_or_equal: 'Greater or equal',
    less: 'Less than',
    less_or_equal: 'Less or equal',
    after: 'After',
    before: 'Before',
    between: 'Between',
    contains: 'Contains',
    not_contains: 'Does not contain',
    starts: 'Starts with',
    ends: 'Ends with',
    empty_value: 'Empty',
    not_empty: 'Not empty',
    from: 'From',
    to: 'To',
    all: 'All',
    selected_one: '1 selected',
    selected_many: ':count selected',
};

function tableCatalog(element) {
    const raw = element?.dataset?.chikaraTableLanguage;

    if (!raw) {
        return englishTable;
    }

    try {
        const parsed = JSON.parse(raw);

        return parsed && typeof parsed === 'object' ? { ...englishTable, ...parsed } : englishTable;
    } catch {
        return englishTable;
    }
}

function tableLanguage(catalog) {
    return {
        decimal: catalog.decimal,
        thousands: catalog.thousands,
        emptyTable: catalog.empty,
        info: catalog.info,
        infoEmpty: catalog.info_empty,
        infoFiltered: catalog.info_filtered,
        lengthMenu: catalog.length,
        loadingRecords: catalog.loading,
        processing: processingMarkup(catalog.processing),
        search: catalog.search,
        zeroRecords: catalog.zero,
        paginate: { first: catalog.first, previous: catalog.previous, next: catalog.next, last: catalog.last },
        buttons: { copy: catalog.copy, csv: catalog.csv, excel: catalog.excel, print: catalog.print, colvis: catalog.columns },
        columnControl: {
            search: {
                text: {
                    contains: catalog.contains,
                    notContains: catalog.not_contains,
                    equal: catalog.equal,
                    notEqual: catalog.not_equal,
                    starts: catalog.starts,
                    ends: catalog.ends,
                    empty: catalog.empty_value,
                    notEmpty: catalog.not_empty,
                },
            },
        },
    };
}

function savedChikaraFilter(dt, index) {
    const saved = dt.state.loaded()?.chikaraFilters;

    if (!saved) {
        return null;
    }

    const name = dt.column(index).name();

    if (name && Object.hasOwn(saved, name)) {
        return saved[name];
    }

    return Object.hasOwn(saved, index) ? saved[index] : null;
}

function rememberChikaraFilter(dt, index, payload) {
    dt.on('stateSaveParams.DT', (_event, _settings, data) => {
        const name = dt.column(index).name() || String(index);
        data.chikaraFilters = data.chikaraFilters || {};
        data.chikaraFilters[name] = payload();
    });
}

function registerChikaraReset(dt, reset) {
    const settings = dt.settings()[0];
    settings.chikaraResets = settings.chikaraResets || [];
    settings.chikaraResets.push(reset);
}

function registerChikaraActive(dt, isActive) {
    const settings = dt.settings()[0];
    settings.chikaraActives = settings.chikaraActives || [];
    settings.chikaraActives.push(isActive);
}

function refreshChikaraFilterCount(dt) {
    const settings = dt.settings()[0];
    const label = settings.chikaraResetLabel;

    if (!label) {
        return;
    }

    const count = (settings.chikaraActives || []).filter((isActive) => isActive()).length;
    dt.button('.chikara-reset-filters').text(count > 0
        ? `${label} <span class="badge text-bg-primary">${count}</span>`
        : label);
}

DataTable.ColumnControl.content.chikaraCompare = {
    defaults: {
        input: 'number',
        placeholder: '',
    },
    init(config) {
        const dt = this.dt();
        const labels = tableCatalog(this.dt().table().node());
        const date = config.input === 'date';
        const text = config.input === 'text';
        const logics = text
            ? [['contains', labels.contains], ['notContains', labels.not_contains], ['equal', labels.equal], ['notEqual', labels.not_equal], ['starts', labels.starts], ['ends', labels.ends], ['empty', labels.empty_value], ['notEmpty', labels.not_empty]]
            : date
                ? [['equal', labels.equal], ['notEqual', labels.not_equal], ['greater', labels.after], ['less', labels.before], ['between', labels.between], ['empty', labels.empty_value], ['notEmpty', labels.not_empty]]
                : [['equal', labels.equal], ['notEqual', labels.not_equal], ['greater', labels.greater], ['greaterOrEqual', labels.greater_or_equal], ['less', labels.less], ['lessOrEqual', labels.less_or_equal], ['between', labels.between], ['empty', labels.empty_value], ['notEmpty', labels.not_empty]];
        const root = document.createElement('div');
        root.className = 'chikara-compare';
        const logicRow = document.createElement('div');
        logicRow.className = 'chikara-compare-logic';
        const valuesRow = document.createElement('div');
        valuesRow.className = 'chikara-compare-values';
        const logic = document.createElement('select');
        logic.className = 'form-select form-select-sm';
        logics.forEach(([value, label]) => {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = label;
            logic.append(option);
        });
        const value = document.createElement('input');
        value.className = 'form-control form-control-sm';
        const from = document.createElement('input');
        from.className = 'form-control form-control-sm';
        from.placeholder = labels.from;
        const to = document.createElement('input');
        to.className = 'form-control form-control-sm';
        to.placeholder = labels.to;
        const range = document.createElement('input');
        range.className = 'form-control form-control-sm chikara-date-range';
        range.placeholder = `${labels.from} – ${labels.to}`;
        if (date) {
            value.classList.add('chikara-date');
        } else {
            [value, from, to].forEach((input) => {
                input.type = 'text';
                input.inputMode = 'decimal';
            });
        }
        value.placeholder = config.placeholder || '';
        logicRow.append(logic);
        valuesRow.append(value, range, from, to);
        root.append(logicRow, valuesRow);
        let quiet = false;
        const draw = () => {
            if (!quiet) {
                dt.draw();
            }
        };
        const pickerOptions = {
            locale: calendarLocale(),
            altInput: true,
            altFormat: calendarAltFormat(false),
            dateFormat: 'Y-m-d',
            allowInput: false,
            disableMobile: true,
            appendTo: document.body,
        };
        const singlePicker = date ? flatpickr(value, { ...pickerOptions, onChange: () => draw() }) : null;
        const rangePicker = date ? flatpickr(range, {
            ...pickerOptions,
            mode: 'range',
            showMonths: 2,
            onChange(dates, _label, instance) {
                if (dates.length < 2) {
                    from.value = '';
                    to.value = '';
                    if (dates.length === 0) {
                        draw();
                    }
                    return;
                }
                from.value = instance.formatDate(dates[0], 'Y-m-d');
                to.value = instance.formatDate(dates[1], 'Y-m-d');
                draw();
            },
        }) : null;
        const conceal = (input, picker, off) => {
            input.classList.toggle('d-none', off);
            picker?.altInput?.classList.toggle('d-none', off);
        };
        const show = () => {
            singlePicker?.close();
            rangePicker?.close();
            const between = logic.value === 'between';
            const hidden = logic.value === 'empty' || logic.value === 'notEmpty';
            conceal(value, singlePicker, between || hidden);
            conceal(from, null, date || !between);
            conceal(to, null, date || !between);
            conceal(range, rangePicker, !date || !between || hidden);
        };
        const saved = savedChikaraFilter(dt, this.idx());
        if (saved && logics.some(([item]) => item === saved.logic)) {
            logic.value = saved.logic;
            value.value = saved.value || '';
            from.value = saved.from || '';
            to.value = saved.to || '';
            if (date && saved.logic === 'between' && saved.from && saved.to) {
                rangePicker.setDate([saved.from, saved.to], false);
                from.value = saved.from;
                to.value = saved.to;
            } else if (date && saved.value) {
                singlePicker.setDate(saved.value, false);
            }
        }
        show();
        logic.addEventListener('change', () => {
            show();
            draw();
        });
        root.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') {
                return;
            }
            event.preventDefault();
            draw();
        });
        rememberChikaraFilter(dt, this.idx(), () => ({
            logic: logic.value,
            value: value.value,
            from: from.value,
            to: to.value,
        }));
        registerChikaraReset(dt, () => {
            quiet = true;
            logic.value = logics[0][0];
            value.value = '';
            from.value = '';
            to.value = '';
            singlePicker?.clear();
            rangePicker?.clear();
            show();
            quiet = false;
        });
        registerChikaraActive(dt, () => {
            if (logic.value === 'empty' || logic.value === 'notEmpty') {
                return true;
            }

            if (logic.value === 'between') {
                return from.value !== '' || to.value !== '';
            }

            return value.value !== '';
        });
        dt.on('preXhr.DT', (_event, _settings, data) => {
            const index = this.idx();
            const column = data.columns?.[index];
            if (!column) {
                return;
            }
            const control = column.columnControl || {};
            const between = logic.value === 'between';
            const hasRange = between && (from.value !== '' || to.value !== '');
            control.search = {
                value: hasRange ? 'range' : (between ? '' : value.value),
                logic: between ? 'equal' : logic.value,
                type: date ? 'date' : (text ? 'text' : 'num'),
            };
            if (hasRange) {
                control.range = { from: from.value, to: to.value };
            } else {
                delete control.range;
            }
            column.columnControl = control;
        });
        return root;
    },
};

DataTable.ColumnControl.content.chikaraList = {
    defaults: {
        options: [],
    },
    init(config) {
        const dt = this.dt();
        const catalog = tableCatalog(dt.table().node());
        const options = config.options || [];
        const selected = new Set();
        const root = document.createElement('div');
        root.className = 'chikara-compare chikara-list';
        const logicRow = document.createElement('div');
        logicRow.className = 'chikara-compare-logic';
        const valuesRow = document.createElement('div');
        valuesRow.className = 'chikara-compare-values chikara-list-values';
        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'form-select form-select-sm';
        const menu = document.createElement('div');
        menu.className = 'chikara-list-menu';
        menu.hidden = true;

        options.forEach((option) => {
            const choice = document.createElement('label');
            const box = document.createElement('input');
            box.type = 'checkbox';
            box.value = String(option.value);
            choice.append(box, document.createTextNode(option.label));
            box.addEventListener('change', () => {
                if (box.checked) {
                    selected.add(box.value);
                } else {
                    selected.delete(box.value);
                }
                render();
                dt.draw();
            });
            menu.append(choice);
        });

        const render = () => {
            const chosen = options.filter((option) => selected.has(String(option.value)));
            toggle.textContent = chosen.length === 0
                ? catalog.all
                : (chosen.length === 1
                    ? catalog.selected_one
                    : String(catalog.selected_many).replace(':count', String(chosen.length)));
            valuesRow.textContent = chosen.map((option) => option.label).join(', ');
        };

        const place = () => {
            const box = toggle.getBoundingClientRect();
            menu.style.top = `${box.bottom}px`;
            menu.style.left = `${box.left}px`;
            menu.style.minWidth = `${box.width}px`;
        };

        toggle.addEventListener('click', (event) => {
            event.stopPropagation();
            const opening = menu.hidden;
            document.querySelectorAll('.chikara-list-menu').forEach((node) => {
                node.hidden = true;
            });
            menu.hidden = !opening;
            if (opening) {
                place();
            }
        });

        document.addEventListener('click', (event) => {
            if (!menu.contains(event.target)) {
                menu.hidden = true;
            }
        });

        window.addEventListener('scroll', () => {
            menu.hidden = true;
        }, true);

        const saved = savedChikaraFilter(dt, this.idx());
        if (Array.isArray(saved?.list)) {
            saved.list.forEach((item) => {
                const value = String(item);
                if (options.some((option) => String(option.value) === value)) {
                    selected.add(value);
                }
            });
            menu.querySelectorAll('input').forEach((box) => {
                box.checked = selected.has(box.value);
            });
        }

        document.body.append(menu);
        logicRow.append(toggle);
        root.append(logicRow, valuesRow);
        render();
        rememberChikaraFilter(dt, this.idx(), () => ({ list: [...selected] }));
        registerChikaraReset(dt, () => {
            selected.clear();
            menu.querySelectorAll('input').forEach((box) => {
                box.checked = false;
            });
            menu.hidden = true;
            render();
        });
        registerChikaraActive(dt, () => selected.size > 0);

        dt.on('preXhr.DT', (_event, _settings, data) => {
            const index = this.idx();
            const column = data.columns?.[index];
            if (!column) {
                return;
            }
            column.columnControl = selected.size === 0
                ? {}
                : { list: Object.assign({}, [...selected]) };
        });

        return root;
    },
};

$(document).ajaxError((_event, jqxhr) => {
    if (jqxhr.status === 401 && window.chikara?.loginUrl) {
        window.location.assign(window.chikara.loginUrl);
    }
});

// ColumnControl asks for a second header row, but does not insert it here.
// The row has to exist before DataTables reads the header.
$(window).on('i18n.dt', (event, settings) => {
    const api = new $.fn.dataTable.Api(settings);
    const header = api.table().header();
    const needsRow = [...api.columns().toArray().flat()].some((index) => {
        const control = settings.columns[index]?.columnControl;

        return Array.isArray(control) && control.some((item) => item?.target === 1);
    });

    if (!needsRow || header.querySelectorAll('tr')[1]) {
        return;
    }

    const row = document.createElement('tr');
    row.setAttribute('data-dt-order', 'disable');

    api.columns().every(() => {
        row.appendChild(document.createElement('td'));
    });

    header.appendChild(row);
});

function chikaraTableLayout(paging, hidePaging) {
    const controlsStart = ['pageLength', 'buttons'];

    if (hidePaging || paging === 'bottom') {
        return {
            topStart: controlsStart,
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: hidePaging ? null : 'paging',
        };
    }

    return {
        top2Start: controlsStart,
        top2End: 'search',
        topEnd: 'paging',
        bottomStart: 'info',
        bottomEnd: paging === 'both' ? 'paging' : null,
    };
}

function initChikaraTable(element) {
    if (element.dataset.chikaraReady === '1') {
        return;
    }

    element.dataset.chikaraReady = '1';

    const columns = JSON.parse(element.dataset.chikaraColumns || '[]');
    const language = tableLanguage(tableCatalog(element));
    const filters = JSON.parse(element.dataset.chikaraFilters || '[]');

    columns.forEach((column) => {
        const filter = filters.find((item) => item.name === column.name);

        if (!filter) {
            return;
        }

        if (filter.type === 'list') {
            column.columnControl = [{
                target: 1,
                content: [{
                    extend: 'chikaraList',
                    options: filter.options || [],
                }],
            }];

            return;
        }

        if (filter.type === 'number' || filter.type === 'date') {
            column.columnControl = [{
                target: 1,
                content: [{
                    extend: 'chikaraCompare',
                    input: filter.type,
                    placeholder: filter.placeholder || '',
                }],
            }];

            return;
        }

        if (filter.type === 'text') {
            column.columnControl = [{
                target: 1,
                content: [{
                    extend: 'chikaraCompare',
                    input: 'text',
                    placeholder: filter.placeholder || '',
                }],
            }];
        }
    });

    const editors = JSON.parse(element.dataset.chikaraEditors || '[]');

    columns.forEach((column) => {
        const editor = editors.find((item) => item.name === column.name);

        if (!editor) {
            return;
        }

        column.className = `${column.className || ''} chikara-inline-cell`.trim();
        column.render = (data, type, row) => {
            if (type !== 'display') {
                const rawKey = `${editor.name}__chikara_raw`;

                return row && Object.hasOwn(row, rawKey) ? (row[rawKey] ?? '') : (data ?? '');
            }

            return inlineCell(element, editor, data, row);
        };
    });

    const hasServerActions = columns.some((column) => String(column.className || '').split(/\s+/).includes('chikara-actions'));

    if (!hasServerActions && (element.dataset.chikaraEdit || element.dataset.chikaraShow || element.dataset.chikaraDestroy)) {
        columns.push({
            data: 'id',
            title: element.dataset.chikaraActionsLabel,
            orderable: false,
            searchable: false,
            className: `${element.dataset.chikaraActionsStart === '1' ? 'text-start' : 'text-end'} text-nowrap chikara-actions chikara-no-export chikara-no-print`,
            render: (_data, _type, row) => actions(element, row),
        });
    }

    const scroll = element.dataset.chikaraScroll === '1';
    const responsive = element.dataset.chikaraResponsive === '1';
    const paging = element.dataset.chikaraPaging === 'top' || element.dataset.chikaraPaging === 'both'
        ? element.dataset.chikaraPaging
        : 'bottom';

    const table = new DataTable(element, {
        serverSide: true,
        processing: true,
        stateSave: true,
        stateDuration: 0,
        searchDelay: 400,
        scrollX: !responsive,
        ...(responsive ? { responsive: true } : {}),
        ...(scroll && !responsive ? {
            scrollY: '40vh',
            scrollCollapse: true,
            scroller: true,
        } : {}),
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
        ajax: {
            url: element.dataset.chikaraUrl,
            type: 'POST',
            cache: true,
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
        },
        columns,
        language,
        stateSaveParams: (_settings, data) => {
            data.chikara = 6;
        },
        stateLoadParams: (_settings, data) => data.chikara === 6 && Array.isArray(data.columns) && data.columns.length === columns.length,
        layout: chikaraTableLayout(paging, scroll && !responsive),
        preDrawCallback() {
            refreshChikaraFilterCount(new DataTable.Api(this));
        },
        buttons: [
            ...(element.dataset.chikaraExport === '1' ? [
                { extend: 'copy', exportOptions: { columns: ':visible:not(.chikara-no-export)', orthogonal: 'export' } },
                { extend: 'csv', exportOptions: { columns: ':visible:not(.chikara-no-export)', orthogonal: 'export' } },
                { extend: 'excel', exportOptions: { columns: ':visible:not(.chikara-no-export)', orthogonal: 'export' } },
                { extend: 'print', exportOptions: { columns: ':visible:not(.chikara-no-print)', orthogonal: 'export' } },
            ] : []),
            ...(element.dataset.chikaraColvis === '0' ? [] : ['colvis']),
            ...(filters.length === 0 ? [] : [{
                text: element.dataset.chikaraResetLabel || 'Azzera filtri',
                className: 'chikara-reset-filters',
                init(dt) {
                    dt.settings()[0].chikaraResetLabel = element.dataset.chikaraResetLabel || 'Azzera filtri';
                },
                action(_event, dt) {
                    (dt.settings()[0].chikaraResets || []).forEach((reset) => reset());
                    dt.draw();
                },
            }]),
        ],
    });

    refreshChikaraFilterCount(table);

    if (scroll && !responsive) {
        const scroller = () => table.settings()[0]?.scroller;

        const fitScroller = () => {
            const container = table.table().container();
            const body = container?.querySelector('.dt-scroll-body');

            if (!body?.isConnected) {
                return;
            }

            const footer = container.querySelector('.dt-layout-row:last-child')?.offsetHeight ?? 0;
            const available = window.innerHeight - body.getBoundingClientRect().top - footer - 16;
            const height = `${Math.max(available, 240)}px`;

            body.style.height = height;
            body.style.maxHeight = height;
            table.columns.adjust();
            scroller()?.measure(false);
        };

        // The saved cursor is in pixels. Body height moves from 40vh to the window
        // height after the first draw: recompute the cursor on the saved row and
        // redraw that block, otherwise the scrollbar returns and the rows do not.
        const showSavedRow = () => {
            const saved = table.state.loaded()?.scroller;
            const engine = scroller();

            if (!engine || !Number.isFinite(saved?.topRow) || !engine.s.heights.row) {
                return;
            }

            engine.s.topRowFloat = saved.topRow;
            engine.s.baseRowTop = Number.isFinite(saved.baseRowTop) ? saved.baseRowTop : saved.topRow;
            engine.s.baseScrollTop = engine.s.baseRowTop * engine.s.heights.row;
            saved.scrollTop = engine._domain('physicalToVirtual', engine.s.topRowFloat * engine.s.heights.row);
            engine.s.scrollType = 'jump';
            engine.s.lastScrollTop = saved.scrollTop;
            engine._draw();
            engine.dom.scroller.scrollTop(saved.scrollTop);
        };

        let aligned = false;

        fitScroller();
        table.on('draw', () => {
            if (aligned) {
                return;
            }

            fitScroller();

            const info = table.page.info();
            const engine = scroller();

            if (!engine || !Number.isFinite(table.state.loaded()?.scroller?.topRow) || info.recordsDisplay === 0) {
                aligned = true;

                return;
            }

            if (table.page.len() !== info.length) {
                aligned = true;
                table.one('draw', showSavedRow);
                table.draw(false);

                return;
            }

            showSavedRow();
            aligned = true;
        });
        window.addEventListener('resize', () => {
            fitScroller();
            scroller()?.measure(true);
        });
    }

    table.on('preDraw', () => {
        table.table().container()?.querySelectorAll('[data-chikara-inline-picker]').forEach((input) => {
            input._flatpickr?.destroy();
        });
    });

}

window.chikaraInitTables = function (root) {
    (root || document).querySelectorAll('[data-chikara-table]').forEach((element) => {
        initChikaraTable(element);
    });
};

window.chikaraInitTables(document);

function chikaraTableElement(node) {
    const table = node.closest('table');

    return table?.closest('.dt-container')?.querySelector('[data-chikara-table]') || table;
}

document.addEventListener('click', (event) => {
    const toggle = event.target instanceof Element ? event.target.closest('.chikara-inline-toggle') : null;

    if (!toggle) {
        return;
    }

    const cell = toggle.closest('[data-chikara-inline]');
    const element = chikaraTableElement(toggle);

    if (!cell || !element || cell.dataset.chikaraSaving === '1') {
        return;
    }

    event.preventDefault();

    const table = $(toggle.closest('table')).DataTable();

    if (cell.dataset.chikaraSurface === '1') {
        openSurface(element, table, cell);

        return;
    }

    if (cell.dataset.chikaraSurface === 'inline') {
        if (cell.classList.contains('is-editing')) {
            saveSurfaceInline(element, table, cell);
        } else {
            openSurfaceInline(element, table, cell);
        }

        return;
    }

    if (cell.classList.contains('is-editing')) {
        saveInline(element, table, cell);
    } else {
        openInline(cell);
    }
});

document.addEventListener('keydown', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const cell = target?.closest('[data-chikara-inline]') ?? null;
    const surfaceInline = cell?.dataset.chikaraSurface === 'inline';
    const input = target?.closest('[data-chikara-inline-input]')
        || (surfaceInline ? target.closest('[data-chikara-editor-input]') : null);

    if (!input || !cell) {
        return;
    }

    const element = chikaraTableElement(input);

    if (!element) {
        return;
    }

    if (event.key === 'Escape') {
        event.preventDefault();

        if (surfaceInline) {
            closeSurfaceInline(cell);
        } else {
            closeInline(cell, true);
        }

        return;
    }

    if (event.key === 'Enter' && input.tagName !== 'TEXTAREA') {
        event.preventDefault();
        const table = $(toggleTable(input)).DataTable();

        if (surfaceInline) {
            saveSurfaceInline(element, table, cell);
        } else {
            saveInline(element, table, cell);
        }
    }
});

function toggleTable(node) {
    return node.closest('table');
}

document.addEventListener('submit', (event) => {
    const form = event.target instanceof Element ? event.target.closest('form[data-chikara-delete]') : null;
    const element = form ? chikaraTableElement(form) : null;

    if (form && element && !window.confirm(element.dataset.chikaraConfirm || '')) {
        event.preventDefault();
    }
});

function actions(element, row) {
    const id = encodeURIComponent(row.id);
    const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const parts = [];

    if (element.dataset.chikaraShow) {
        parts.push(`<a class="btn btn-sm btn-outline-secondary" href="${element.dataset.chikaraShow.replace('__ID__', id)}">${element.dataset.chikaraShowLabel}</a>`);
    }

    if (element.dataset.chikaraEdit) {
        parts.push(`<a class="btn btn-sm btn-outline-primary" href="${element.dataset.chikaraEdit.replace('__ID__', id)}">${element.dataset.chikaraEditLabel}</a>`);
    }

    if (element.dataset.chikaraDestroy) {
        parts.push(`<form data-chikara-delete method="POST" action="${element.dataset.chikaraDestroy.replace('__ID__', id)}" class="d-inline"><input type="hidden" name="_token" value="${token}"><input type="hidden" name="_method" value="DELETE"><button class="btn btn-sm btn-outline-danger" type="submit">${element.dataset.chikaraDeleteLabel}</button></form>`);
    }

    const justify = element.dataset.chikaraActionsStart === '1' ? 'justify-content-start' : 'justify-content-end';

    return `<div class="d-flex ${justify} flex-nowrap gap-1">${parts.join('')}</div>`;
}

function escapeInline(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;');
}

function inlineInputValue(editor, data) {
    if (data == null) {
        return '';
    }

    const text = String(data);

    if (editor.type === 'date') {
        return text.match(/^(\d{4}-\d{2}-\d{2})/)?.[1] ?? '';
    }

    if (editor.type === 'datetime') {
        const match = text.match(/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/);

        return match ? `${match[1]}T${match[2]}` : '';
    }

    if (editor.type === 'time') {
        return text.match(/(\d{2}:\d{2})/)?.[1] ?? '';
    }

    if (editor.type === 'boolean') {
        return data === true || data === 1 || data === '1' ? '1' : '0';
    }

    return text;
}

function inlineShownValue(editor, data) {
    if (data == null || data === '') {
        return '';
    }

    if (editor.type === 'select' || editor.type === 'boolean') {
        const current = editor.type === 'boolean' ? inlineInputValue(editor, data) : String(data);
        const option = (editor.options || []).find((item) => item.value === current);

        return option ? option.label : current;
    }

    return String(data);
}

function inlineControl(editor, value) {
    if (editor.type === 'select' || editor.type === 'boolean') {
        const choices = editor.nullable ? [{ value: '', label: '' }, ...(editor.options || [])] : (editor.options || []);
        const options = choices.map((option) => {
            const selected = option.value === value ? ' selected' : '';

            return `<option value="${escapeInline(option.value)}"${selected}>${escapeInline(option.label)}</option>`;
        }).join('');

        return `<select class="form-select" data-chikara-inline-input>${options}</select>`;
    }

    if (editor.type === 'textarea') {
        return `<textarea class="form-control" rows="2" data-chikara-inline-input>${escapeInline(value)}</textarea>`;
    }

    if (editor.type === 'date' || editor.type === 'datetime') {
        return `<input class="form-control" type="text" value="${escapeInline(value)}" data-chikara-inline-input data-chikara-inline-picker="${editor.type}" autocomplete="off">`;
    }

    const types = { number: 'number', time: 'time' };
    const inputType = types[editor.type] || 'text';
    const step = editor.type === 'number' ? ' step="any"' : '';
    const max = editor.max ? ` maxlength="${Number(editor.max)}"` : '';

    return `<input class="form-control" type="${inputType}" value="${escapeInline(value)}"${step}${max} data-chikara-inline-input>`;
}

function sameStored(left, right) {
    if (Object.is(left, right)) {
        return true;
    }

    if (left == null || right == null) {
        return left == null && right == null;
    }

    return String(left) === String(right);
}

function shownMarkup(value, html) {
    const text = value == null ? '' : String(value);

    if (html) {
        return text;
    }

    return escapeInline(text);
}

function inlineCell(element, editor, data, row) {
    const rawKey = `${editor.name}__chikara_raw`;
    const hasRaw = row && Object.hasOwn(row, rawKey);
    const source = hasRaw ? row[rawKey] : data;
    const value = inlineInputValue(editor, source);
    const rewritten = hasRaw && !sameStored(data, source);
    const shown = rewritten ? data : inlineShownValue(editor, hasRaw ? data : source);
    const markup = shownMarkup(shown, rewritten);
    const pencil = `<button type="button" class="chikara-inline-toggle" aria-pressed="false" aria-label="${escapeInline(element.dataset.chikaraEditValue || '')}"><i class="ti ti-pencil"></i></button>`;

    if (editor.type === 'surface' && editor.surface === 'inline') {
        return `<div class="chikara-inline" data-chikara-inline="${escapeInline(editor.name)}" data-chikara-id="${escapeInline(row.id)}" data-chikara-surface="inline"><span class="chikara-inline-value">${markup}</span><span class="chikara-inline-control"></span><div class="chikara-inline-error" hidden></div>${pencil}</div>`;
    }

    if (editor.type === 'surface') {
        return `<div class="chikara-inline" data-chikara-inline="${escapeInline(editor.name)}" data-chikara-id="${escapeInline(row.id)}" data-chikara-surface="1"><span class="chikara-inline-value">${markup}</span>${pencil}</div>`;
    }

    return `<div class="chikara-inline" data-chikara-inline="${escapeInline(editor.name)}" data-chikara-id="${escapeInline(row.id)}"><span class="chikara-inline-value">${markup}</span><span class="chikara-inline-control">${inlineControl(editor, value)}<div class="chikara-inline-error" hidden></div></span>${pencil}</div>`;
}

function openInline(cell) {
    const input = cell.querySelector('[data-chikara-inline-input]');
    cell.dataset.chikaraOriginal = input?.value ?? '';
    cell.classList.add('is-editing');
    setInlineToggle(cell, true);
    const picker = attachInlinePicker(cell);
    const focusTarget = picker?.altInput || cell.querySelector('[data-chikara-inline-input]');
    focusTarget?.focus();
    picker?.open();
}

function attachInlinePicker(cell) {
    const input = cell.querySelector('[data-chikara-inline-input]');
    const kind = input?.dataset.chikaraInlinePicker;

    if (!input || (kind !== 'date' && kind !== 'datetime')) {
        return null;
    }

    if (input._flatpickr) {
        return input._flatpickr;
    }

    const datetime = kind === 'datetime';
    const picker = flatpickr(input, {
        locale: calendarLocale(),
        altInput: true,
        altFormat: calendarAltFormat(datetime),
        dateFormat: datetime ? 'Y-m-d\\TH:i' : 'Y-m-d',
        enableTime: datetime,
        time_24hr: true,
        allowInput: false,
        disableMobile: true,
        appendTo: document.body,
    });
    picker.altInput?.setAttribute('data-chikara-inline-input', '');

    return picker;
}

function setInlineToggle(cell, editing) {
    const toggle = cell.querySelector('.chikara-inline-toggle');
    const icon = toggle?.querySelector('i');
    const table = cell.closest('[data-chikara-table]');

    toggle?.setAttribute('aria-pressed', editing ? 'true' : 'false');

    if (editing) {
        if (toggle && table?.dataset.chikaraDoneEditing) {
            toggle.setAttribute('aria-label', table.dataset.chikaraDoneEditing);
        }

        icon?.classList.remove('ti-pencil');
        icon?.classList.add('ti-pencil-off');

        return;
    }

    if (toggle && table?.dataset.chikaraEditValue) {
        toggle.setAttribute('aria-label', table.dataset.chikaraEditValue);
    }

    icon?.classList.remove('ti-pencil-off');
    icon?.classList.add('ti-pencil');
}

function writeSavedInlineValue(table, cell, payload, input) {
    const returned = payload.data?.[cell.dataset.chikaraInline];
    const rowData = table.row(cell.closest('tr')).data();
    const rawKey = `${cell.dataset.chikaraInline}__chikara_raw`;
    const hasRaw = payload.data && Object.hasOwn(payload.data, rawKey);

    if (rowData) {
        rowData[cell.dataset.chikaraInline] = returned;

        if (hasRaw) {
            rowData[rawKey] = payload.data[rawKey];
        }
    }

    const valueNode = cell.querySelector('.chikara-inline-value');

    if (valueNode) {
        const shaped = hasRaw && !sameStored(returned, payload.data[rawKey]);

        if (shaped) {
            valueNode.innerHTML = shownMarkup(returned, true);
        } else if (input?.tagName === 'SELECT') {
            valueNode.textContent = input.selectedOptions[0]?.textContent ?? '';
        } else {
            valueNode.textContent = returned == null ? '' : String(returned);
        }
    }
}

function closeInline(cell, restore) {
    const input = cell.querySelector('[data-chikara-inline-input]');
    const picker = input?._flatpickr;

    if (restore && input && Object.hasOwn(cell.dataset, 'chikaraOriginal')) {
        if (picker) {
            if (cell.dataset.chikaraOriginal === '') {
                picker.clear();
            } else {
                picker.setDate(cell.dataset.chikaraOriginal, false);
            }
        } else {
            input.value = cell.dataset.chikaraOriginal;
        }
    }

    picker?.close();

    cell.classList.remove('is-editing');
    setInlineToggle(cell, false);
    const error = cell.querySelector('.chikara-inline-error');

    if (error) {
        error.hidden = true;
        error.textContent = '';
    }
}

async function saveInline(element, table, cell) {
    const input = cell.querySelector('[data-chikara-inline-input]');
    const error = cell.querySelector('.chikara-inline-error');
    const url = element.dataset.chikaraInline?.replace('__ID__', encodeURIComponent(cell.dataset.chikaraId || ''));

    if (!input || !url) {
        return;
    }

    cell.dataset.chikaraSaving = '1';

    try {
        const response = await fetch(url, {
            method: 'PATCH',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                column: cell.dataset.chikaraInline,
                value: input.value,
            }),
        });

        if (response.status === 401 && window.chikara?.loginUrl) {
            window.location.assign(window.chikara.loginUrl);

            return;
        }

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const message = payload.errors?.value?.[0] || payload.message || element.dataset.chikaraInlineFailed || '';

            if (error) {
                error.hidden = false;
                error.textContent = message;
            }

            return;
        }

        writeSavedInlineValue(table, cell, payload, input);
        closeInline(cell);
    } catch {
        if (error) {
            error.hidden = false;
            error.textContent = element.dataset.chikaraInlineFailed || '';
        }
    } finally {
        delete cell.dataset.chikaraSaving;
    }
}

const surfaceState = {
    element: null,
    table: null,
    editor: null,
    id: '',
    pane: null,
};

function surfaceHost(element) {
    let host = document.getElementById('chikara-surface');

    if (host) {
        return host;
    }

    host = document.createElement('div');
    host.id = 'chikara-surface';
    host.innerHTML = `
        <div class="modal fade" data-chikara-surface-modal tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title h5" data-chikara-surface-title></h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="${escapeInline(element.dataset.chikaraClose || '')}"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger" data-chikara-surface-error hidden></div>
                        <div class="chikara-surface-body" data-chikara-surface-body></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">${escapeInline(element.dataset.chikaraClose || '')}</button>
                        <button type="button" class="btn btn-primary" data-chikara-surface-save>${escapeInline(element.dataset.chikaraSave || '')}</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="offcanvas" data-chikara-surface-offcanvas tabindex="-1" aria-hidden="true">
            <div class="offcanvas-header">
                <h2 class="offcanvas-title h5" data-chikara-surface-title></h2>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="${escapeInline(element.dataset.chikaraClose || '')}"></button>
            </div>
            <div class="offcanvas-body d-flex flex-column gap-3">
                <div class="alert alert-danger" data-chikara-surface-error hidden></div>
                <div class="chikara-surface-body" data-chikara-surface-body></div>
                <div class="d-flex justify-content-end gap-2 mt-auto">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="offcanvas">${escapeInline(element.dataset.chikaraClose || '')}</button>
                    <button type="button" class="btn btn-primary" data-chikara-surface-save>${escapeInline(element.dataset.chikaraSave || '')}</button>
                </div>
            </div>
        </div>`;
    document.body.appendChild(host);
    host.querySelectorAll('[data-chikara-surface-save]').forEach((button) => {
        button.addEventListener('click', () => {
            saveSurface();
        });
    });
    host.querySelector('[data-chikara-surface-modal]')?.addEventListener('hidden.bs.modal', (event) => {
        releaseSurface(event.currentTarget);
    });
    host.querySelector('[data-chikara-surface-offcanvas]')?.addEventListener('hidden.bs.offcanvas', (event) => {
        releaseSurface(event.currentTarget);
    });

    return host;
}

function surfaceDetail(pane, name, label, value) {
    return {
        name,
        label,
        pane,
        input: pane.querySelector('[data-chikara-editor-input]'),
        value,
    };
}

function booleanChoice(stored) {
    if (stored === true || stored === 1 || stored === '1') {
        return '1';
    }

    if (stored === false || stored === 0 || stored === '0') {
        return '0';
    }

    return null;
}

function writeSurfaceInput(input, stored) {
    if (!input) {
        return;
    }

    const kind = input.dataset.chikaraPicker;

    if (kind === 'date' || kind === 'datetime' || input.type === 'time') {
        input.value = inlineInputValue({ type: kind || 'time' }, stored);

        return;
    }

    const choice = booleanChoice(stored);

    if (input.tagName === 'SELECT' && choice !== null && [...input.options].some((option) => option.value === choice)) {
        input.value = choice;

        return;
    }

    input.value = stored == null ? '' : String(stored);
}

function destroySurfacePickers(root) {
    root?.querySelectorAll('[data-chikara-picker]').forEach((input) => {
        input._flatpickr?.destroy();
    });
}

function attachSurfacePickers(root) {
    root?.querySelectorAll('[data-chikara-picker]').forEach((input) => {
        const kind = input.dataset.chikaraPicker;

        if (kind !== 'date' && kind !== 'datetime') {
            return;
        }

        if (input._flatpickr) {
            return;
        }

        const datetime = kind === 'datetime';

        flatpickr(input, {
            locale: calendarLocale(),
            altInput: true,
            altFormat: calendarAltFormat(datetime),
            dateFormat: datetime ? 'Y-m-d\\TH:i' : 'Y-m-d',
            enableTime: datetime,
            time_24hr: true,
            allowInput: false,
            disableMobile: true,
            appendTo: document.body,
        });
    });
}

function openSurfaceInline(element, table, cell) {
    const editors = JSON.parse(element.dataset.chikaraEditors || '[]');
    const editor = editors.find((item) => item.name === cell.dataset.chikaraInline);

    if (!editor) {
        return;
    }

    const row = table.row(cell.closest('tr')).data() || {};
    const rawKey = `${editor.name}__chikara_raw`;
    const stored = Object.hasOwn(row, rawKey) ? row[rawKey] : row[editor.name];
    const storedText = stored == null ? '' : String(stored);
    const control = cell.querySelector('.chikara-inline-control');

    if (control) {
        destroySurfacePickers(control);
        control.innerHTML = editor.body || '';
    }

    const input = cell.querySelector('[data-chikara-editor-input]');
    writeSurfaceInput(input, stored);

    cell.classList.add('is-editing');
    setInlineToggle(cell, true);
    attachSurfacePickers(control);
    cell.dispatchEvent(new CustomEvent('chikara-inline-open', {
        bubbles: true,
        detail: surfaceDetail(cell, editor.name, editor.label || editor.name, storedText),
    }));
    (input?._flatpickr?.altInput || input)?.focus();
}

function closeSurfaceInline(cell) {
    const input = cell.querySelector('[data-chikara-editor-input]');
    const detail = surfaceDetail(cell, cell.dataset.chikaraInline || '', '', input?.value ?? '');
    const control = cell.querySelector('.chikara-inline-control');
    const error = cell.querySelector('.chikara-inline-error');

    cell.classList.remove('is-editing');
    destroySurfacePickers(control);

    if (control) {
        control.innerHTML = '';
    }

    setInlineToggle(cell, false);

    if (error) {
        error.hidden = true;
        error.textContent = '';
    }

    cell.dispatchEvent(new CustomEvent('chikara-inline-close', {
        bubbles: true,
        detail,
    }));
}

async function saveSurfaceInline(element, table, cell) {
    if (cell.dataset.chikaraSaving === '1') {
        return;
    }

    const input = cell.querySelector('[data-chikara-editor-input]');
    const error = cell.querySelector('.chikara-inline-error');
    const editors = JSON.parse(element.dataset.chikaraEditors || '[]');
    const editor = editors.find((item) => item.name === cell.dataset.chikaraInline);
    const name = editor?.name || cell.dataset.chikaraInline || '';
    const label = editor?.label || name;

    cell.dispatchEvent(new CustomEvent('chikara-inline-sync', {
        bubbles: true,
        detail: surfaceDetail(cell, name, label, input?.value ?? ''),
    }));

    const value = input?.value ?? '';
    const url = element.dataset.chikaraInline?.replace('__ID__', encodeURIComponent(cell.dataset.chikaraId || ''));

    if (!url) {
        return;
    }

    cell.dataset.chikaraSaving = '1';

    try {
        const response = await fetch(url, {
            method: 'PATCH',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                column: name,
                value,
            }),
        });

        if (response.status === 401 && window.chikara?.loginUrl) {
            window.location.assign(window.chikara.loginUrl);

            return;
        }

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            if (error) {
                error.hidden = false;
                error.textContent = payload.errors?.value?.[0] || payload.message || element.dataset.chikaraInlineFailed || '';
            }

            return;
        }

        writeSavedInlineValue(table, cell, payload, input);
        closeSurfaceInline(cell);
    } catch {
        if (error) {
            error.hidden = false;
            error.textContent = element.dataset.chikaraInlineFailed || '';
        }
    } finally {
        delete cell.dataset.chikaraSaving;
    }
}

function releaseSurface(pane) {
    const name = pane.dataset.chikaraSurfaceName || '';
    const detail = surfaceDetail(pane, name, '', pane.querySelector('[data-chikara-editor-input]')?.value ?? '');

    destroySurfacePickers(pane);
    pane.dispatchEvent(new CustomEvent('chikara-inline-close', {
        bubbles: true,
        detail,
    }));
    delete pane.dataset.chikaraSurfaceName;
}

function openSurface(element, table, cell) {
    const editors = JSON.parse(element.dataset.chikaraEditors || '[]');
    const editor = editors.find((item) => item.name === cell.dataset.chikaraInline);

    if (!editor) {
        return;
    }

    const row = table.row(cell.closest('tr')).data() || {};
    const rawKey = `${editor.name}__chikara_raw`;
    const stored = Object.hasOwn(row, rawKey) ? row[rawKey] : row[editor.name];
    const host = surfaceHost(element);
    const modal = host.querySelector('[data-chikara-surface-modal]');
    const canvas = host.querySelector('[data-chikara-surface-offcanvas]');
    const pane = editor.surface === 'offcanvas' ? canvas : modal;
    const body = pane.querySelector('[data-chikara-surface-body]');
    const error = pane.querySelector('[data-chikara-surface-error]');
    const title = pane.querySelector('[data-chikara-surface-title]');

    if (title) {
        title.textContent = editor.label || editor.name;
    }

    if (error) {
        error.hidden = true;
        error.textContent = '';
    }

    if (body) {
        destroySurfacePickers(body);
        body.innerHTML = editor.body || '';
    }

    const input = body?.querySelector('[data-chikara-editor-input]');
    writeSurfaceInput(input, stored);
    attachSurfacePickers(body);

    const dialog = modal.querySelector('.modal-dialog');
    dialog.className = `modal-dialog modal-dialog-scrollable${editor.size ? ` modal-${editor.size}` : ''}`;
    canvas.classList.remove('offcanvas-start', 'offcanvas-end');
    canvas.classList.add(editor.side === 'start' ? 'offcanvas-start' : 'offcanvas-end');

    if (typeof editor.width === 'string' && editor.width !== '') {
        canvas.style.setProperty('--bs-offcanvas-width', editor.width);
    } else {
        canvas.style.removeProperty('--bs-offcanvas-width');
    }

    surfaceState.element = element;
    surfaceState.table = table;
    surfaceState.editor = editor;
    surfaceState.id = cell.dataset.chikaraId || '';
    surfaceState.pane = pane;
    pane.dataset.chikaraSurfaceName = editor.name;

    const storedText = stored == null ? '' : String(stored);

    pane.dispatchEvent(new CustomEvent('chikara-inline-open', {
        bubbles: true,
        detail: surfaceDetail(pane, editor.name, editor.label || editor.name, storedText),
    }));

    if (editor.surface === 'offcanvas') {
        Modal.getInstance(modal)?.hide();
        Offcanvas.getOrCreateInstance(canvas).show();
    } else {
        Offcanvas.getInstance(canvas)?.hide();
        Modal.getOrCreateInstance(modal).show();
    }
}

async function saveSurface() {
    const { element, table, editor, id, pane } = surfaceState;

    if (!element || !table || !editor || !pane || pane.dataset.chikaraSaving === '1') {
        return;
    }

    const input = pane.querySelector('[data-chikara-editor-input]');
    const error = pane.querySelector('[data-chikara-surface-error]');
    const url = element.dataset.chikaraInline?.replace('__ID__', encodeURIComponent(id));

    pane.dispatchEvent(new CustomEvent('chikara-inline-sync', {
        bubbles: true,
        detail: surfaceDetail(pane, editor.name, editor.label || editor.name, input?.value ?? ''),
    }));

    const value = input?.value ?? '';

    if (!url) {
        return;
    }

    pane.dataset.chikaraSaving = '1';

    try {
        const response = await fetch(url, {
            method: 'PATCH',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                column: editor.name,
                value,
            }),
        });

        if (response.status === 401 && window.chikara?.loginUrl) {
            window.location.assign(window.chikara.loginUrl);

            return;
        }

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            if (error) {
                error.hidden = false;
                error.textContent = payload.errors?.value?.[0] || payload.message || element.dataset.chikaraInlineFailed || '';
            }

            return;
        }

        if (editor.surface === 'offcanvas') {
            Offcanvas.getInstance(pane)?.hide();
        } else {
            Modal.getInstance(pane)?.hide();
        }

        table.ajax.reload(null, false);
    } catch {
        if (error) {
            error.hidden = false;
            error.textContent = element.dataset.chikaraInlineFailed || '';
        }
    } finally {
        delete pane.dataset.chikaraSaving;
    }
}
