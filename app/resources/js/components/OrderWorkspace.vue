<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { api, downloadOrders } from '../api.js';
import AlertDialog from './AlertDialog.vue';
import BaseButton from './BaseButton.vue';
import BaseDialog from './BaseDialog.vue';
import CustomerDetails from './CustomerDetails.vue';
import SearchableSelect from './SearchableSelect.vue';
import OrderDetails from './OrderDetails.vue';
import OrderForm from './OrderForm.vue';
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

const statusOptions = [
    { value: '', label: 'All statuses' },
    { value: 'pending', label: 'Any pending' },
    { value: 'sent', label: 'Sent' },
    { value: 'email_pending', label: 'Email pending' },
    { value: 'sms_pending', label: 'SMS pending' },
];
const draft = reactive({ lots: [], start_date: '', end_date: '', alert_status: '' });
const appliedFilters = ref(null);
const orders = ref([]);
const selectedOrders = reactive(new Map());
const selectedIds = computed(() => new Set(selectedOrders.keys()));
const selectedOnPage = computed(() => orders.value.filter(order => selectedOrders.has(order.id)).length);
const medications = ref([]);
const lotOptions = ref([]);
const loadingLots = ref(false);
const lotError = ref('');
const pagination = ref(null);
const loading = ref(false);
const loadError = ref('');
const exporting = ref(false);
const error = ref('');
const notice = ref('');
const dialog = ref(null);
const deleting = ref(false);
const deleteError = ref('');
let activeRequest;
let lotRequest;
let requestedPage = 1;

const canRead = computed(() => props.session.permissions.includes('operations.read'));
const canWrite = computed(() => props.session.permissions.includes('operations.write'));
const canDelete = computed(() => props.session.permissions.includes('operations.delete'));
const canSendAlerts = computed(() => props.session.permissions.includes('alerts.send'));
const filtersChanged = computed(() => {
    const applied = appliedFilters.value;
    const lots = applied?.lots ?? [];
    return draft.lots.length !== lots.length || draft.lots.some(lot => !lots.includes(lot))
        || draft.start_date !== (applied?.start_date ?? '') || draft.end_date !== (applied?.end_date ?? '')
        || draft.alert_status !== (applied?.alert_status ?? '');
});
const dateFormat = new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'medium', timeZone: 'UTC', hourCycle: 'h23' });

function lotQuery(filters) {
    const query = new URLSearchParams();
    if (filters?.lots?.length) {
        for (const lot of filters.lots) query.append('lots[]', lot);
        query.set('start_date', filters.start_date);
        query.set('end_date', filters.end_date);
    }
    return query;
}

function orderQuery(filters) {
    const query = lotQuery(filters);
    if (filters?.alert_status) query.set('alert_status', filters.alert_status);
    return query;
}

async function loadLots() {
    lotRequest?.abort();
    const request = new AbortController();
    lotRequest = request;
    loadingLots.value = true;
    lotError.value = '';
    try {
        const result = await api('/medications', { signal: request.signal });
        if (request.signal.aborted) return;
        const namesByLot = new Map();
        for (const medication of result.data) {
            const lot = medication.lot_number;
            if (!namesByLot.has(lot)) namesByLot.set(lot, new Set());
            namesByLot.get(lot).add(medication.name);
        }
        lotOptions.value = [...namesByLot.keys()].sort().map(lot => ({
            value: lot,
            label: lot + ' · ' + [...namesByLot.get(lot)].join(', '),
        }));
    } catch (cause) {
        if (!request.signal.aborted) lotError.value = cause.message || 'Could not load lot numbers.';
    } finally {
        if (lotRequest === request) loadingLots.value = false;
    }
}

