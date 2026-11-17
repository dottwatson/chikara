import './jquery.js';
import $ from 'jquery';
import { Modal, Offcanvas } from 'bootstrap';
import DataTable from 'datatables.net-bs5';
import 'datatables.net-buttons-bs5';
import 'datatables.net-buttons/js/buttons.html5';
import 'datatables.net-buttons/js/buttons.print';
import 'datatables.net-buttons/js/buttons.colVis';
import 'datatables.net-columncontrol-bs5';
import flatpickr from 'flatpickr';
import jszip from 'jszip';

window.JSZip = jszip;

let calendarLocaleCache;

function calendarLocale() {
    if (calendarLocaleCache !== undefined) {
        return calendarLocaleCache;
    }

    const locale = document.documentElement.lang;

    if (!locale) {
        calendarLocaleCache = undefined;

        return undefined;
    }

    const names = (options, count, dateAt) => Array.from({ length: count }, (_, index) => new Intl.DateTimeFormat(locale, {
        ...options,
        timeZone: 'UTC',
    }).format(dateAt(index)));
    let firstDay = 1;

    try {
        const week = new Intl.Locale(locale).weekInfo;

        if (week && Number.isInteger(week.firstDay)) {
            firstDay = week.firstDay === 7 ? 0 : week.firstDay;
        }
    } catch (error) {
        firstDay = 1;
    }

    calendarLocaleCache = {
        firstDayOfWeek: firstDay,
        weekdays: {
            shorthand: names({ weekday: 'short' }, 7, (index) => new Date(Date.UTC(2020, 5, 7 + index))),
            longhand: names({ weekday: 'long' }, 7, (index) => new Date(Date.UTC(2020, 5, 7 + index))),
        },
        months: {
            shorthand: names({ month: 'short' }, 12, (index) => new Date(Date.UTC(2020, index, 15))),
            longhand: names({ month: 'long' }, 12, (index) => new Date(Date.UTC(2020, index, 15))),
        },
        time_24hr: true,
    };

    return calendarLocaleCache;
}

function calendarAltFormat(withTime) {
    const sample = new Intl.DateTimeFormat(document.documentElement.lang || undefined, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(2001, 1, 3)));
    const date = sample.replace('2001', 'Y').replace('02', 'm').replace('03', 'd');

    return withTime ? `${date} H:i` : date;
}

const languages = {
    it: {
        decimal: ',',
        thousands: '.',
        emptyTable: 'Nessun dato disponibile',
        info: 'Visualizzati da _START_ a _END_ di _TOTAL_ elementi',
        infoEmpty: 'Visualizzati da 0 a 0 di 0 elementi',
        infoFiltered: '(filtrati da _MAX_ elementi totali)',
        lengthMenu: 'Mostra _MENU_ elementi',
        loadingRecords: 'Caricamento...',
        processing: 'Elaborazione...',
        search: 'Cerca:',
        zeroRecords: 'Nessun elemento corrispondente',
        paginate: { first: 'Inizio', previous: 'Precedente', next: 'Successivo', last: 'Fine' },
        buttons: { copy: 'Copia', csv: 'CSV', excel: 'Excel', print: 'Stampa', colvis: 'Colonne' },
        columnControl: {
            search: {
                text: {
                    contains: 'Contiene',
                    notContains: 'Non contiene',
                    equal: 'Uguale',
                    notEqual: 'Diverso',
                    starts: 'Inizia con',
                    ends: 'Finisce con',
                    empty: 'Vuoto',
                    notEmpty: 'Non vuoto',
                },
            },
        },
    },
    en: {
        search: 'Search:',
        buttons: { copy: 'Copy', csv: 'CSV', excel: 'Excel', print: 'Print', colvis: 'Columns' },
    },
};

