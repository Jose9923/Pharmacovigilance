<script setup>
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { api } from '../api.js';
import BaseButton from './BaseButton.vue';
import BaseDialog from './BaseDialog.vue';

const props = defineProps({
    orders: { type: Array, required: true },
    filters: { type: Object, required: true },
    smsTrialMode: Boolean,
});
const emit = defineEmits(['close', 'sent']);
const channels = [{ id: 'email', label: 'Email' }, { id: 'sms', label: 'SMS' }];
const dateFormat = new Intl.DateTimeFormat('en-US', { dateStyle: 'long', timeZone: 'UTC' });
const byCustomer = new Map();
for (const order of props.orders) {
    const customer = order.customer;
    if (!byCustomer.has(customer.id)) byCustomer.set(customer.id, { customer, orderIds: new Set(), results: {} });
    byCustomer.get(customer.id).orderIds.add(order.id);
}
const recipients = reactive([...byCustomer.values()]);
const withPhone = recipients.filter(recipient => recipient.customer.phone?.trim()).length;
const selectedChannels = ref(withPhone ? ['email', 'sms'] : ['email']);
const sending = ref(false);
let open = true;
onBeforeUnmount(() => { open = false; });

function eligible(recipient, channel) {
    return channel === 'email' || Boolean(recipient.customer.phone?.trim());
}

function confirmed(recipient, channel) {
    return ['sent', 'already_sent'].includes(recipient.results[channel]?.status);
}

const groups = computed(() => {
    const grouped = new Map();
    for (const recipient of recipients) {
        const pending = selectedChannels.value.filter(channel => eligible(recipient, channel) && !confirmed(recipient, channel));
        if (!pending.length) continue;
        const key = pending.join(',');
        if (!grouped.has(key)) grouped.set(key, { channels: pending, recipients: [] });
        grouped.get(key).recipients.push(recipient);
    }
    return [...grouped.values()];
});

const recipientsWithResults = computed(() => recipients.filter(recipient => Object.keys(recipient.results).length));
const hasResults = computed(() => recipientsWithResults.value.length > 0);
const trialSmsOnly = computed(() => props.smsTrialMode && selectedChannels.value.length === 1 && selectedChannels.value[0] === 'sms');
const title = computed(() => trialSmsOnly.value ? 'Send a test SMS' : (recipients.length > 1 ? 'Send alerts to customers' : 'Send alert to customer'));
const sendTitle = computed(() => {
    const pending = channels.filter(channel => groups.value.some(group => group.channels.includes(channel.id)));
    if (!pending.length) return 'Send alert';
    const names = pending.map(channel => channel.id === 'email' ? 'email' : (props.smsTrialMode ? 'test SMS' : 'SMS'));
    const retry = groups.value.some(group => group.recipients.some(recipient => group.channels.some(channel => recipient.results[channel])));
    return (retry ? 'Retry ' : 'Send ') + names.join(' and ');
});

function channelDisabled(channel) {
    return recipients.every(recipient => !eligible(recipient, channel) || confirmed(recipient, channel));
}

function deliveryMessage(recipient, channel) {
    const result = recipient.results[channel];
    const label = channel === 'email' ? 'Email' : 'SMS';
    if (result.message) return `${label} could not be confirmed. ${result.message}`;
    const trialSms = channel === 'sms' && props.smsTrialMode;
    const name = recipient.customer.name;
    const scope = recipient.orderIds.size === 1 ? 'this order' : 'these orders';
    switch (result.status) {
        case 'sent': return `${trialSms ? 'Test SMS' : label} accepted for delivery to ${name}.`;
        case 'already_sent':
            if (trialSms) return `An SMS was already recorded for ${scope}. The test SMS to ${name} was skipped.`;
            return `${label} was already sent to ${name} for ${scope}.`;
        case 'invalid_phone': return 'SMS requires a valid phone number with an international calling code.';
        case 'not_configured': return 'The SMS provider has not been configured.';
        default: return trialSms ? 'Could not confirm that Twilio accepted the test SMS.' : `Could not confirm that the ${label} provider accepted the alert.`;
    }
}

function successMessage() {
    if (recipients.length === 1) return selectedChannels.value.map(channel => deliveryMessage(recipients[0], channel)).join(' ');
    const messages = [];
    for (const channel of channels.filter(channel => selectedChannels.value.includes(channel.id))) {
        const label = channel.id === 'sms' && props.smsTrialMode ? 'Test SMS' : channel.label;
        for (const status of ['sent', 'already_sent']) {
            const count = recipients.filter(recipient => recipient.results[channel.id]?.status === status).length;
            if (!count) continue;
            const customers = count === 1 ? 'customer' : 'customers';
            const outcome = status === 'sent' ? 'accepted for delivery to' : 'already recorded for';
            messages.push(`${status === 'already_sent' ? channel.label : label} ${outcome} ${count} ${customers}.`);
        }
    }
    return messages.join(' ');
}

async function sendGroup(group) {
    const orderIds = group.recipients.flatMap(recipient => [...recipient.orderIds]);
    const body = { ...props.filters, order_ids: orderIds, channels: group.channels };
    let deliveries;
    let problem;
    try {
        const result = await api('/alerts/send', { method: 'POST', body });
        deliveries = result.data?.deliveries;
    } catch (cause) {
        deliveries = cause.details?.deliveries;
        if (!Array.isArray(deliveries)) problem = cause.message || 'Could not send the alert.';
    }
    const results = new Map();
    for (const delivery of Array.isArray(deliveries) ? deliveries : []) {
        results.set(delivery.customer_id + ':' + delivery.channel, delivery.status);
    }
    for (const recipient of group.recipients) {
        for (const channel of group.channels) {
            const status = results.get(recipient.customer.id + ':' + channel) || 'unknown';
            recipient.results[channel] = { status, message: problem };
        }
    }
}