async function loadOrders(page = 1, refreshMedications = false) {
    activeRequest?.abort();
    const request = new AbortController();
    activeRequest = request;
    requestedPage = page;
    loading.value = true;
    loadError.value = '';

    try {
        const filters = appliedFilters.value;
        const query = orderQuery(filters);
        query.set('page', page);
        const options = { signal: request.signal };
        const [result, medicationResult] = await Promise.all([
            api('/orders?' + query, options),
            refreshMedications && filters?.lots?.length ? api('/medications/search?' + lotQuery(filters), options) : null,
        ]);
        if (request.signal.aborted) return;
        if (page > result.pagination.last_page) return loadOrders(result.pagination.last_page, refreshMedications);

        orders.value = result.data;
        for (const order of result.data) {
            if (selectedOrders.has(order.id)) selectedOrders.set(order.id, order);
        }
        pagination.value = result.pagination;
        if (medicationResult) medications.value = medicationResult.data;
    } catch (exception) {
        if (!request.signal.aborted) {
            loadError.value = exception.message || 'Could not load the orders.';
            orders.value = [];
            medications.value = [];
            pagination.value = null;
        }
    } finally {
        if (activeRequest === request) loading.value = false;
    }
}

function applyFilters(filters) {
    medications.value = [];
    error.value = '';
    notice.value = '';
    appliedFilters.value = filters;
    Object.assign(draft, { lots: [], start_date: '', end_date: '', alert_status: '' }, filters);
    loadOrders(1, true);
}

function search() {
    if (!canRead.value) return;
    if (!draft.lots.length) {
        const applied = appliedFilters.value;
        const noDates = !draft.start_date && !draft.end_date;
        const sameDates = draft.start_date === applied?.start_date && draft.end_date === applied?.end_date;
        if (!noDates && !sameDates) {
            error.value = 'Select at least one lot.';
            return;
        }
        applyFilters(draft.alert_status ? { alert_status: draft.alert_status } : null);
        return;
    }
    const end = draft.end_date || isoDate(new Date());
    const start = draft.start_date || windowStart(end);
    if (start > end) {
        error.value = 'The end date must be on or after the start date.';
        return;
    }
    applyFilters({ lots: [...draft.lots], start_date: start, end_date: end, alert_status: draft.alert_status });
}

function changePage(page) {
    if (loading.value) return;
    loadOrders(page);
}

async function exportResults() {
    if (!canRead.value || !orders.value.length || loading.value || exporting.value) return;
    const filters = appliedFilters.value;
    exporting.value = true;
    error.value = '';
    try {
        await downloadOrders(orderQuery(filters));
    } catch (exception) {
        if (appliedFilters.value === filters) error.value = exception.message || 'Could not download the CSV file.';
    } finally {
        exporting.value = false;
    }
}

function selectOrders(rows, checked) {
    if (!canSendAlerts.value || loading.value) return;
    for (const order of rows) {
        if (checked) selectedOrders.set(order.id, order);
        else selectedOrders.delete(order.id);
    }
}

function openDialog(mode, order = null) {
    if (!canRead.value || loading.value) return;
    if ((mode === 'form' && !canWrite.value) || (mode === 'delete' && !canDelete.value)) return;
    notice.value = '';
    deleteError.value = '';
    if (mode === 'alert') {
        if (!canSendAlerts.value) return;
        const recipients = order ? [order] : Array.from(selectedOrders.values());
        if (recipients.length) dialog.value = { mode, orders: recipients, bulk: !order };
        return;
    }
    dialog.value = { mode, order };
}

function orderSaved(order, message) {
    const created = !dialog.value?.order;
    selectedOrders.delete(order.id);
    dialog.value = created ? { mode: 'order', order } : null;
    notice.value = message;
    loadOrders(created ? 1 : pagination.value.current_page, true);
}

async function deleteOrder() {
    if (deleting.value || !canDelete.value || dialog.value?.mode !== 'delete') return;
    const order = dialog.value.order;
    deleting.value = true;
    deleteError.value = '';
    try {
        const result = await api('/orders/' + order.id, { method: 'DELETE' });
        selectedOrders.delete(order.id);
        dialog.value = null;
        notice.value = result.message;
        loadOrders(pagination.value.current_page, true);
    } catch (cause) {
        deleteError.value = cause.message;
    } finally {
        deleting.value = false;
    }
}

function alertSubmitted(message, coveredOrderIds) {
    if (dialog.value?.bulk) {
        for (const id of coveredOrderIds) selectedOrders.delete(id);
    }
    dialog.value = null;
    notice.value = message;
}

