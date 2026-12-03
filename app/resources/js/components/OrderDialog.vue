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
    smsTrialMode: Boolean,
});
const emit = defineEmits(['close', 'sent']);
const detail = ref(null);
const loading = ref(false);
const sending = ref(false);
const channels = [{ id: 'email', label: 'Email' }, { id: 'sms', label: 'SMS' }];
const selectedChannels = ref([]);
const deliveryStatus = ref({});
const error = ref('');
const retry = ref(0);
const buyer = computed(() => props.order.customer);
const hasPhone = computed(() => Boolean(buyer.value.phone?.trim()));
const trialSmsOnly = computed(() => props.smsTrialMode && selectedChannels.value.length === 1 && selectedChannels.value[0] === 'sms');
const title = computed(() => ({
    order: 'Order details',
    buyer: 'Customer details',
    alert: trialSmsOnly.value ? 'Send a test SMS' : 'Send alert to customer',
})[props.mode]);
const dateFormat = new Intl.DateTimeFormat('en-US', { dateStyle: 'long', timeZone: 'UTC' });
const pendingChannels = computed(() => selectedChannels.value.filter(channel => !confirmed(channel)));
const hasResults = computed(() => Object.keys(deliveryStatus.value).length > 0);
const sendTitle = computed(() => {
    const pending = pendingChannels.value;
    if (!pending.length) return 'Send alert';
    const sms = props.smsTrialMode ? 'test SMS' : 'SMS';
    const names = pending.map(channel => channel === 'email' ? 'email' : sms);
    const verb = pending.some(channel => deliveryStatus.value[channel]) ? 'Retry' : 'Send';
    return verb + ' ' + names.join(' and ');
});

function confirmed(channel) {
    return ['sent', 'already_sent'].includes(deliveryStatus.value[channel]);
}

function deliveryMessage(channel) {
    const trialSms = channel === 'sms' && props.smsTrialMode;
    const label = channel === 'email' ? 'Email' : 'SMS';
    switch (deliveryStatus.value[channel]) {
        case 'sent': return `${trialSms ? 'Test SMS' : label} accepted for delivery to ${buyer.value.name}.`;
        case 'already_sent':
            if (trialSms) return `An SMS was already recorded for this order. The test SMS to ${buyer.value.name} was skipped.`;
            return `${label} was already sent to ${buyer.value.name} for this order.`;
        case 'invalid_phone': return 'SMS requires a valid phone number with an international calling code.';
        case 'not_configured': return 'The SMS provider has not been configured.';
        default: return trialSms ? 'Could not confirm that Twilio accepted the test SMS.' : `Could not confirm that the ${label} provider accepted the alert.`;
    }
}