const compareLabels = {
    it: {
        equal: 'Uguale',
        notEqual: 'Diverso',
        greater: 'Maggiore',
        greaterOrEqual: 'Maggiore o uguale',
        less: 'Minore',
        lessOrEqual: 'Minore o uguale',
        after: 'Dopo',
        before: 'Prima',
        between: 'Compreso tra',
        contains: 'Contiene',
        notContains: 'Non contiene',
        starts: 'Inizia con',
        ends: 'Finisce con',
        empty: 'Vuoto',
        notEmpty: 'Non vuoto',
        from: 'Da',
        to: 'A',
    },
    en: {
        equal: 'Equals',
        notEqual: 'Does not equal',
        greater: 'Greater than',
        greaterOrEqual: 'Greater or equal',
        less: 'Less than',
        lessOrEqual: 'Less or equal',
        after: 'After',
        before: 'Before',
        between: 'Between',
        contains: 'Contains',
        notContains: 'Does not contain',
        starts: 'Starts with',
        ends: 'Ends with',
        empty: 'Empty',
        notEmpty: 'Not empty',
        from: 'From',
        to: 'To',
    },
};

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

DataTable.ColumnControl.content.chikaraCompare = {
    defaults: {
        input: 'number',
        placeholder: '',
    },
    init(config) {
        const dt = this.dt();
        const labels = document.documentElement.lang.startsWith('it') ? compareLabels.it : compareLabels.en;
        const date = config.input === 'date';
        const text = config.input === 'text';
        const logics = text
            ? [['contains', labels.contains], ['notContains', labels.notContains], ['equal', labels.equal], ['notEqual', labels.notEqual], ['starts', labels.starts], ['ends', labels.ends], ['empty', labels.empty], ['notEmpty', labels.notEmpty]]
            : date
                ? [['equal', labels.equal], ['notEqual', labels.notEqual], ['greater', labels.after], ['less', labels.before], ['between', labels.between], ['empty', labels.empty], ['notEmpty', labels.notEmpty]]
                : [['equal', labels.equal], ['notEqual', labels.notEqual], ['greater', labels.greater], ['greaterOrEqual', labels.greaterOrEqual], ['less', labels.less], ['lessOrEqual', labels.lessOrEqual], ['between', labels.between], ['empty', labels.empty], ['notEmpty', labels.notEmpty]];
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
        const italian = document.documentElement.lang.startsWith('it');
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
                ? (italian ? 'Tutti' : 'All')
                : (italian
                    ? `${chosen.length} selezionat${chosen.length === 1 ? 'o' : 'i'}`
                    : `${chosen.length} selected`);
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

const saveAfterValues = ['index', 'stay', 'create'];

function applySaveChoice(group, value) {
    const choice = group.querySelector(`[data-chikara-save-choice="${value}"]`);
    const submit = group.querySelector('[data-chikara-save-submit]');

    if (!choice || !submit) {
        return;
    }

    submit.value = value;
    submit.textContent = choice.textContent.trim();
    group.querySelectorAll('[data-chikara-save-choice]').forEach((item) => {
        const current = item === choice;
        item.classList.toggle('active', current);

        if (current) {
            item.setAttribute('aria-current', 'true');
        } else {
            item.removeAttribute('aria-current');
        }
    });
}

document.querySelectorAll('[data-chikara-save]').forEach((group) => {
    let saved = 'index';

    try {
        const stored = localStorage.getItem('chikara-save-after');

        if (saveAfterValues.includes(stored)) {
            saved = stored;
        }
    } catch {
        saved = 'index';
    }

    applySaveChoice(group, saved);

    const submit = group.querySelector('[data-chikara-save-submit]');
    submit?.addEventListener('click', () => {
        try {
            localStorage.setItem('chikara-save-after', submit.value);
        } catch {
            // The choice still submits when storage is blocked.
        }
    });

    group.querySelectorAll('[data-chikara-save-choice]').forEach((choice) => {
        choice.addEventListener('click', () => {
            const value = choice.dataset.chikaraSaveChoice;

            if (!saveAfterValues.includes(value)) {
                return;
            }

            try {
                localStorage.setItem('chikara-save-after', value);
            } catch {
                // The choice still submits when storage is blocked.
            }

            applySaveChoice(group, value);
            submit?.form?.requestSubmit(submit);
        });
    });
});

document.querySelectorAll('[data-chikara-theme]').forEach((button) => {
    button.addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-bs-theme', next);
        localStorage.setItem('chikara-theme', next);
    });
});

