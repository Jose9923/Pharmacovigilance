<script setup>
import BaseButton from './BaseButton.vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { api, downloadOrders } from '../api.js';
import OrderDialog from './OrderDialog.vue';
import OrdersTable from './OrdersTable.vue';
import ViewHeading from './ViewHeading.vue';

const props = defineProps({
    session: { type: Object, required: true },
    icon: { type: String, required: true },
    smsTrialMode: Boolean,
});

function isoDate(date) {
    return date.toISOString().slice(0, 10);
}

function windowStart(end) {
    const date = new Date(end + 'T00:00:00Z');
    date.setUTCDate(date.getUTCDate() - 29);
    return isoDate(date);
}

const today = isoDate(new Date());
const draft = reactive({ lot: '951357', start_date: windowStart(today), end_date: today });
const appliedFilters = ref(null);
const orders = ref([]);
const medications = ref([]);
const pagination = ref(null);
const loading = ref(false);
const exporting = ref(false);
const error = ref('');
const notice = ref('');
const dialog = ref(null);
let activeRequest;

const canRead = computed(() => props.session.permissions.includes('operations.read'));
const canAlert = computed(() => props.session.permissions.includes('alerts.send'));
const filtersChanged = computed(() => appliedFilters.value && (
    draft.lot.trim() !== appliedFilters.value.lot
    || draft.start_date !== appliedFilters.value.start_date
    || draft.end_date !== appliedFilters.value.end_date
));

async function loadOrders(filters, page, searchMedications) {
    activeRequest?.abort();
    const request = new AbortController();
    activeRequest = request;
    loading.value = true;
    error.value = '';
    notice.value = '';
    dialog.value = null;

    try {
        const query = new URLSearchParams(filters);
        const orderQuery = new URLSearchParams(query);
        orderQuery.set('page', page);
        const options = { signal: request.signal };
        const [result, medicationResult] = await Promise.all([
            api('/orders?' + orderQuery, options),
            searchMedications ? api('/medications/search?' + query, options) : null,
        ]);
        if (request.signal.aborted) return;
        if (page > result.pagination.last_page) return loadOrders(filters, result.pagination.last_page, searchMedications);

        orders.value = result.data;
        pagination.value = result.pagination;
        if (medicationResult) medications.value = medicationResult.data;
        appliedFilters.value = filters;
    } catch (exception) {
        if (!request.signal.aborted) {
            error.value = exception.message || 'Could not load the orders.';
            orders.value = [];
            medications.value = [];
            pagination.value = null;
            appliedFilters.value = null;
        }
    } finally {
        if (activeRequest === request) loading.value = false;
    }
}

function search() {
    if (!canRead.value) return;
    const lot = draft.lot.trim();
    if (!lot) {
        error.value = 'Enter the lot number.';
        return;
    }
    const end = draft.end_date || isoDate(new Date());
    const start = draft.start_date || windowStart(end);
    if (start > end) {
        error.value = 'The end date must be on or after the start date.';
        return;
    }
    const filters = { lot, start_date: start, end_date: end };
    Object.assign(draft, filters);
    loadOrders(filters, 1, true);
}

function changePage(page) {
    if (!appliedFilters.value || loading.value || filtersChanged.value) return;
    loadOrders(appliedFilters.value, page, false);
}

async function exportResults() {
    if (!appliedFilters.value || loading.value || exporting.value || filtersChanged.value) return;
    const filters = appliedFilters.value;
    exporting.value = true;
    error.value = '';
    try {
        await downloadOrders(new URLSearchParams(filters));
    } catch (exception) {
        if (appliedFilters.value === filters) error.value = exception.message || 'Could not download the CSV file.';
    } finally {
        exporting.value = false;
    }
}

function openDialog(mode, order) {
    if (loading.value || !appliedFilters.value) return;
    if (mode === 'alert' && (!canAlert.value || filtersChanged.value)) return;
    dialog.value = { mode, order };
}

function alertSent(message) {
    dialog.value = null;
    notice.value = message;
}

watch(canRead, (hasPermission) => {
    if (hasPermission) search();
    else {
        activeRequest?.abort();
        dialog.value = null;
        appliedFilters.value = null;
        orders.value = [];
        medications.value = [];
        pagination.value = null;
    }
}, { immediate: true });

watch(canAlert, (hasPermission) => {
    if (!hasPermission && dialog.value?.mode === 'alert') dialog.value = null;
});

