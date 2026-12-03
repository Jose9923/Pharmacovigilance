<script setup>
import BaseButton from './BaseButton.vue';
import { computed, ref, watch } from 'vue';
import { api } from '../api.js';
import BaseDialog from './BaseDialog.vue';
import ViewHeading from './ViewHeading.vue';

const props = defineProps({
    mode: { type: String, required: true },
    order: { type: Object, required: true },
    filters: { type: Object, required: true },
});
const emit = defineEmits(['close', 'sent']);
const detail = ref(null);
const loading = ref(false);
const sending = ref(false);
const completed = ref(false);
const error = ref('');
const retry = ref(0);
const buyer = computed(() => props.order.customer);
const title = computed(() => ({
    order: 'Order details',
    buyer: 'Customer details',
    alert: 'Send alert to customer',
})[props.mode]);
const dateFormat = new Intl.DateTimeFormat('en-US', { dateStyle: 'long', timeZone: 'UTC' });

watch([() => props.mode, () => props.order.id, () => props.order.customer_id, retry], async ([mode, id, customerId], _, onCleanup) => {
    let current = true;
    onCleanup(() => { current = false; });
    detail.value = null;
    error.value = '';
    completed.value = false;
    loading.value = mode !== 'alert';
    if (mode === 'alert') return;

    try {
        const response = await api(mode === 'order' ? `/orders/${id}` : `/customers/${customerId}`);
        if (current) detail.value = response.data;
    } catch (cause) {
        if (current) error.value = cause.message || 'Could not load the details.';
    } finally {
        if (current) loading.value = false;
    }
}, { immediate: true });

async function sendAlert() {
    if (sending.value || completed.value || !props.filters.lot) return;
    sending.value = true;
    error.value = '';
    const { lot, start_date, end_date } = props.filters;
    const body = { lot, order_ids: [props.order.id], channels: ['email'] };
    if (start_date) body.start_date = start_date;
    if (end_date) body.end_date = end_date;

    try {
        const { data } = await api('/alerts/send', { method: 'POST', body });
        const status = data.deliveries.find(delivery => delivery.channel === 'email')?.status;
        if (status !== 'sent' && status !== 'already_sent') {
            throw new Error('Could not confirm that the email was sent.');
        }
        completed.value = true;
        emit('sent', status === 'already_sent'
            ? `${buyer.value.name} has already been emailed about this order.`
            : `Alert emailed to ${buyer.value.name}.`);
    } catch (cause) {
        error.value = cause.message || 'Could not send the alert.';
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <BaseDialog :icon="{ order: 'orders', buyer: 'customers', alert: 'alert' }[mode]" :title="title" :busy="sending" @close="emit('close')">
        <template v-if="mode === 'alert'">
            <p v-if="!filters.lot">Select a lot before sending an alert for this order.</p>
            <template v-else>
                <p><strong>{{ buyer.name }}</strong> will receive an alert about lot <strong>{{ filters.lot }}</strong> purchased on {{ dateFormat.format(new Date(order.purchase_date)) }}.</p>
                <p class="recipient"><span>Customer email</span><strong>{{ buyer.email }}</strong></p>
                <p>The email lists the affected medications and asks the customer to contact the pharmacy for guidance.</p>
            </template>
            <p v-if="sending" role="status">Sending email…</p>
        </template>

        <p v-else-if="loading" role="status">Loading details…</p>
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
            <template v-if="mode === 'alert'">
                <BaseButton action="cancel" title="Cancel" :disabled="sending" @click="emit('close')" />
                <BaseButton action="send" title="Send email" :disabled="sending || completed || !filters.lot" @click="sendAlert" />
            </template>
            <template v-else>
                <BaseButton v-if="error" action="retry" title="Retry" @click="retry++" />
                <BaseButton action="close" title="Close" @click="emit('close')" />
            </template>
        </template>
    </BaseDialog>
</template>

<style scoped>
p { margin: 0 0 14px; line-height: 1.55; }
p:last-child { margin-bottom: 0; }
.recipient { padding: 12px 14px; background: #f1f7f6; border-radius: 6px; }
.recipient span, dt, .medications span { color: var(--muted); font-size: .86rem; }
.recipient span, .recipient strong { display: block; }
.detail-list { display: grid; gap: 12px; margin: 0; }
.detail-list div { display: grid; grid-template-columns: minmax(88px, 35%) 1fr; gap: 10px; align-items: baseline; }
dd { margin: 0; font-weight: 550; }
h3 { margin: 20px 0 8px; font-size: 1rem; font-weight: 650; }
.medications { list-style: none; padding: 0; margin: 0; }
.medications li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 12px; padding: 8px 0; border-top: 1px solid var(--border); }
.dialog-error { color: #9c2828; margin: 14px 0 0; }
</style>
