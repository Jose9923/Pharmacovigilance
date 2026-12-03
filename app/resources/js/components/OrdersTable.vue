<script setup>
import { computed } from 'vue';
import BaseButton from './BaseButton.vue';
import TablePagination from './TablePagination.vue';

const props = defineProps({
    orders: { type: Array, required: true },
    pagination: { type: Object, required: true },
    canAlert: { type: Boolean, required: true },
    filtersChanged: { type: Boolean, required: true },
    selectedIds: { type: Set, required: true },
});
defineEmits(['open', 'page', 'select-orders']);

const selectedOnPage = computed(() => props.orders.filter(order => props.selectedIds.has(order.id)).length);

const dateFormat = new Intl.DateTimeFormat('en-US', {
    day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC',
});
</script>

<template>
    <div v-if="orders.length" class="management-scroll">
        <label v-if="canAlert" class="page-selection">
            <input type="checkbox" :checked="selectedOnPage === orders.length"
                :indeterminate.prop="selectedOnPage > 0 && selectedOnPage < orders.length" :disabled="filtersChanged"
                @change="$emit('select-orders', orders, $event.target.checked)">
            Select all orders on this page
        </label>
        <table class="management-table order-list-table" aria-label="Order search results">
            <thead>
                <tr>
                    <th v-if="canAlert" scope="col" class="selection-column">Select</th>
                    <th scope="col">Customer</th>
                    <th scope="col" class="column-date">Purchase date (UTC)</th>
                    <th scope="col" class="column-actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(order, index) in orders" :key="order.id">
                    <td v-if="canAlert" data-label="Select">
                        <label class="row-selection">
                            <input type="checkbox" :checked="selectedIds.has(order.id)" :disabled="filtersChanged"
                                :aria-label="`Select order for ${order.customer.name}, ${dateFormat.format(new Date(order.purchase_date))}, row ${index + 1}`"
                                @change="$emit('select-orders', [order], $event.target.checked)">
                        </label>
                    </td>
                    <td data-label="Customer">
                        <div>
                            <span class="buyer-name">{{ order.customer.name }}</span>
                            <span class="buyer-email">{{ order.customer.email }}</span>
                        </div>
                    </td>
                    <td data-label="Purchase date (UTC)" class="column-date">
                        <time :datetime="order.purchase_date">{{ dateFormat.format(new Date(order.purchase_date)) }}</time>
                    </td>
                    <td data-label="Actions" class="column-actions">
                        <div class="action-group">
                            <BaseButton action="view" title="View order" @click="$emit('open', 'order', order)" />
                            <BaseButton v-if="canAlert" action="alert" title="Send alert" :disabled="filtersChanged"
                                @click="$emit('open', 'alert', order)" />
                            <BaseButton action="buyer" title="View customer" @click="$emit('open', 'buyer', order)" />
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <p v-else class="empty-results" role="status">No orders match this lot and date range.</p>
    <TablePagination :pagination="pagination" singular="order" plural="orders" :disabled="filtersChanged"
        aria-label="Order results pages" @page="$emit('page', $event)" />
</template>

<style scoped>
.page-selection, .row-selection { display: inline-flex; align-items: center; min-height: 32px; color: var(--navy); }
.page-selection { gap: 8px; margin-bottom: 6px; padding-inline: 6px; font-size: .9rem; }
.row-selection { min-width: 32px; justify-content: center; justify-self: center; }
.page-selection input, .row-selection input { width: 18px; height: 18px; margin: 0; accent-color: var(--teal); }
.selection-column { width: 1%; }
.buyer-name, .buyer-email { display: block; overflow-wrap: anywhere; }
.buyer-name { font-weight: 600; }
.buyer-email { color: var(--muted); font-size: .83rem; }
.empty-results { margin: 0; padding: 36px 20px; border-top: 1px solid var(--border); text-align: center; color: var(--muted); }
@media (max-width: 740px) {
    .page-selection, .row-selection { min-height: 44px; }
    .row-selection { min-width: 44px; }
}
</style>