async function sendAlerts() {
    if (sending.value || !groups.value.length || !props.filters.lot) return;
    sending.value = true;
    try {
        const batch = groups.value;
        for (const group of batch) {
            if (!open) return;
            await sendGroup(group);
        }
        if (open && !groups.value.length) emit('sent', successMessage());
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <BaseDialog icon="alert" :title="title" :busy="sending" @close="emit('close')">
        <p v-if="!filters.lot">Select a lot before sending alerts.</p>
        <template v-else>
            <p v-if="orders.length === 1"><strong>{{ orders[0].customer.name }}</strong> purchased lot <strong>{{ filters.lot }}</strong> on {{ dateFormat.format(new Date(orders[0].purchase_date)) }}.</p>
            <p v-else>Selected <strong>{{ orders.length }} orders</strong> for <strong>{{ recipients.length }} {{ recipients.length === 1 ? 'customer' : 'customers' }}</strong> who purchased lot <strong>{{ filters.lot }}</strong>.</p>
            <fieldset class="delivery-channels" :disabled="sending">
                <legend>Send by</legend>
                <div class="channel-options">
                    <label v-for="channel in channels" :key="channel.id">
                        <input v-model="selectedChannels" type="checkbox" :value="channel.id" :disabled="channelDisabled(channel.id)">
                        {{ channel.label }}<span v-if="channel.id === 'sms' && smsTrialMode">(trial)</span>
                    </label>
                </div>
            </fieldset>
            <p v-if="recipients.length === 1 && !withPhone">SMS is unavailable because this customer has no phone number on file.</p>
            <p v-else-if="withPhone < recipients.length">SMS is available for {{ withPhone }} of {{ recipients.length }} customers with a phone number on file.</p>
            <p v-if="!selectedChannels.length">Select at least one delivery channel.</p>
            <ul v-if="selectedChannels.length || orders.length > 1" class="recipients" aria-label="Recipients">
                <li v-for="recipient in recipients" :key="recipient.customer.id" class="recipient">
                    <strong v-if="orders.length > 1">{{ recipient.customer.name }}</strong>
                    <div v-if="selectedChannels.includes('email')"><span>Customer email</span><strong>{{ recipient.customer.email }}</strong></div>
                    <div v-if="selectedChannels.includes('sms')"><span>Customer phone</span><strong>{{ eligible(recipient, 'sms') ? recipient.customer.phone : 'No phone on file' }}</strong></div>
                </li>
            </ul>
            <p v-if="selectedChannels.includes('email')">The email lists the affected medications and asks the customer to contact the pharmacy for guidance.</p>
            <template v-if="selectedChannels.includes('sms')">
                <p v-if="smsTrialMode" class="notice">The test SMS uses Twilio’s preset customer support template (<code>sms_customer_support</code>). It omits the lot number and pharmacy guidance.</p>
                <p v-else>The SMS identifies the lot and asks the customer to contact the pharmacy.</p>
            </template>
            <ul v-if="hasResults" class="delivery-results" aria-label="Delivery results" aria-live="polite">
                <li v-for="recipient in recipientsWithResults" :key="recipient.customer.id">
                    <strong v-if="recipients.length > 1">{{ recipient.customer.name }}</strong>
                    <template v-for="channel in channels" :key="channel.id">
                        <div v-if="recipient.results[channel.id]" :class="{ 'dialog-error': !confirmed(recipient, channel.id) }">
                            {{ deliveryMessage(recipient, channel.id) }}
                        </div>
                    </template>
                </li>
            </ul>
        </template>
        <p v-if="sending" role="status">{{ trialSmsOnly ? 'Sending test SMS…' : 'Sending alert…' }}</p>
        <template #actions>
            <BaseButton :action="hasResults ? 'close' : 'cancel'" :title="hasResults ? 'Close' : 'Cancel'" :disabled="sending" @click="emit('close')" />
            <BaseButton action="send" :title="sendTitle" :disabled="sending || !groups.length || !filters.lot" @click="sendAlerts" />
        </template>
    </BaseDialog>
</template>

<style scoped>
p { margin: 0 0 14px; line-height: 1.55; }
p:last-child { margin-bottom: 0; }
.recipients { display: grid; gap: .45rem; margin: 0 0 14px; list-style: none; padding: 0; }
.recipient { display: grid; gap: .45rem; padding: 12px 14px; background: #f1f7f6; border-radius: 6px; overflow-wrap: anywhere; }
.recipient span { color: var(--muted); font-size: .86rem; }
.recipient span, .recipient strong { display: block; }
.delivery-channels { margin: 0 0 14px; }
.delivery-channels legend { font-weight: 600; }
.channel-options { display: flex; flex-wrap: wrap; gap: 1.5rem; }
.channel-options label { display: inline-flex; align-items: center; gap: .45rem; min-height: 44px; }
.channel-options input { width: 1rem; height: 1rem; accent-color: var(--teal); }
.delivery-results { margin: 0; padding-left: 1.25rem; list-style: disc; }
.delivery-results li { margin: .45rem 0; }
.dialog-error { color: #9c2828; }
</style>
