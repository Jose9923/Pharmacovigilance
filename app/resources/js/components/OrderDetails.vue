<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { api } from '../api.js';
import BaseDialog from './BaseDialog.vue';
import BaseButton from './BaseButton.vue';
import ViewHeading from './ViewHeading.vue';

const props = defineProps({
    orderId: { type: Number, required: true },
    initialNotice: { type: String, default: '' },
});
const emit = defineEmits(['close']);
const order = ref(null);
const loading = ref(true);
const loadError = ref('');
const controller = new AbortController();
const dateFormat = new Intl.DateTimeFormat('en-US', {
    dateStyle: 'short', timeStyle: 'medium', timeZone: 'UTC', hourCycle: 'h23',
});

async function loadOrder() {
    loading.value = true;
    loadError.value = '';
    try {
        const result = await api(`/orders/${props.orderId}`, { signal: controller.signal });
        order.value = result.data;
    } catch (cause) {
        if (!controller.signal.aborted) loadError.value = cause.message;
    } finally {
        loading.value = false;
    }
}

onMounted(loadOrder);
onBeforeUnmount(() => controller.abort());
</script>

<template>
    <BaseDialog icon="orders" title="Order details" @close="emit('close')">
        <p v-if="initialNotice" class="notice" role="status">{{ initialNotice }}</p>
        <p v-if="loading" role="status">Loading order…</p>
        <p v-else-if="loadError" class="notice notice--error" role="alert">{{ loadError }}</p>
        <template v-else-if="order">
            <dl class="detail-list-grid">
                <div><dt>Customer</dt><dd>{{ order.customer.name }}</dd></div>
                <div><dt>Email</dt><dd>{{ order.customer.email }}</dd></div>
                <div><dt>Purchase date (UTC)</dt><dd><time :datetime="order.purchase_date">{{ dateFormat.format(new Date(order.purchase_date)) }}</time></dd></div>
            </dl>
            <ViewHeading as="h3" icon="medications" class="items-heading">Medications in this order</ViewHeading>
            <ul v-if="order.medications.length" class="order-items">
                <li v-for="medication in order.medications" :key="medication.pivot.id">
                    <strong>{{ medication.name }}</strong><small>Lot {{ medication.lot_number }}</small>
                </li>
            </ul>
            <p v-else>This order has no medications yet.</p>
        </template>
        <template #actions>
            <BaseButton v-if="loadError" action="retry" title="Reload order" @click="loadOrder" />
            <BaseButton action="close" title="Close" @click="emit('close')" />
        </template>
    </BaseDialog>
</template>

<style scoped>
.items-heading { margin: 1.25rem 0 .5rem; font-size: 1rem; }
.order-items { list-style: none; margin: 0; padding: 0; }
.order-items li { padding: .6rem 0; border-bottom: 1px solid var(--border); }
.order-items small { display: block; color: var(--muted); margin-top: .25rem; }
</style>
