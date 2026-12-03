<script setup>
import BaseButton from './BaseButton.vue';
import TablePagination from './TablePagination.vue';

defineProps({
    orders: { type: Array, required: true },
    pagination: { type: Object, required: true },
    canAlert: { type: Boolean, required: true },
    filtersChanged: { type: Boolean, required: true },
});
defineEmits(['open', 'page']);

const dateFormat = new Intl.DateTimeFormat('en-US', {
    day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC',
});
</script>

<template>
    <div v-if="orders.length" class="management-scroll">
        <table class="management-table order-list-table" aria-label="Order search results">
            <thead>
                <tr>
                    <th scope="col">Customer</th>
                    <th scope="col" class="column-date">Purchase date (UTC)</th>
                    <th scope="col" class="column-actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="order in orders" :key="order.id">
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
.buyer-name, .buyer-email { display: block; overflow-wrap: anywhere; }
.buyer-name { font-weight: 600; }
.buyer-email { color: var(--muted); font-size: .83rem; }
.empty-results { margin: 0; padding: 36px 20px; border-top: 1px solid var(--border); text-align: center; color: var(--muted); }
</style>