document.querySelectorAll('select[data-chikara-skin]').forEach((select) => {
    const current = document.documentElement.dataset.chikaraSkin;
    if (current && [...select.options].some((option) => option.value === current)) {
        select.value = current;
    }
    select.addEventListener('change', () => {
        localStorage.setItem('chikara-skin', select.value);
        window.chikaraApplySkin?.(select.value);
    });
});

function chikaraSidebarCollapsed() {
    return document.documentElement.classList.contains('chikara-sidebar-collapsed')
        && window.matchMedia('(min-width: 992px)').matches;
}

function syncSidebarCollapse(button) {
    const collapsed = document.documentElement.classList.contains('chikara-sidebar-collapsed');
    button.setAttribute('aria-pressed', collapsed ? 'true' : 'false');
    button.setAttribute('aria-label', collapsed ? button.dataset.labelCollapsed : button.dataset.labelExpanded);
}

function closeSidebarFlyouts() {
    document.querySelectorAll('.chikara-sidebar-flyout.is-open').forEach((flyout) => {
        flyout.classList.remove('is-open');
        flyout.chikaraItem?.appendChild(flyout);
    });
}

document.querySelectorAll('[data-chikara-sidebar]').forEach((button) => {
    syncSidebarCollapse(button);
    button.addEventListener('click', () => {
        const collapsed = !document.documentElement.classList.contains('chikara-sidebar-collapsed');
        document.documentElement.classList.toggle('chikara-sidebar-collapsed', collapsed);
        localStorage.setItem('chikara-sidebar-collapsed', collapsed ? '1' : '0');
        syncSidebarCollapse(button);
        closeSidebarFlyouts();
    });
});

document.addEventListener('click', (event) => {
    if (!chikaraSidebarCollapsed()) {
        return;
    }

    if (event.target.closest('.chikara-sidebar [data-bs-toggle="collapse"]')) {
        event.preventDefault();
        event.stopPropagation();
    }
}, true);

document.querySelector('.chikara-sidebar-menu')?.addEventListener('scroll', closeSidebarFlyouts);

document.querySelectorAll('.chikara-sidebar-item').forEach((item) => {
    const flyout = item.querySelector('.chikara-sidebar-flyout');

    if (!flyout) {
        return;
    }

    flyout.chikaraItem = item;

    const open = () => {
        if (!chikaraSidebarCollapsed()) {
            return;
        }

        const rect = item.getBoundingClientRect();
        document.body.appendChild(flyout);
        flyout.style.top = `${rect.top}px`;
        flyout.style.left = `${rect.right}px`;
        flyout.classList.add('is-open');
    };

    const close = (event) => {
        const next = event.relatedTarget;

        if (next && (item.contains(next) || flyout.contains(next))) {
            return;
        }

        flyout.classList.remove('is-open');
        item.appendChild(flyout);
    };

    item.addEventListener('mouseenter', open);
    item.addEventListener('focusin', open);
    flyout.addEventListener('mouseleave', close);
    item.addEventListener('mouseleave', close);
    item.addEventListener('focusout', close);
    flyout.addEventListener('focusout', close);
});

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