watch([() => props.mode, () => props.order.id, () => props.order.customer_id, retry], async ([mode, id, customerId], _, onCleanup) => {
    let current = true;
    onCleanup(() => { current = false; });
    detail.value = null;
    error.value = '';
    selectedChannels.value = hasPhone.value ? ['email', 'sms'] : ['email'];
    deliveryStatus.value = {};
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
    const requested = pendingChannels.value;
    if (sending.value || !requested.length || !props.filters.lot) return;
    sending.value = true;
    error.value = '';
    const { lot, start_date, end_date } = props.filters;
    const body = { lot, order_ids: [props.order.id], channels: requested };
    if (start_date) body.start_date = start_date;
    if (end_date) body.end_date = end_date;

    let deliveries;
    try {
        const { data } = await api('/alerts/send', { method: 'POST', body });
        deliveries = data?.deliveries;
    } catch (cause) {
        deliveries = cause.details?.deliveries;
        if (!Array.isArray(deliveries)) {
            error.value = cause.message || 'Could not send the alert.';
            return;
        }
    } finally {
        sending.value = false;
    }

    for (const channel of requested) {
        const delivery = Array.isArray(deliveries) && deliveries.find(item =>
            item.customer_id === buyer.value.id && item.channel === channel);
        deliveryStatus.value[channel] = delivery?.status || 'unknown';
    }
    if (!pendingChannels.value.length) {
        emit('sent', selectedChannels.value.map(deliveryMessage).join(' '));
    }
}
</script>

<template>
    <BaseDialog :icon="{ order: 'orders', buyer: 'customers', alert: 'alert' }[mode]" :title="title" :busy="sending" @close="emit('close')">
        <template v-if="mode === 'alert'">
            <p v-if="!filters.lot">Select a lot before sending an alert for this order.</p>
            <template v-else>
                <p><strong>{{ buyer.name }}</strong> purchased lot <strong>{{ filters.lot }}</strong> on {{ dateFormat.format(new Date(order.purchase_date)) }}.</p>
                <fieldset class="delivery-channels" :disabled="sending">
                    <legend>Send by</legend>
                    <div class="channel-options">
                        <label v-for="channel in channels" :key="channel.id">
                            <input v-model="selectedChannels" type="checkbox" :value="channel.id"
                                :disabled="confirmed(channel.id) || (channel.id === 'sms' && !hasPhone)">
                            {{ channel.label }}<span v-if="channel.id === 'sms' && smsTrialMode">(trial)</span>
                        </label>
                    </div>
                </fieldset>
                <p v-if="!hasPhone">SMS is unavailable because this customer has no phone number on file.</p>
                <p v-if="!selectedChannels.length">Select at least one delivery channel.</p>
                <p v-if="selectedChannels.includes('email')" class="recipient"><span>Customer email</span><strong>{{ buyer.email }}</strong></p>
                <p v-if="selectedChannels.includes('sms')" class="recipient"><span>Customer phone</span><strong>{{ buyer.phone }}</strong></p>
                <p v-if="selectedChannels.includes('email')">The email lists the affected medications and asks the customer to contact the pharmacy for guidance.</p>
                <template v-if="selectedChannels.includes('sms')">
                    <p v-if="smsTrialMode" class="notice">The test SMS uses Twilio’s preset customer support template (<code>sms_customer_support</code>). It omits the lot number and pharmacy guidance.</p>
                    <p v-else>The SMS identifies the lot and asks the customer to contact the pharmacy.</p>
                </template>
                <ul v-if="hasResults" class="delivery-results" aria-label="Delivery results" aria-live="polite">
                    <template v-for="channel in channels" :key="channel.id">
                        <li v-if="deliveryStatus[channel.id]" :class="{ 'dialog-error': !confirmed(channel.id) }">
                            {{ deliveryMessage(channel.id) }}
                        </li>
                    </template>
                </ul>
            </template>
            <p v-if="sending" role="status">{{ trialSmsOnly ? 'Sending test SMS…' : 'Sending alert…' }}</p>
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
                <BaseButton :action="hasResults ? 'close' : 'cancel'" :title="hasResults ? 'Close' : 'Cancel'"
                    :disabled="sending" @click="emit('close')" />
                <BaseButton action="send" :title="sendTitle" :disabled="sending || !pendingChannels.length || !filters.lot" @click="sendAlert" />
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
.delivery-channels { margin: 0 0 14px; }
.delivery-channels legend { font-weight: 600; }
.channel-options { display: flex; flex-wrap: wrap; gap: 1.5rem; }
.channel-options label { display: inline-flex; align-items: center; gap: .45rem; min-height: 40px; }
.channel-options input { width: 1rem; height: 1rem; accent-color: var(--teal); }
.delivery-results { margin: 0; padding-left: 1.25rem; list-style: disc; }
.delivery-results li { margin: .3rem 0; }
.detail-list { display: grid; gap: 12px; margin: 0; }
.detail-list div { display: grid; grid-template-columns: minmax(88px, 35%) 1fr; gap: 10px; align-items: baseline; }
dd { margin: 0; font-weight: 550; }
h3 { margin: 20px 0 8px; font-size: 1rem; font-weight: 650; }
.medications { list-style: none; padding: 0; margin: 0; }
.medications li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 12px; padding: 8px 0; border-top: 1px solid var(--border); }
.dialog-error { color: #9c2828; margin: 14px 0 0; }
</style>