onBeforeUnmount(() => activeRequest?.abort());
</script>

<template>
    <div class="workspace-main">
        <p v-if="!canRead" class="notice notice--error" role="alert">
            You do not have permission to view orders.
        </p>
        <template v-else>
            <section class="search-panel" aria-labelledby="medication-heading">
                <ViewHeading id="medication-heading" :icon="icon">Medication search</ViewHeading>
                <form class="search-fields" @submit.prevent="search">
                    <label class="field">
                        Lot number
                        <input v-model="draft.lot" type="text" maxlength="255" required autocomplete="off">
                    </label>
                    <label class="field">
                        Start date
                        <input v-model="draft.start_date" type="date" :max="draft.end_date || '9999-12-31'">
                    </label>
                    <label class="field">
                        End date
                        <input v-model="draft.end_date" type="date" :min="draft.start_date || undefined" max="9999-12-31">
                    </label>
                    <BaseButton action="search" title="Search" class="search-button" type="submit" />
                </form>
            </section>

            <p v-if="error" class="notice notice--error" role="alert">{{ error }}</p>
            <p v-if="notice" class="notice" role="status">{{ notice }}</p>
            <section class="results-panel" aria-labelledby="results-heading" :aria-busy="loading">
                <div class="results-heading">
                    <div>
                        <ViewHeading id="results-heading" icon="orders">Order results</ViewHeading>
                        <p v-if="appliedFilters && !loading" class="applied-lot">
                            Lot <strong>{{ appliedFilters.lot }}</strong>
                            <template v-if="medications.length"> · {{ medications.map(medication => medication.name).join(', ') }}</template>
                        </p>
                    </div>
                    <BaseButton action="export" :title="exporting ? 'Exporting…' : 'Export CSV'"
                        :aria-busy="exporting" :disabled="!orders.length || loading || exporting || filtersChanged" @click="exportResults" />
                </div>
                <p v-if="filtersChanged && !loading" class="filter-reminder" role="status">
                    Select Search to apply the new lot number or dates.
                </p>
                <p v-if="loading" class="results-message" role="status">Searching orders…</p>
                <OrdersTable v-else-if="pagination" :orders="orders" :pagination="pagination" :can-alert="canAlert"
                    :filters-changed="Boolean(filtersChanged)" @page="changePage" @open="openDialog" />
            </section>
        </template>
    </div>

    <OrderDialog v-if="dialog" :mode="dialog.mode" :order="dialog.order" :filters="appliedFilters" :sms-trial-mode="smsTrialMode"
        @close="dialog = null" @sent="alertSent" />
</template>

<style scoped>
.workspace-main { display: grid; gap: 12px; }
.search-panel, .results-panel { min-width: 0; background: var(--surface); border: 1px solid var(--border); border-radius: 3px; }
.search-panel { padding: 16px 18px 18px; }
.workspace-main h2 { margin: 0; color: var(--navy); font-size: 1.18rem; font-weight: 650; letter-spacing: -.015em; }
.search-fields { margin-top: 12px; border-top: 1px solid var(--border); padding-top: 12px; display: grid; grid-template-columns: minmax(140px, 1.6fr) repeat(2, minmax(145px, 1fr)) auto; align-items: end; gap: 16px; }
.search-fields .field, .search-fields input { min-width: 0; }
.search-button { justify-self: end; }
.results-panel { overflow: hidden; }
.results-heading { padding: 14px var(--table-inset); display: flex; align-items: center; justify-content: space-between; gap: 15px; background: #f6f8fa; }
.applied-lot { margin: 5px 0 0; color: var(--muted); font-size: .9rem; overflow-wrap: anywhere; }
.applied-lot strong { font-weight: 600; color: var(--ink); }
.results-message { margin: 0; padding: 30px 20px; text-align: center; color: var(--muted); border-top: 1px solid var(--border); }
.filter-reminder { margin: 0; padding: 10px 25px; background: #f8f3e7; color: #644b14; font-size: .9rem; }
@media (max-width: 760px) {
    .workspace-main { gap: 10px; }
    .search-fields { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .search-panel { padding: 17px; }
}
@media (max-width: 480px) {
    .search-fields { gap: 12px; }
    .search-fields .field:first-child, .search-button { grid-column: 1 / -1; }
    .results-heading { align-items: flex-start; }
}
@media (max-width: 370px) {
    .search-fields { grid-template-columns: minmax(0, 1fr); }
}
</style>
