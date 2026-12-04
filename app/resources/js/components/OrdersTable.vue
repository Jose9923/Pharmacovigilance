<script setup>
import { computed } from 'vue';
import BaseButton from './BaseButton.vue';
import TablePagination from './TablePagination.vue';

const props = defineProps({
    orders: { type: Array, required: true },
    appliedLots: { type: Array, default: () => [] },
    pagination: { type: Object, required: true },
    canAlert: { type: Boolean, required: true },
    canWrite: Boolean,
    canDelete: Boolean,
    filtered: Boolean,
    selectedIds: { type: Set, required: true },
});
defineEmits(['open', 'page', 'select-orders']);

const matchingLots = computed(() => new Set(props.appliedLots));
const rows = computed(() => props.orders.map(order => {
    const lots = order.lot_numbers ?? [];
    const matches = lots.filter(lot => matchingLots.value.has(lot));
    const others = lots.filter(lot => !matchingLots.value.has(lot));
    return {
        order,
        visibleLots: [...matches, ...others].slice(0, 2),
        extraLots: Math.max(0, lots.length - 2),
    };
}));

const dateFormat = new Intl.DateTimeFormat('en-US', {
    day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC',
});
const timeFormat = new Intl.DateTimeFormat('en-US', {
    timeStyle: 'medium', timeZone: 'UTC', hourCycle: 'h23',
});

const statusLabels = {
    pending: 'Pending',
    email_pending: 'Email pending',
    sms_pending: 'SMS pending',
    sent: 'Sent',
};

function channelSummary(order) {
    if (order.sms_status === 'unavailable') return 'Email only';
    if (order.alert_status === 'email_pending') return 'SMS sent';
    if (order.alert_status === 'sms_pending') return 'Email sent';
    return 'Email and SMS';
}
</script>

<template>
    <div v-if="orders.length" class="management-scroll">
        <table class="management-table order-list-table" aria-label="Orders">
            <thead>
                <tr>
                    <th v-if="canAlert" scope="col" class="selection-column">Select</th>
                    <th scope="col" class="order-number-column">Order #</th>
                    <th scope="col">Customer</th>
                    <th scope="col">Lot numbers</th>
                    <th scope="col" class="column-date">Purchase date (UTC)</th>
                    <th scope="col">Alert status</th>
                    <th scope="col" class="column-actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="{ order, visibleLots, extraLots } in rows" :key="order.id">
                    <td v-if="canAlert" data-label="Select">
                        <label class="row-selection">
                            <input type="checkbox" :checked="selectedIds.has(order.id)"
                                :aria-label="`Select order #${order.id} for ${order.customer.name}`"
                                @change="$emit('select-orders', [order], $event.target.checked)">
                        </label>
                    </td>
                    <td data-label="Order #">{{ order.id }}</td>
                    <td data-label="Customer">
                        <div>
                            <span class="buyer-name">{{ order.customer.name }}</span>
                            <span class="buyer-email">{{ order.customer.email }}</span>
                        </div>
                    </td>
                    <td data-label="Lot numbers">
                        <ul v-if="visibleLots.length" class="order-lots">
                            <li v-for="lot in visibleLots" :key="lot">
                                <mark v-if="matchingLots.has(lot)">{{ lot }}</mark>
                                <span v-else>{{ lot }}</span>
                            </li>
                            <li v-if="extraLots" class="more-lots" title="View order to see all lots">
                                <span aria-hidden="true">+{{ extraLots }}</span>
                                <span class="sr-only">{{ extraLots }} more. View order to see all lots.</span>
                            </li>
                        </ul>
                        <span v-else>No lots</span>
                    </td>
                    <td data-label="Purchase date (UTC)" class="column-date">
                        <time :datetime="order.purchase_date">
                            <span>{{ dateFormat.format(new Date(order.purchase_date)) }}</span>
                            <span>{{ timeFormat.format(new Date(order.purchase_date)) }}</span>
                        </time>
                    </td>
                    <td data-label="Alert status">
                        <div>
                            <span class="alert-status" :class="{ 'alert-status--sent': order.alert_status === 'sent' }">
                                {{ statusLabels[order.alert_status] }}
                            </span>
                            <span class="channel-summary">{{ channelSummary(order) }}</span>
                        </div>
                    </td>
                    <td data-label="Actions" class="column-actions">
                        <div class="action-group">
                            <BaseButton v-if="canAlert && order.alert_status !== 'sent'" action="alert" title="Send alert"
                                @click="$emit('open', 'alert', order)" />
                            <BaseButton action="view" title="View order" @click="$emit('open', 'order', order)" />
                            <BaseButton action="buyer" title="View customer" @click="$emit('open', 'buyer', order)" />
                            <BaseButton v-if="canWrite" action="edit" title="Edit order" @click="$emit('open', 'form', order)" />
                            <BaseButton v-if="canDelete" action="delete" title="Delete order" @click="$emit('open', 'delete', order)" />
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <p v-else class="empty-results" role="status">{{ filtered ? 'No orders match these filters.' : 'No orders yet.' }}</p>
    <TablePagination :pagination="pagination" singular="order" plural="orders"
        aria-label="Order results pages" @page="$emit('page', $event)" />
</template>

<style scoped>
.row-selection { display: inline-flex; align-items: center; min-width: 32px; min-height: 32px; justify-content: center; justify-self: center; }
.row-selection input { width: 18px; height: 18px; margin: 0; accent-color: var(--teal); }
.selection-column { width: 1%; }
.order-number-column { width: 1%; white-space: nowrap; }
.order-lots { display: flex; align-items: center; justify-content: center; gap: .2rem .5rem; flex-wrap: wrap; margin: 0; padding: 0; list-style: none; }
.order-lots li { min-width: 0; max-width: 100%; }
.order-lots mark { padding: 0 .2rem; border-radius: 2px; color: #185c51; background: #e4f0ed; font-weight: 700; }
.more-lots { color: var(--muted); font-size: .83rem; }
.buyer-name, .buyer-email { display: block; overflow-wrap: anywhere; }
.buyer-name { font-weight: 600; }
.buyer-email, .channel-summary { display: block; color: var(--muted); font-size: .83rem; }
.alert-status { display: inline-block; padding: 2px 8px; border-radius: 4px; color: #714b12; background: #fff1d4; font-weight: 600; }
.alert-status--sent { color: #185c51; background: #e4f0ed; }
.channel-summary { margin-top: 2px; }
.order-list-table th.column-date { width: 23%; }
.empty-results { margin: 0; padding: 36px 20px; border-top: 1px solid var(--border); text-align: center; color: var(--muted); }
@media (max-width: 740px) {
    .row-selection { min-width: 44px; min-height: 44px; }
    .order-list-table .column-actions .action-group { max-width: 100%; flex-wrap: wrap; }
}
@media (max-width: 480px) {
    .order-list-table td.column-actions { grid-template-columns: minmax(0, 1fr); }
}
</style>
