<script setup>
import { ref, watch } from 'vue';
import { api } from '../api.js';
import BaseButton from './BaseButton.vue';
import BaseDialog from './BaseDialog.vue';
import ViewHeading from './ViewHeading.vue';

const props = defineProps({
    mode: { type: String, required: true },
    order: { type: Object, required: true },
});
const emit = defineEmits(['close']);
const detail = ref(null);
const loading = ref(false);
const error = ref('');
const retry = ref(0);
const dateFormat = new Intl.DateTimeFormat('en-US', { dateStyle: 'long', timeZone: 'UTC' });

watch([() => props.mode, () => props.order.id, () => props.order.customer_id, retry], async ([mode, id, customerId], _, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    detail.value = null;
    error.value = '';
    loading.value = true;
    try {
        const path = mode === 'order' ? `/orders/${id}` : `/customers/${customerId}`;
        const response = await api(path, { signal: controller.signal });
        if (!controller.signal.aborted) detail.value = response.data;
    } catch (cause) {
        if (!controller.signal.aborted) error.value = cause.message || 'Could not load the details.';
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}, { immediate: true });
</script>

<template>
    <BaseDialog :icon="mode === 'order' ? 'orders' : 'customers'" :title="mode === 'order' ? 'Order details' : 'Customer details'" @close="emit('close')">
        <p v-if="loading" role="status">Loading details…</p>
        <template v-else-if="detail">
            <dl v-if="mode === 'buyer'" class="detail-list">
                <div><dt>Name</dt><dd>{{ detail.name }}</dd></div>
                <div><dt>Email</dt><dd>{{ detail.email }}</dd></div>
                <div><dt>Phone</dt><dd>{{ detail.phone || 'Not provided' }}</dd></div>
            </dl>
            <template v-else>
                <dl class="detail-list">
                    <div><dt>Purchase date (UTC)</dt><dd>{{ dateFormat.format(new Date(detail.purchase_date)) }}</dd></div>
                    <div><dt>Customer</dt><dd>{{ detail.customer.name }}</dd></div>
                </dl>
                <ViewHeading as="h3" icon="medications">Medications in this order</ViewHeading>
                <ul v-if="detail.medications.length" class="medications">
                    <li v-for="(medication, index) in detail.medications" :key="index">
                        <strong>{{ medication.name }}</strong><span>Lot {{ medication.lot_number }}</span>
                    </li>
                </ul>
                <p v-else>This order has no medications.</p>
            </template>
        </template>
        <p v-if="error" class="dialog-error" role="alert">{{ error }}</p>

        <template #actions>
            <BaseButton v-if="error" action="retry" title="Retry" @click="retry++" />
            <BaseButton action="close" title="Close" @click="emit('close')" />
        </template>
    </BaseDialog>
</template>

<style scoped>
p { margin: 0 0 14px; line-height: 1.55; }
p:last-child { margin-bottom: 0; }
dt, .medications span { color: var(--muted); font-size: .86rem; }
.detail-list { display: grid; gap: 12px; margin: 0; }
.detail-list div { display: grid; grid-template-columns: minmax(88px, 35%) 1fr; gap: 10px; align-items: baseline; }
dd { margin: 0; font-weight: 550; }
h3 { margin: 20px 0 8px; font-size: 1rem; font-weight: 650; }
.medications { list-style: none; padding: 0; margin: 0; }
.medications li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 12px; padding: 8px 0; border-top: 1px solid var(--border); }
.dialog-error { color: #9c2828; margin: 14px 0 0; }
</style>