watch(canRead, (hasPermission) => {
    if (hasPermission) {
        loadLots();
        applyFilters(null);
    } else {
        activeRequest?.abort();
        lotRequest?.abort();
        lotOptions.value = [];
        selectedOrders.clear();
        dialog.value = null;
        appliedFilters.value = null;
        orders.value = [];
        medications.value = [];
        pagination.value = null;
    }
}, { immediate: true });

watch(canSendAlerts, (hasPermission) => {
    if (hasPermission && canRead.value) {
        loadOrders(pagination.value?.current_page ?? 1, true);
    } else {
        selectedOrders.clear();
        if (dialog.value?.mode === 'alert') dialog.value = null;
    }
});

onBeforeUnmount(() => {
    activeRequest?.abort();
    lotRequest?.abort();
});
</script>

<template>
    <div class="workspace-main">
        <p v-if="!canRead" class="notice notice--error" role="alert">
            You do not have permission to view orders.
        </p>
        <template v-else>
            <section class="management-panel" aria-labelledby="results-heading" :aria-busy="loading">
                <div class="management-heading orders-heading">
                    <ViewHeading id="results-heading" :icon="icon">Orders</ViewHeading>
                    <div class="results-actions">
                        <BaseButton action="export" show-label :title="exporting ? 'Exporting…' : 'Export CSV'"
                            :aria-busy="exporting" :disabled="!orders.length || loading || exporting" @click="exportResults">CSV</BaseButton>
                        <BaseButton v-if="canWrite" action="add" title="Create order" :disabled="loading" @click="openDialog('form')" />
                    </div>
                </div>
                <form class="search-fields" aria-label="Search orders" @submit.prevent="search">
                    <SearchableSelect v-model="draft.lots" :options="lotOptions" label="Lot numbers" search-label="Search lots" multiple
                        :placeholder="loadingLots ? 'Loading lots…' : 'Select lots'" :disabled="loadingLots || !lotOptions.length" />
                    <label class="field">
                        Start date
                        <input v-model="draft.start_date" type="date" :max="draft.end_date || '9999-12-31'">
                    </label>
                    <label class="field">
                        End date
                        <input v-model="draft.end_date" type="date" :min="draft.start_date || undefined" max="9999-12-31">
                    </label>
                    <SearchableSelect v-model="draft.alert_status" :options="statusOptions" label="Alert status" search-label="Search statuses" />
                    <div class="filter-actions">
                        <BaseButton action="search" title="Search" show-label type="submit" />
                        <BaseButton action="close" title="Clear filters" :disabled="!appliedFilters && !filtersChanged"
                            @click="applyFilters(null)" />
                    </div>
                </form>
                <div v-if="lotError" class="notice notice--error" role="alert">
                    {{ lotError }} <BaseButton action="retry" title="Reload lot numbers" @click="loadLots" />
                </div>
                <p v-else-if="!loadingLots && !lotOptions.length" class="applied-lot" role="status">No medication lots registered.</p>
                <p v-if="appliedFilters?.lots?.length && !loading" class="applied-lot">
                    {{ appliedFilters.lots.length === 1 ? 'Lot' : 'Lots' }} <strong>{{ appliedFilters.lots.join(', ') }}</strong>
                    <template v-if="medications.length"> · {{ [...new Set(medications.map(medication => medication.name))].join(', ') }}</template>
                </p>
                <p v-else-if="lotOptions.length && !appliedFilters" class="applied-lot">Lot searches default to the last 30 days.</p>
                <p v-if="filtersChanged && !loading" class="filter-reminder" role="status">
                    Select Search to apply your filters.
                </p>
                <p v-if="error" class="notice notice--error" role="alert">{{ error }}</p>
                <p v-if="notice" class="notice" role="status">{{ notice }}</p>
                <div v-if="canSendAlerts" class="selection-toolbar">
                    <div class="selection-actions">
                        <label class="page-selection">
                            <input type="checkbox" :disabled="loading || !orders.length"
                                :checked="orders.length > 0 && selectedOnPage === orders.length"
                                :indeterminate.prop="selectedOnPage > 0 && selectedOnPage < orders.length"
                                @change="selectOrders(orders, $event.target.checked)">
                            <span>Select all orders on this page</span>
                        </label>
                        <BaseButton action="alert" title="Alert selected" show-label
                            :disabled="!selectedOrders.size || loading" @click="openDialog('alert')" />
                    </div>
                </div>
                <p v-if="loading" class="results-message" role="status">Loading orders…</p>
                <div v-else-if="loadError" class="notice notice--error" role="alert">
                    {{ loadError }} <BaseButton action="retry" title="Reload orders" @click="loadOrders(requestedPage, true)" />
                </div>
                <OrdersTable v-else-if="pagination" :orders="orders" :pagination="pagination" :can-alert="canSendAlerts"
                    :can-write="canWrite" :can-delete="canDelete" :filtered="Boolean(appliedFilters)"
                    :selected-ids="selectedIds"
                    @select-orders="selectOrders" @page="changePage" @open="openDialog" />
            </section>
        </template>
    </div>

    <AlertDialog v-if="dialog?.mode === 'alert'" :orders="dialog.orders" :filters="appliedFilters" :sms-trial-mode="smsTrialMode"
        @close="dialog = null" @submitted="alertSubmitted" @processed="loadOrders(requestedPage)" />
    <OrderForm v-else-if="dialog?.mode === 'form' && canWrite" :order-id="dialog.order?.id" :can-delete-items="canDelete"
        @saved="orderSaved" @close="dialog = null" />
    <OrderDetails v-else-if="dialog?.mode === 'order'" :order-id="dialog.order.id" :initial-notice="notice" @close="dialog = null" />
    <CustomerDetails v-else-if="dialog?.mode === 'buyer'" :customer-id="dialog.order.customer_id" @close="dialog = null" />
    <BaseDialog v-else-if="dialog?.mode === 'delete' && canDelete" :icon="icon" title="Delete order" :busy="deleting" @close="dialog = null">
        <p>Delete the order for <strong>{{ dialog.order.customer.name }}</strong> from
            {{ dateFormat.format(new Date(dialog.order.purchase_date)) }} UTC and its medication lines?</p>
        <p>Orders with recorded alerts cannot be deleted.</p>
        <p v-if="deleteError" class="notice notice--error" role="alert">{{ deleteError }}</p>
        <template #actions>
            <BaseButton action="cancel" title="Cancel" :disabled="deleting" @click="dialog = null" />
            <BaseButton action="delete" title="Confirm order deletion" :disabled="deleting" @click="deleteOrder" />
        </template>
    </BaseDialog>
