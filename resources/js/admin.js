/**
 * Admin panel entry: Alpine.js for small interactions, Chart.js renders
 * dashboard charts from data-* attributes (no inline JS).
 */
import Alpine from 'alpinejs';
import {
    Chart,
    BarController,
    BarElement,
    CategoryScale,
    LinearScale,
    Tooltip,
    Legend,
} from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip, Legend);

/* ---------------------------------------------------------------- */
/* Theme (light / dark) – persisted per browser                      */
/* ---------------------------------------------------------------- */
Alpine.store('theme', {
    dark: document.documentElement.classList.contains('dark'),
    toggle() {
        this.dark = !this.dark;
        document.documentElement.classList.toggle('dark', this.dark);
        try {
            localStorage.setItem('ridex-admin-theme', this.dark ? 'dark' : 'light');
        } catch (e) {
            /* storage unavailable – theme just won't persist */
        }
        window.dispatchEvent(new CustomEvent('theme-changed'));
    },
});

/* ---------------------------------------------------------------- */
/* Confirm dialog – any form with data-confirm="Message" asks first  */
/* ---------------------------------------------------------------- */
Alpine.data('confirmDialog', () => ({
    open: false,
    message: '',
    form: null,
    ask(event) {
        this.form = event.target;
        this.message = this.form.dataset.confirm;
        this.open = true;
    },
    confirm() {
        this.open = false;
        this.form.removeAttribute('data-confirm');
        this.form.requestSubmit();
    },
}));

document.addEventListener(
    'submit',
    (event) => {
        if (event.target.dataset && event.target.dataset.confirm) {
            event.preventDefault();
            window.dispatchEvent(new CustomEvent('confirm-submit', { detail: event }));
        }
    },
    true,
);

/* ---------------------------------------------------------------- */
/* Role editor: an "All" box per [data-module] row and a live count  */
/* ---------------------------------------------------------------- */
Alpine.data('permissionGrid', () => ({
    count: 0,
    init() {
        this.refresh();
    },
    boxes(scope) {
        return [...scope.querySelectorAll('input[name="permissions[]"]:not(:disabled)')];
    },
    refresh() {
        this.count = this.$root.querySelectorAll('input[name="permissions[]"]:checked').length;
        this.$root.querySelectorAll('[data-module]').forEach((module) => {
            const all = module.querySelector('[data-module-all]');
            const boxes = this.boxes(module);
            if (all) all.checked = boxes.length > 0 && boxes.every((box) => box.checked);
        });
    },
    setAll(checked, scope = this.$root) {
        this.boxes(scope).forEach((box) => (box.checked = checked));
        this.refresh();
    },
}));

/* ---------------------------------------------------------------- */
/* Searchable select (<x-admin.searchable-select>): long option lists */
/* ---------------------------------------------------------------- */
// Lower case without accents, with _ as a space: "aland" finds "Åland Islands", "new york" finds "America/New_York".
const searchKey = (text) => text.toLowerCase().normalize('NFD').replace(/\p{Diacritic}/gu, '').replaceAll('_', ' ');

Alpine.data('searchableSelect', (options, selected, { name, creatable = false, createLabel = '', source = null, optionSets = {} } = {}) => ({
    options,
    selected,
    query: '',
    open: false,
    active: 0,
    selectedLabel() {
        return this.options.find((option) => option.value === this.selected)?.label ?? '';
    },
    matches() {
        const typed = this.query.trim();
        const query = searchKey(typed);
        const found = query === '' ? this.options : this.options.filter((option) => searchKey(option.label).includes(query));
        // A creatable field also offers the typed text itself, e.g. a symbol the list doesn't have.
        if (!creatable || typed === '' || this.options.some((option) => option.value === typed)) return found;
        return [...found, { value: typed, label: createLabel.replace(':value', typed) }];
    },
    openList() {
        this.query = '';
        this.active = Math.max(0, this.options.findIndex((option) => option.value === this.selected));
        this.open = true;
        this.$nextTick(() => {
            this.$refs.search.focus();
            this.showActive();
        });
    },
    close(refocus = false) {
        if (!this.open) return;
        this.open = false;
        if (refocus) this.$refs.trigger.focus();
    },
    toggle() {
        this.open ? this.close() : this.openList();
    },
    move(step) {
        const count = this.matches().length;
        if (count === 0) return;
        this.active = (this.active + step + count) % count;
        this.$nextTick(() => this.showActive());
    },
    choose(option) {
        if (!option) return;
        if (!this.options.some((known) => known.value === option.value)) this.options.push({ value: option.value, label: option.value });
        this.selected = option.value;
        this.close(true);
        this.$dispatch('searchable-select-change', { name, value: option.value });
    },
    // A field with a source (e.g. the currency symbol) takes the option set of the source's new value,
    // keeping its choice when that set has it.
    sourceChanged(change) {
        if (change.name !== source) return;
        this.options = [...(optionSets[change.value] ?? [])]; // a copy: a typed choice mustn't join the set
        if (!this.options.some((option) => option.value === this.selected)) this.selected = this.options[0]?.value ?? '';
    },
    // Scrolls the list (not the page) just enough to show the active option.
    showActive() {
        const list = this.$refs.list;
        const option = list.querySelectorAll('[role="option"]')[this.active];
        if (!option) return;
        const bottom = option.offsetTop + option.offsetHeight;
        if (option.offsetTop < list.scrollTop) list.scrollTop = option.offsetTop;
        else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight;
    },
}));

/* ---------------------------------------------------------------- */
/* Charts: <canvas data-chart='{"labels":[...],"datasets":[...]}'>   */
/* ---------------------------------------------------------------- */
function renderCharts() {
    const dark = document.documentElement.classList.contains('dark');
    const grid = dark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.06)';
    const text = dark ? '#9ca3af' : '#6b7280';

    document.querySelectorAll('canvas[data-chart]').forEach((canvas) => {
        Chart.getChart(canvas)?.destroy();
        const config = JSON.parse(canvas.dataset.chart);
        new Chart(canvas, {
            type: config.type || 'bar',
            data: { labels: config.labels, datasets: config.datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { labels: { color: text, boxWidth: 12 } } },
                scales: {
                    x: { stacked: true, grid: { display: false }, ticks: { color: text } },
                    y: { stacked: true, beginAtZero: true, grid: { color: grid }, ticks: { color: text, precision: 0 } },
                },
            },
        });
    });
}

document.addEventListener('DOMContentLoaded', renderCharts);
window.addEventListener('theme-changed', renderCharts);

window.Alpine = Alpine;
Alpine.start();
