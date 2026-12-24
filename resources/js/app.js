document.addEventListener('alpine:init', () => {
    Alpine.data('employeeEditConfirm', (config = []) => ({
        editConfirmOpen: false,
        previewBusy: false,
        previewReady: false,
        previewRows: [],
        confirmError: '',
        approvalReason: '',
        approvalEffectiveYear: '',
        approvalEffectiveMonth: '',
        panelNames: Array.isArray(config) ? config : (Array.isArray(config.panels) ? config.panels : []),
        years: Array.isArray(config?.years) ? config.years.map(String) : [],
        months: Array.isArray(config?.months) ? config.months : [],
        defaultYear: String(config?.defaultYear ?? ''),
        defaultMonth: String(config?.defaultMonth ?? ''),

        get needsEffectiveDate() {
            if (this.previewRows.length === 0) {
                return true;
            }

            return this.previewRows.some((row) => String(row.field ?? '') !== 'staff_work_category_id');
        },

        closeEditConfirm() {
            this.editConfirmOpen = false;
            this.previewReady = false;
            this.previewRows = [];
            this.previewBusy = false;
            this.confirmError = '';
            this.approvalReason = '';
        },

        collectPreviewRows(chunks) {
            return chunks
                .flatMap((chunk) => Array.isArray(chunk) ? chunk : [])
                .filter((row) => {
                    if (!row || typeof row !== 'object') {
                        return false;
                    }

                    const label = String(row.label ?? '').trim();
                    const oldValue = String(row.old ?? '—');
                    const newValue = String(row.new ?? '—');

                    return label !== '' && oldValue !== newValue;
                });
        },

        previewPanelNames() {
            if (this.panelNames.length > 0) {
                return this.panelNames;
            }

            return [
                'corehr.tabs.personal',
                'corehr.tabs.edit-employment-step',
                'payroll.employee-compensation-panel',
                'corehr.tabs.bank',
            ];
        },

        editPanels() {
            const names = this.previewPanelNames();

            return window.Livewire.all()
                .filter((component) => names.includes(component.name))
                .sort((left, right) => names.indexOf(left.name) - names.indexOf(right.name));
        },

        fieldModelValue(el) {
            if (el.type === 'checkbox') {
                return el.checked;
            }

            if (el.type === 'radio') {
                return el.checked ? el.value : undefined;
            }

            return el.value;
        },

        wireModelProperty(el) {
            const attribute = [...el.attributes].find((item) => item.name === 'wire:model' || item.name.startsWith('wire:model.'));

            return attribute ? attribute.value : '';
        },

        panelFieldRoots(component) {
            const roots = [];
            if (component?.el) {
                roots.push(component.el);
            }

            if (component?.name === 'corehr.tabs.personal') {
                const related = document.getElementById('employee-related-sections');
                if (related) {
                    roots.push(related);
                }
            }

            return roots;
        },

        wireValue(component, property) {
            if (!component?.$wire || property === '') {
                return undefined;
            }

            if (typeof component.$wire.get === 'function') {
                return component.$wire.get(property);
            }

            return property.split('.').reduce((value, key) => (value == null ? undefined : value[key]), component.$wire);
        },

        valuesMatch(wireValue, fieldValue) {
            if (typeof fieldValue === 'boolean') {
                return Boolean(wireValue) === fieldValue
                    || String(wireValue) === (fieldValue ? '1' : '0')
                    || String(wireValue) === (fieldValue ? 'true' : 'false');
            }

            if (wireValue === null || wireValue === undefined) {
                return String(fieldValue ?? '') === '';
            }

            return String(wireValue) === String(fieldValue ?? '');
        },

        syncField(component, el) {
            if (el.disabled || el.type === 'file' || el.type === 'button' || el.type === 'submit') {
                return;
            }

            const value = this.fieldModelValue(el);
            if (value === undefined) {
                return;
            }

            if (el._x_model && typeof el._x_model.set === 'function') {
                el._x_model.set(value);
            }

            const property = this.wireModelProperty(el);
            if (property === '' || !component?.$wire || typeof component.$wire.$set !== 'function') {
                return;
            }

            if (this.valuesMatch(this.wireValue(component, property), value)) {
                return;
            }

            component.$wire.$set(property, value, false);
        },

        flushDeferredFields() {
            this.editPanels().forEach((component) => {
                this.panelFieldRoots(component).forEach((root) => {
                    root.querySelectorAll('input, textarea, select').forEach((el) => {
                        this.syncField(component, el);
                    });
                });
            });
        },

        async openEditConfirm() {
            if (this.previewBusy) {
                return;
            }

            this.editConfirmOpen = true;
            this.previewBusy = true;
            this.previewReady = false;
            this.previewRows = [];
            this.confirmError = '';
            this.approvalReason = '';
            this.approvalEffectiveYear = this.defaultYear;
            this.approvalEffectiveMonth = this.defaultMonth;

            this.flushDeferredFields();

            await this.$nextTick();

            try {
                const panels = this.editPanels();
                const chunks = await Promise.all(
                    panels.map((component) => component.$wire.previewEditChanges())
                );
                this.previewRows = this.collectPreviewRows(chunks);
                this.previewReady = true;
            } catch (error) {
                this.editConfirmOpen = false;
                await this.$wire.saveEditForm();
            } finally {
                this.previewBusy = false;
            }
        },

        async confirmEdit() {
            if (this.previewBusy || !this.previewReady || this.previewRows.length === 0) {
                return;
            }

            const reason = String(this.approvalReason ?? '').trim();
            if (reason === '') {
                this.confirmError = 'Reason is required.';
                return;
            }

            const rows = this.previewRows;
            const year = String(this.approvalEffectiveYear ?? '');
            const month = String(this.approvalEffectiveMonth ?? '');

            this.closeEditConfirm();

            try {
                await this.$wire.confirmCollectedEdit(rows, reason, year, month);
            } catch (error) {
                this.editConfirmOpen = true;
                this.previewReady = true;
                this.previewRows = rows;
                this.approvalReason = reason;
                this.approvalEffectiveYear = year;
                this.approvalEffectiveMonth = month;
                this.confirmError = 'Could not send this edit. Check the reason and try again.';
            }
        },
    }));

    Alpine.data('appConfirmDialog', () => ({
        open: false,
        message: 'Are you sure?',
        _resolve: null,

        init() {
            window.showAppConfirm = (message = 'Are you sure?') => new Promise((resolve) => {
                this.message = message || 'Are you sure?';
                this._resolve = resolve;
                this.open = true;
            });
        },

        answer(yes) {
            this.open = false;
            const resolve = this._resolve;
            this._resolve = null;
            if (resolve) {
                resolve(Boolean(yes));
            }
        },
    }));

    Alpine.data('moveParentPicker', (config = {}) => ({
        open: false,
        query: '',
        selectedId: config.selectedId ?? null,
        allowNoParent: config.allowNoParent ?? false,
        options: config.options ?? [],

        get selectedLabel() {
            if (this.selectedId === null || this.selectedId === '') {
                return this.allowNoParent ? 'No parent (top level)' : 'Select parent';
            }

            const match = this.options.find((o) => String(o.id) === String(this.selectedId));

            return match ? match.label : 'Select parent';
        },

        get filtered() {
            const q = this.query.trim().toLowerCase();

            if (q === '') {
                return this.options;
            }

            return this.options.filter((o) => o.search.includes(q));
        },

        select(id) {
            this.selectedId = id;
            this.query = '';
            this.open = false;
            this.$wire.set('moveParentId', id);
        },
    }));

    Alpine.data('gnDivisionPicker', (config = {}) => ({
        open: false,
        query: '',
        selected: config.selected ?? '',
        options: config.options ?? [],
        disabled: config.disabled ?? false,
        wireProperty: config.wireProperty ?? 'gnDivision',

        get selectedLabel() {
            return this.selected !== '' ? this.selected : 'Select';
        },

        get filtered() {
            const q = this.query.trim().toLowerCase();

            if (q === '') {
                return this.options;
            }

            return this.options.filter((name) => String(name).toLowerCase().startsWith(q));
        },

        select(name) {
            this.selected = name ?? '';
            this.query = '';
            this.open = false;
            this.$wire.set(this.wireProperty, this.selected);
        },
    }));

    Alpine.data('searchableSelect', (config = {}) => ({
        open: false,
        query: '',
        selected: config.selected ?? '',
        options: config.options ?? [],
        model: config.model ?? '',
        emptyLabel: config.emptyLabel ?? 'Select',
        disabled: config.disabled ?? false,
        matchPrefix: config.matchPrefix ?? false,

        get selectedLabel() {
            if (this.selected === '' || this.selected === null || this.selected === undefined) {
                return '';
            }

            const match = this.options.find((o) => String(o.id) === String(this.selected));

            return match ? match.label : '';
        },

        get inputValue() {
            return this.open ? this.query : this.selectedLabel;
        },

        get filtered() {
            const q = this.query.trim().toLowerCase();

            if (q === '') {
                return this.options;
            }

            return this.options.filter((o) => {
                const label = String(o.label).toLowerCase();

                return this.matchPrefix ? label.startsWith(q) : label.includes(q);
            });
        },

        openPanel() {
            if (this.disabled) {
                return;
            }

            this.open = true;
            this.query = this.selectedLabel;
            this.$nextTick(() => {
                const input = this.$refs.input;
                if (input) {
                    input.focus();
                    input.select();
                }
            });
        },

        onInput(event) {
            if (this.disabled) {
                return;
            }

            this.query = event.target.value;
            this.open = true;
        },

        close() {
            this.open = false;
            this.query = '';
        },

        select(id) {
            this.selected = id === null || id === undefined ? '' : id;
            this.query = '';
            this.open = false;
            this.$wire.set(this.model, this.selected === '' ? '' : this.selected);
        },
    }));

    Alpine.data('inlineTable', () => ({
        editingCell: null,
        editValue: '',
        rows: [],
        sortCol: null,
        sortDir: 'asc',

        startEdit(rowIdx, col, val) {
            this.editingCell = { rowIdx, col };
            this.editValue = val;
            this.$nextTick(() => {
                const input = this.$el.querySelector('input.cell-input');
                if (input) {
                    input.focus();
                    input.select();
                }
            });
        },

        commitEdit() {
            if (!this.editingCell) {
                return;
            }
            this.rows[this.editingCell.rowIdx][this.editingCell.col] = this.editValue;
            this.editingCell = null;
        },

        cancelEdit() {
            this.editingCell = null;
        },

        isEditing(rowIdx, col) {
            return this.editingCell?.rowIdx === rowIdx && this.editingCell?.col === col;
        },

        sortBy(col) {
            if (this.sortCol === col) {
                this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                this.sortCol = col;
                this.sortDir = 'asc';
            }
        },

        get sortedRows() {
            if (!this.sortCol) {
                return this.rows;
            }

            const col = this.sortCol;
            const dir = this.sortDir;

            return [...this.rows].sort((a, b) => {
                const aVal = String(a[col] ?? '');
                const bVal = String(b[col] ?? '');
                const cmp = aVal.localeCompare(bVal, undefined, { numeric: true, sensitivity: 'base' });
                return dir === 'asc' ? cmp : -cmp;
            });
        },
    }));
});

document.addEventListener('livewire:init', () => {
    // After Livewire wires wire:confirm, swap browser confirm for Yes/No dialog.
    Livewire.hook('directive.init', ({ el, directive }) => {
        if (directive.value !== 'confirm') {
            return;
        }

        let message = String(directive.expression ?? '').replaceAll('\\n', '\n');
        if (message === '') {
            message = 'Are you sure?';
        }

        queueMicrotask(() => {
            el.__livewire_confirm = (action, instead) => {
                const ask = window.showAppConfirm
                    || ((msg) => Promise.resolve(window.confirm(msg)));

                ask(message).then((yes) => {
                    if (yes) {
                        action();
                    } else {
                        instead();
                    }
                });
            };
        });
    });
});
