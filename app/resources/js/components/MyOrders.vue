<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { api, downloadOrders } from '../api.js';
import BaseButton from './BaseButton.vue';
import OrderDetails from './OrderDetails.vue';
import TablePagination from './TablePagination.vue';
import ViewHeading from './ViewHeading.vue';

const props = defineProps({
    session: { type: Object, required: true },
    icon: { type: String, required: true },
});
const canRead = computed(() => props.session.permissions.includes('orders.own.read'));
const orders = ref([]);
const pagination = ref({ current_page: 1, last_page: 1, per_page: 15, total: 0 });
const loading = ref(false);
const error = ref('');
const exporting = ref(false);
const exportError = ref('');
const selected = ref(null);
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
        selected.value = null;
    }
}, { immediate: true });
onBeforeUnmount(() => request?.abort());

async function exportOrders() {
    if (!canRead.value || exporting.value) return;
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

function viewOrderTitle(order) {
    const date = new Date(order.purchase_date);
    return `View order from ${dateFormat.format(date)} at ${timeFormat.format(date)} UTC`;
}
</script>

<template>
    <section class="management-panel" aria-labelledby="orders-heading">
        <div class="management-heading">
            <ViewHeading id="orders-heading" :icon="icon">My orders</ViewHeading>
            <BaseButton v-if="canRead" action="export" show-label :title="exporting ? 'Exporting…' : 'Export CSV'"
                :aria-busy="exporting" :disabled="exporting || loading || !orders.length" @click="exportOrders">CSV</BaseButton>
        </div>
        <p v-if="!canRead" class="notice" role="status">You don’t have permission to view orders.</p>
        <template v-else>
            <p v-if="exportError" class="notice notice--error" role="alert">{{ exportError }}</p>
            <p v-if="loading" class="order-status" role="status">Loading orders…</p>
            <div v-else-if="error" class="notice notice--error" role="alert">
                {{ error }} <BaseButton action="retry" title="Reload orders" @click="load(requestedPage)" />
            </div>
            <template v-else>
                <div v-if="orders.length" class="management-scroll">
                    <table class="management-table order-list-table" aria-label="My orders">
                        <thead><tr>
                            <th scope="col" class="column-date">Purchase date (UTC)</th>
                            <th scope="col">Medications</th>
                            <th scope="col" class="column-actions">Actions</th>
                        </tr></thead>
                        <tbody><tr v-for="order in orders" :key="order.id">
                            <td data-label="Purchase date (UTC)" class="column-date">
                                <time :datetime="order.purchase_date">
                                    <span>{{ dateFormat.format(new Date(order.purchase_date)) }}</span>
                                    <span>{{ timeFormat.format(new Date(order.purchase_date)) }}</span>
                                </time>
                            </td>
                            <td data-label="Medications">{{ order.medications_count }}</td>
                            <td data-label="Actions" class="column-actions"><div class="action-group">
                                <BaseButton action="view" :title="viewOrderTitle(order)" @click="selected = order" />
                            </div></td>
                        </tr></tbody>
                    </table>
                </div>
                <p v-else class="order-status" role="status">You have no orders yet.</p>
                <TablePagination :pagination="pagination" singular="order" plural="orders" aria-label="Order list pages" @page="load" />
            </template>
        </template>
    </section>

    <OrderDetails v-if="selected && canRead" :order-id="selected.id" @close="selected = null" />
</template>

<style scoped>
.order-status { margin: 0; padding: 1rem 1.25rem; color: var(--muted); }
</style>