document.querySelectorAll('[data-chikara-table]').forEach((element) => {
    const columns = JSON.parse(element.dataset.chikaraColumns || '[]');
    const language = document.documentElement.lang.startsWith('it') ? languages.it : languages.en;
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

    if (element.dataset.chikaraEdit || element.dataset.chikaraShow || element.dataset.chikaraDestroy) {
        columns.push({
            data: 'id',
            title: element.dataset.chikaraActionsLabel,
            orderable: false,
            searchable: false,
            className: 'text-end text-nowrap chikara-actions chikara-no-export chikara-no-print',
            render: (_data, _type, row) => actions(element, row),
        });
    }

    const table = new DataTable(element, {
        serverSide: true,
        processing: true,
        stateSave: true,
        stateDuration: 0,
        searchDelay: 400,
        scrollX: true,
        pageLength: 25,
        ajax: element.dataset.chikaraUrl,
        columns,
        language,
        stateSaveParams: (_settings, data) => {
            data.chikara = 6;
        },
        stateLoadParams: (_settings, data) => data.chikara === 6 && Array.isArray(data.columns) && data.columns.length === columns.length,
        layout: {
            topStart: 'buttons',
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: 'paging',
        },
        buttons: [
            { extend: 'copy', exportOptions: { columns: ':visible:not(.chikara-no-export)', orthogonal: 'export' } },
            { extend: 'csv', exportOptions: { columns: ':visible:not(.chikara-no-export)', orthogonal: 'export' } },
            { extend: 'excel', exportOptions: { columns: ':visible:not(.chikara-no-export)', orthogonal: 'export' } },
            { extend: 'print', exportOptions: { columns: ':visible:not(.chikara-no-print)', orthogonal: 'export' } },
            'colvis',
            ...(filters.length === 0 ? [] : [{
                text: element.dataset.chikaraResetLabel || 'Azzera filtri',
                action(_event, dt) {
                    (dt.settings()[0].chikaraResets || []).forEach((reset) => reset());
                    dt.draw();
                },
            }]),
        ],
    });

    table.on('preDraw', () => {
        table.table().container()?.querySelectorAll('[data-chikara-inline-picker]').forEach((input) => {
            input._flatpickr?.destroy();
        });
    });

    return table;
});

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

    if (cell.classList.contains('is-editing')) {
        saveInline(element, table, cell);
    } else {
        openInline(cell);
    }
});

