<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { api, downloadOrders } from '../api.js';
import BaseDialog from './BaseDialog.vue';
import BaseButton from './BaseButton.vue';
import OrderForm from './OrderForm.vue';
import OrderDetails from './OrderDetails.vue';
import TablePagination from './TablePagination.vue';
import ViewHeading from './ViewHeading.vue';

const props = defineProps({
    session: { type: Object, required: true },
    icon: { type: String, required: true },
    ownOnly: Boolean,
});
const title = computed(() => props.ownOnly ? 'My orders' : 'Orders');
const canRead = computed(() => props.session.permissions.includes(props.ownOnly ? 'orders.own.read' : 'operations.read'));
const canWrite = computed(() => !props.ownOnly && props.session.permissions.includes('operations.write'));
const canDelete = computed(() => !props.ownOnly && props.session.permissions.includes('operations.delete'));
const orders = ref([]);
const pagination = ref({ current_page: 1, last_page: 1, per_page: 15, total: 0 });
const loading = ref(false);
const error = ref('');
const notice = ref('');
const exporting = ref(false);
const exportError = ref('');
const dialog = ref('');
const selected = ref(null);
const deleting = ref(false);
const deleteError = ref('');
const dateFormat = new Intl.DateTimeFormat('en-US', {
    year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC',
});
const timeFormat = new Intl.DateTimeFormat('en-US', {
    timeStyle: 'medium', timeZone: 'UTC', hourCycle: 'h23',
});
let request;
let requestedPage = 1;

async function load(page = 1) {
    request?.abort();
    const controller = new AbortController();
    request = controller;
    requestedPage = page;
    loading.value = true;
    error.value = '';
    try {
        const result = await api(`/orders?page=${page}`, { signal: controller.signal });
        if (controller.signal.aborted) return;
        if (page > result.pagination.last_page) {
            return load(result.pagination.last_page);
        }
        orders.value = result.data;
        pagination.value = result.pagination;
    } catch (cause) {
        if (!controller.signal.aborted) error.value = cause.message;
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}

watch(canRead, (allowed) => {
    if (allowed) load();
    else {
        request?.abort();
        orders.value = [];
        dialog.value = '';
    }
}, { immediate: true });
onBeforeUnmount(() => request?.abort());

async function exportOrders() {
    if (!props.ownOnly || !canRead.value || exporting.value) return;
    exporting.value = true;
    exportError.value = '';
    try {
        await downloadOrders();
    } catch (cause) {
        exportError.value = cause.message || 'Could not export your orders.';
    } finally {
        exporting.value = false;
    }
}

function open(mode, order = null) {
    selected.value = order;
    dialog.value = mode;
    deleteError.value = '';
    notice.value = '';
}

function orderLabel(order) {
    const date = new Date(order.purchase_date);
    const when = dateFormat.format(date) + ' at ' + timeFormat.format(date) + ' UTC';
    return props.ownOnly ? `order from ${when}` : `order for ${order.customer.name} on ${when}`;
}

function saved(order, message) {
    const created = !selected.value;
    selected.value = order;
    notice.value = message;
    dialog.value = created ? 'detail' : '';
    load(created ? 1 : pagination.value.current_page);
}

async function remove() {
    if (deleting.value || !canDelete.value) return;
    deleting.value = true;
    deleteError.value = '';
    try {
        const result = await api(`/orders/${selected.value.id}`, { method: 'DELETE' });
        notice.value = result.message;
        dialog.value = '';
        load(pagination.value.current_page);
    } catch (cause) {
        deleteError.value = cause.message;
    } finally {
        deleting.value = false;
    }
}
</script>

<template>
    <section class="management-panel" aria-labelledby="orders-heading">
        <div class="management-heading">
            <ViewHeading id="orders-heading" :icon="icon">{{ title }}</ViewHeading>
            <BaseButton v-if="ownOnly && canRead" action="export" :title="exporting ? 'Exporting…' : 'Export CSV'"
                :disabled="exporting || loading || !orders.length" @click="exportOrders" />
            <BaseButton v-if="canRead && canWrite" action="add" title="Create order" @click="open('form')" />
        </div>
        <p v-if="!canRead" class="notice" role="status">You don’t have permission to view orders.</p>
        <template v-else>
            <p v-if="notice" class="notice" role="status">{{ notice }}</p>
            <p v-if="exportError" class="notice notice--error" role="alert">{{ exportError }}</p>
            <p v-if="loading" class="order-status" role="status">Loading orders…</p>
            <div v-else-if="error" class="notice notice--error" role="alert">
                {{ error }} <BaseButton action="retry" title="Reload orders" @click="load(requestedPage)" />
            </div>
            <template v-else>
                <div v-if="orders.length" class="management-scroll">
                    <table class="management-table order-list-table" :aria-label="title">
                        <thead><tr>
                            <th v-if="!ownOnly" scope="col">Customer</th>
                            <th scope="col" class="column-date">Purchase date (UTC)</th>
                            <th v-if="ownOnly" scope="col">Medications</th>
                            <th scope="col" class="column-actions">Actions</th>
                        </tr></thead>
                        <tbody><tr v-for="order in orders" :key="order.id">
                            <td v-if="!ownOnly" data-label="Customer">{{ order.customer.name }}</td>
                            <td data-label="Purchase date (UTC)" class="column-date">
                                <time :datetime="order.purchase_date">
                                    <span>{{ dateFormat.format(new Date(order.purchase_date)) }}</span>
                                    <span>{{ timeFormat.format(new Date(order.purchase_date)) }}</span>
                                </time>
                            </td>
                            <td v-if="ownOnly" data-label="Medications">{{ order.medications_count }}</td>
                            <td data-label="Actions" class="column-actions"><div class="action-group">
                                <BaseButton action="view" :title="`View ${orderLabel(order)}`" @click="open('detail', order)" />
                                <BaseButton v-if="canWrite" action="edit" :title="`Edit ${orderLabel(order)}`" @click="open('form', order)" />
                                <BaseButton v-if="canDelete" action="delete" :title="`Delete ${orderLabel(order)}`" @click="open('delete', order)" />
                            </div></td>
                        </tr></tbody>
                    </table>
                </div>
                <p v-else class="order-status" role="status">{{ ownOnly ? 'You have no orders yet.' : 'No orders yet.' }}</p>
                <TablePagination :pagination="pagination" singular="order" plural="orders" aria-label="Order list pages" @page="load" />
            </template>
        </template>
    </section>

    <OrderForm v-if="dialog === 'form' && canWrite" :order-id="selected?.id" :can-delete-items="canDelete"
        @saved="saved" @close="dialog = ''" />
    <OrderDetails v-if="dialog === 'detail' && canRead" :order-id="selected.id" :initial-notice="notice" @close="dialog = ''" />
    <BaseDialog v-if="dialog === 'delete' && canDelete" :icon="icon" title="Delete order" :busy="deleting" @close="dialog = ''">
        <p>Delete the <strong>{{ orderLabel(selected) }}</strong> and its medication lines?</p>
        <p>Orders with recorded alerts cannot be deleted.</p>
        <p v-if="deleteError" class="notice notice--error" role="alert">{{ deleteError }}</p>
        <template #actions>
            <BaseButton action="cancel" title="Cancel" :disabled="deleting" @click="dialog = ''" />
            <BaseButton action="delete" title="Confirm order deletion" :disabled="deleting" @click="remove" />
        </template>
    </BaseDialog>
</template>

<style scoped>
.order-status { margin: 0; padding: 1rem 1.25rem; color: var(--muted); }
</style>