</template>

<style scoped>
.search-fields { padding: 14px var(--table-inset); border-top: 1px solid var(--border); display: grid; grid-template-columns: minmax(135px, 1.6fr) repeat(2, minmax(130px, 1fr)) minmax(125px, 1fr) auto; align-items: end; gap: 12px; }
.search-fields .field, .search-fields input, .search-fields select { min-width: 0; }
.filter-actions { display: flex; gap: 6px; }
.orders-heading { flex-wrap: wrap; }
.results-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.selection-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 16px; margin: 12px var(--table-inset) 0; }
.selection-actions, .page-selection { display: inline-flex; align-items: center; gap: 8px; }
.selection-actions { max-width: 100%; }
.selection-actions button { flex: none; }
.page-selection { min-height: 32px; font-size: .9rem; color: var(--navy); }
.page-selection input { flex: none; width: 18px; height: 18px; margin: 0; accent-color: var(--teal); }
.applied-lot { margin: 0 var(--table-inset) 10px; color: var(--muted); font-size: .9rem; overflow-wrap: anywhere; }
.applied-lot strong { font-weight: 600; color: var(--ink); }
.results-message { margin: 0; padding: 30px 20px; text-align: center; color: var(--muted); border-top: 1px solid var(--border); }
.filter-reminder { margin: 0; padding: 10px 25px; background: #f8f3e7; color: #644b14; font-size: .9rem; }
@media (max-width: 1080px) {
    .search-fields { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 760px) {
    .page-selection { min-height: 44px; }
}
@media (max-width: 480px) {
    .search-fields > :first-child, .filter-actions { grid-column: 1 / -1; }
    .orders-heading { align-items: flex-start; }
}
@media (max-width: 370px) {
    .search-fields { grid-template-columns: minmax(0, 1fr); }
}
</style>