document.addEventListener('keydown', (event) => {
    const input = event.target instanceof Element ? event.target.closest('[data-chikara-inline-input]') : null;

    if (!input) {
        return;
    }

    const cell = input.closest('[data-chikara-inline]');
    const element = chikaraTableElement(input);

    if (!cell || !element) {
        return;
    }

    if (event.key === 'Escape') {
        event.preventDefault();
        closeInline(cell, true);

        return;
    }

    if (event.key === 'Enter' && input.tagName !== 'TEXTAREA') {
        event.preventDefault();
        saveInline(element, $(toggleTable(input)).DataTable(), cell);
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

    return `<div class="d-flex justify-content-end flex-nowrap gap-1">${parts.join('')}</div>`;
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

    if (html && /<\/?[a-z][^>]*>/i.test(text)) {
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

    if (editor.type === 'surface') {
        return `<div class="chikara-inline" data-chikara-inline="${escapeInline(editor.name)}" data-chikara-id="${escapeInline(row.id)}" data-chikara-surface="1"><span class="chikara-inline-value">${markup}</span>${pencil}</div>`;
    }

    return `<div class="chikara-inline" data-chikara-inline="${escapeInline(editor.name)}" data-chikara-id="${escapeInline(row.id)}"><span class="chikara-inline-value">${markup}</span><span class="chikara-inline-control">${inlineControl(editor, value)}<div class="chikara-inline-error" hidden></div></span>${pencil}</div>`;
}

function openInline(cell) {
    const input = cell.querySelector('[data-chikara-inline-input]');
    cell.dataset.chikaraOriginal = input?.value ?? '';
    cell.classList.add('is-editing');
    const toggle = cell.querySelector('.chikara-inline-toggle');
    const icon = toggle?.querySelector('i');
    toggle?.setAttribute('aria-pressed', 'true');

    if (toggle && cell.closest('[data-chikara-table]')?.dataset.chikaraDoneEditing) {
        toggle.setAttribute('aria-label', cell.closest('[data-chikara-table]').dataset.chikaraDoneEditing);
    }

    icon?.classList.remove('ti-pencil');
    icon?.classList.add('ti-pencil-off');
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
    const toggle = cell.querySelector('.chikara-inline-toggle');
    const icon = toggle?.querySelector('i');
    const error = cell.querySelector('.chikara-inline-error');
    toggle?.setAttribute('aria-pressed', 'false');

    if (toggle && cell.closest('[data-chikara-table]')?.dataset.chikaraEditValue) {
        toggle.setAttribute('aria-label', cell.closest('[data-chikara-table]').dataset.chikaraEditValue);
    }

    icon?.classList.remove('ti-pencil-off');
    icon?.classList.add('ti-pencil');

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
            } else if (input.tagName === 'SELECT') {
                valueNode.textContent = input.selectedOptions[0]?.textContent ?? '';
            } else {
                valueNode.textContent = returned == null ? '' : String(returned);
            }
        }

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

function releaseSurface(pane) {
    const name = pane.dataset.chikaraSurfaceName || '';

    pane.dispatchEvent(new CustomEvent('chikara-inline-close', {
        bubbles: true,
        detail: surfaceDetail(pane, name, '', pane.querySelector('[data-chikara-editor-input]')?.value ?? ''),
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
        body.innerHTML = editor.body || '';
    }

    const input = body?.querySelector('[data-chikara-editor-input]');

    if (input) {
        input.value = stored == null ? '' : String(stored);
    }

    const dialog = modal.querySelector('.modal-dialog');
    dialog.className = `modal-dialog modal-dialog-scrollable${editor.size ? ` modal-${editor.size}` : ''}`;
    canvas.classList.remove('offcanvas-start', 'offcanvas-end');
    canvas.classList.add(editor.side === 'start' ? 'offcanvas-start' : 'offcanvas-end');

    if (editor.width) {
        canvas.style.setProperty('--bs-offcanvas-width', `${editor.width}%`);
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

function formPickerOptions(datetime) {
    const options = {
        locale: calendarLocale(),
        altInput: true,
        altFormat: calendarAltFormat(datetime),
        dateFormat: datetime ? 'Y-m-d\\TH:i' : 'Y-m-d',
        time_24hr: true,
        allowInput: false,
        disableMobile: true,
        appendTo: document.body,
    };

    if (datetime) {
        options.enableTime = true;
    }

    return options;
}

function attachFormPicker(input) {
    const kind = input.dataset.chikaraPicker;

    if (kind !== 'date' && kind !== 'datetime') {
        return null;
    }

    if (input._flatpickr) {
        return input._flatpickr;
    }

    const picker = flatpickr(input, formPickerOptions(kind === 'datetime'));
    const visible = picker.altInput;

    if (!visible) {
        return picker;
    }

    if (input.id) {
        visible.id = input.id;
        input.removeAttribute('id');
    }

    if (input.required) {
        visible.required = true;
        input.required = false;
    }

    if (input.classList.contains('is-invalid')) {
        visible.classList.add('is-invalid');
    }

    // A readonly control is skipped by constraint validation, so an empty required field would submit.
    visible.readOnly = false;
    visible.addEventListener('beforeinput', (event) => {
        event.preventDefault();
    });

    const autocomplete = input.getAttribute('autocomplete');

    if (autocomplete !== null) {
        visible.setAttribute('autocomplete', autocomplete);
    }

    return picker;
}

function initFormPickers(root) {
    root.querySelectorAll('[data-chikara-picker]').forEach((input) => {
        attachFormPicker(input);
    });
}

initFormPickers(document);

document.addEventListener('click', (event) => {
    const add = event.target instanceof Element ? event.target.closest('[data-chikara-add-row]') : null;

    if (add) {
        const root = add.closest('[data-chikara-repeatable]');
        const rows = root?.querySelector('[data-chikara-rows]');
        const template = root?.querySelector('template');

        if (!root || !rows || !template) {
            return;
        }

        const next = Number(root.dataset.chikaraNext || '0');
        const token = root.dataset.chikaraToken || '';

        if (token === '') {
            return;
        }

        rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll(token, String(next)));
        root.dataset.chikaraNext = String(next + 1);
        const inserted = rows.lastElementChild;

        if (inserted) {
            initFormPickers(inserted);
        }

        return;
    }

    const remove = event.target instanceof Element ? event.target.closest('[data-chikara-remove-row]') : null;
    const row = remove?.closest('[data-chikara-row]');

    row?.querySelectorAll('[data-chikara-picker]').forEach((input) => {
        input._flatpickr?.destroy();
    });
    row?.remove();
});
