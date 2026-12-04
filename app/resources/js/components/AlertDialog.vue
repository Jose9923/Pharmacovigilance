<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { api } from '../api.js';
import BaseButton from './BaseButton.vue';
import BaseDialog from './BaseDialog.vue';
import SearchableSelect from './SearchableSelect.vue';
import TablePagination from './TablePagination.vue';

const props = defineProps({
    orders: { type: Array, required: true },
    filters: { type: Object, default: null },
    smsTrialMode: Boolean,
});
const emit = defineEmits(['close', 'submitted', 'processed']);
const channels = [{ id: 'email', label: 'Email' }, { id: 'sms', label: 'SMS' }];
const dateFormat = new Intl.DateTimeFormat('en-US', { dateStyle: 'long', timeZone: 'UTC' });
const lots = new Map();
const orderIds = [...new Set(props.orders.map(order => order.id))];
for (const order of props.orders) {
    for (const medication of order.medications ?? []) {
        const lot = medication.lot_number;
        if (!lot) continue;
        if (!lots.has(lot)) lots.set(lot, { names: new Set(), orders: new Map() });
        lots.get(lot).names.add(medication.name);
        lots.get(lot).orders.set(order.id, order);
    }
}
const preferredLots = new Set(props.filters?.lots ?? []);
const lotOptions = [...lots].map(([value, details]) => ({ value, label: value + ' · ' + [...details.names].join(', ') }));
const initialLots = lotOptions.length === 1 ? [lotOptions[0].value] : lotOptions.map(option => option.value).filter(lot => preferredLots.has(lot));
const started = ref(false);
const chosenLots = ref(initialLots);
const selectedLots = computed({
    get: () => chosenLots.value,
    set: values => { if (!started.value) chosenLots.value = [...new Set(values.filter(lot => lots.has(lot)))]; },
});

function purchaseRange(lot, orders) {
    const dates = orders.map(order => new Date(order.purchase_date).toISOString().slice(0, 10)).sort();
    const start = dates[0];
    const end = dates.at(-1);
    const applied = props.filters;
    if (preferredLots.has(lot) && applied.start_date && applied.end_date && applied.start_date <= start && applied.end_date >= end) {
        return { lot, start_date: applied.start_date, end_date: applied.end_date };
    }
    return { lot, start_date: start, end_date: end };
}

const plans = [...lots].map(([lot, details]) => {
    const orders = [...details.orders.values()];
    const byCustomer = new Map();
    for (const order of orders) {
        const customer = order.customer;
        if (!byCustomer.has(customer.id)) byCustomer.set(customer.id, { customer, orderIds: [], results: reactive({}) });
        byCustomer.get(customer.id).orderIds.push(order.id);
    }
    return { lot, filters: purchaseRange(lot, orders), recipients: [...byCustomer.values()] };
});
const selectedPlans = computed(() => plans.filter(plan => selectedLots.value.includes(plan.lot)));
const recipients = computed(() => selectedPlans.value.flatMap(plan => plan.recipients));
const matchedOrderIds = computed(() => new Set(recipients.value.flatMap(recipient => recipient.orderIds)));
const excludedCount = computed(() => orderIds.length - matchedOrderIds.value.size);
const customers = computed(() => new Map(recipients.value.map(({ customer }) => [customer.id, customer])));
const withPhone = computed(() => [...customers.value.values()].filter(customer => customer.phone?.trim()).length);
const preferredChannels = ref(['email', 'sms']);
const selectedChannels = computed({
    get: () => preferredChannels.value.filter(channel => channel !== 'sms' || withPhone.value > 0),
    set: channels => { preferredChannels.value = channels; },
});
const deliveryPlans = computed(() => selectedPlans.value.map(plan => ({
    ...plan,
    targets: plan.recipients.filter(recipient => selectedChannels.value.some(channel => eligible(recipient, channel))),
})));
const reviewRows = computed(() => {
    const rows = [];
    for (const plan of deliveryPlans.value) {
        for (const recipient of plan.recipients) {
            if (selectedChannels.value.some(channel => eligible(recipient, channel)) || Object.keys(recipient.results).length) {
                rows.push({ lot: plan.lot, recipient });
            }
        }
    }
    return rows;
});
const failedRows = computed(() => reviewRows.value.filter(({ recipient }) =>
    Object.keys(recipient.results).some(channel => !requestAccepted(recipient, channel))
));
const detailRows = computed(() => failedRows.value.length ? failedRows.value : reviewRows.value);
const detailsOpen = ref(false);
const page = ref(1);
const pageSize = 10;
const detailPages = computed(() => ({
    current_page: page.value,
    per_page: pageSize,
    total: detailRows.value.length,
    last_page: Math.max(1, Math.ceil(detailRows.value.length / pageSize)),
}));
const visibleRows = computed(() => detailRows.value.slice((page.value - 1) * pageSize, page.value * pageSize));
watch([selectedLots, selectedChannels, () => failedRows.value.length], () => { page.value = 1; });
const targetOrderIds = computed(() => {
    const covered = new Set();
    for (const plan of deliveryPlans.value) {
        for (const recipient of plan.targets) {
            for (const id of recipient.orderIds) covered.add(id);
        }
    }
    return orderIds.filter(id => covered.has(id));
});
const sending = ref(false);
const emailMessage = ref('');
const submittedEmailMessage = ref('');
let open = true;
onBeforeUnmount(() => { open = false; });

function eligible(recipient, channel) {
    return channel === 'email' || Boolean(recipient.customer.phone?.trim());
}

function requestAccepted(recipient, channel) {
    return ['queued', 'sent', 'already_sent'].includes(recipient.results[channel]?.status);
}

const groups = computed(() => {
    const requests = [];
    for (const plan of deliveryPlans.value) {
        const grouped = new Map();
        for (const recipient of plan.targets) {
            const pending = selectedChannels.value.filter(channel => eligible(recipient, channel) && !requestAccepted(recipient, channel));
            if (!pending.length) continue;
            const key = pending.join(',');
            if (!grouped.has(key)) grouped.set(key, { filters: plan.filters, channels: pending, recipients: [] });
            grouped.get(key).recipients.push(recipient);
        }
        requests.push(...grouped.values());
    }
    return requests;
});

const emailPending = computed(() => groups.value.some(group => group.channels.includes('email')));
const canSend = computed(() => !sending.value && groups.value.length > 0
    && (!emailPending.value || emailMessage.value.trim().length > 0));

const deliveryCounts = computed(() => {
    const counts = {};
    for (const { id } of channels) {
        const count = { eligible: 0, queued: 0, queue_failed: 0, sent: 0, already_sent: 0, failed: 0 };
        for (const recipient of recipients.value) {
            if (eligible(recipient, id)) count.eligible++;
            const result = recipient.results[id];
            if (result) {
                if (requestAccepted(recipient, id)) count[result.status]++;
                else if (result.status === 'queue_failed') count.queue_failed++;
                else count.failed++;
            }
        }
        counts[id] = count;
    }
    return counts;
});
const resultSummary = computed(() => {
    const messages = [];
    for (const channel of channels) {
        const count = deliveryCounts.value[channel.id];
        const outcomes = [];
        if (count.queued) outcomes.push(count.queued + ' queued');
        if (count.queue_failed) outcomes.push(count.queue_failed + ' could not be queued');
        if (count.sent) outcomes.push(count.sent + ' accepted for delivery');
        if (count.already_sent) outcomes.push(count.already_sent + ' previously sent');
        if (count.failed) outcomes.push(count.failed + ' unconfirmed');
        if (outcomes.length) messages.push(channel.label + ': ' + outcomes.join(', ') + '.');
    }
    if (deliveryCounts.value.email.queued) messages.push('Search Orders by lot or alert status to check delivery.');
    return messages.join(' ');
});
const trialSmsOnly = computed(() => props.smsTrialMode && selectedChannels.value.length === 1 && selectedChannels.value[0] === 'sms');
const title = computed(() => trialSmsOnly.value ? 'Send a test SMS' : (props.orders.length > 1 ? 'Send alerts to customers' : 'Send alert to customer'));
const sendTitle = computed(() => {
    const pending = channels.filter(channel => groups.value.some(group => group.channels.includes(channel.id)));
    if (!pending.length) return 'Send alert';
    const names = pending.map(channel => channel.id === 'email' ? 'email' : (props.smsTrialMode ? 'test SMS' : 'SMS'));
    const retry = groups.value.some(group => group.recipients.some(recipient => group.channels.some(channel => recipient.results[channel])));
    return (retry ? 'Retry ' : 'Send ') + names.join(' and ');
});

function channelDisabled(channel) {
    return recipients.value.every(recipient => !eligible(recipient, channel) || requestAccepted(recipient, channel));
}

function deliveryMessage(recipient, channel) {
    const result = recipient.results[channel];
    const label = channel === 'email' ? 'Email' : 'SMS';
    if (result.message) return `${label} could not be confirmed. ${result.message}`;
    const trialSms = channel === 'sms' && props.smsTrialMode;
    const name = recipient.customer.name;
    const scope = recipient.orderIds.length === 1 ? 'this order' : 'these orders';
    switch (result.status) {
        case 'queued': return `Email for ${name} is queued.`;
        case 'queue_failed': return `Email for ${name} could not be added to the queue. Please retry.`;
        case 'sent': return `${trialSms ? 'Test SMS' : label} accepted for delivery to ${name}.`;
        case 'already_sent':
            if (trialSms) return `An SMS was already recorded for ${scope}. The test SMS to ${name} was skipped.`;
            return `${label} was already sent to ${name} for ${scope}.`;
        case 'invalid_phone': return 'SMS requires a valid phone number with an international calling code.';
        case 'not_configured': return 'The SMS provider has not been configured.';
        default: return trialSms ? 'Could not confirm that Twilio accepted the test SMS.' : `Could not confirm that the ${label} provider accepted the alert.`;
    }
}

async function sendGroup(group) {
    const orderIds = group.recipients.flatMap(recipient => recipient.orderIds);
    const payload = { ...group.filters, order_ids: orderIds, channels: group.channels };
    if (group.channels.includes('email')) payload.body = submittedEmailMessage.value;
    let deliveries;
    let problem;
    try {
        const result = await api('/alerts/send', { method: 'POST', body: payload });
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
    if (!canSend.value) return;
    if (emailPending.value) submittedEmailMessage.value = emailMessage.value.trim();
    sending.value = true;
    started.value = true;
    try {
        const batch = groups.value;
        for (const group of batch) {
            if (!open) return;
            await sendGroup(group);
        }
        if (open) {
            emit('processed');
            if (!groups.value.length) emit('submitted', resultSummary.value, targetOrderIds.value);
        }
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <BaseDialog icon="alert" :title="title" :busy="sending" @close="emit('close')">
        <p v-if="!lots.size" role="status">The selected orders have no medication lots to alert.</p>
        <SearchableSelect v-else v-model="selectedLots" :options="lotOptions" label="Lot numbers" search-label="Search lots"
            placeholder="Select lots" multiple :disabled="started" class="lot-picker" />
        <p v-if="lots.size && !selectedLots.length">{{ orderIds.length }} {{ orderIds.length === 1 ? 'order' : 'orders' }} selected. Choose the lots to alert.</p>
        <template v-if="selectedLots.length">
            <p v-if="orderIds.length === 1"><strong>{{ orders[0].customer.name }}</strong> placed this order on {{ dateFormat.format(new Date(orders[0].purchase_date)) }}.</p>
            <p v-else><strong>{{ matchedOrderIds.size }} {{ matchedOrderIds.size === 1 ? 'order matches' : 'orders match' }}</strong> for <strong>{{ customers.size }} {{ customers.size === 1 ? 'customer' : 'customers' }}</strong>.</p>
            <p v-if="excludedCount" class="scope-note">{{ excludedCount }} selected {{ excludedCount === 1 ? 'order falls' : 'orders fall' }} outside these lots and will be skipped.</p>
            <fieldset class="delivery-channels" :disabled="sending">
                <legend>Send by</legend>
                <div class="channel-options">
                    <label v-for="channel in channels" :key="channel.id">
                        <input v-model="selectedChannels" type="checkbox" :value="channel.id" :disabled="channelDisabled(channel.id)">
                        {{ channel.label }}<span v-if="channel.id === 'sms' && smsTrialMode">(trial)</span>
                        <span v-if="orderIds.length > 1 || selectedLots.length > 1">({{ deliveryCounts[channel.id].eligible }})</span>
                    </label>
                </div>
            </fieldset>
            <p v-if="orderIds.length > 1 || selectedLots.length > 1" class="scope-note">One message per customer and lot on each selected channel. Previously sent alerts are skipped.</p>
            <p v-if="customers.size === 1 && !withPhone">SMS is unavailable because this customer has no phone number on file.</p>
            <p v-else-if="withPhone < customers.size">
                SMS is available for {{ withPhone }} of {{ customers.size }} customers.
                <template v-if="selectedChannels.length === 1 && selectedChannels.includes('sms')">
                    Orders for customers without a phone number will be skipped.
                </template>
            </p>
            <p v-if="!selectedChannels.length">Select at least one delivery channel.</p>
            <p v-if="resultSummary" role="status">{{ resultSummary }}</p>
            <section v-if="detailRows.length" class="review">
                <button v-if="orderIds.length > 1 || detailRows.length > 1" type="button" class="review-toggle"
                    :aria-expanded="detailsOpen" :aria-controls="detailsOpen ? 'alert-recipients' : undefined" @click="detailsOpen = !detailsOpen">
                    {{ detailsOpen ? 'Hide' : 'Review' }} {{ failedRows.length ? 'unconfirmed deliveries' : 'recipients' }}
                </button>
                <div v-if="detailsOpen || (orderIds.length === 1 && detailRows.length === 1)" id="alert-recipients">
                    <ul class="recipients" aria-label="Recipient details" :tabindex="visibleRows.length > 1 ? 0 : undefined">
                        <li v-for="{ lot, recipient } in visibleRows" :key="lot + ':' + recipient.customer.id" class="recipient">
                            <strong>{{ recipient.customer.name }}</strong>
                            <span v-if="selectedLots.length > 1">Lot {{ lot }}</span>
                            <div v-if="selectedChannels.includes('email')"><span>Customer email</span><strong>{{ recipient.customer.email }}</strong></div>
                            <div v-if="selectedChannels.includes('sms')"><span>Customer phone</span><strong>{{ eligible(recipient, 'sms') ? recipient.customer.phone : 'No phone on file' }}</strong></div>
                            <template v-for="channel in channels" :key="channel.id">
                                <div v-if="recipient.results[channel.id]" :class="{ 'dialog-error': !requestAccepted(recipient, channel.id) }">
                                    {{ deliveryMessage(recipient, channel.id) }}
                                </div>
                            </template>
                        </li>
                    </ul>
                    <TablePagination v-if="detailPages.last_page > 1" :pagination="detailPages" singular="entry" plural="entries" @page="page = $event" />
                </div>
            </section>
            <template v-if="selectedChannels.includes('email')">
                <label class="field email-message">
                    Email message (required)
                    <textarea v-model="emailMessage" rows="3" maxlength="20000" required :readonly="sending || submittedEmailMessage !== ''"></textarea>
                </label>
            </template>
            <p v-if="selectedChannels.includes('sms') && smsTrialMode" class="notice">
                Trial SMS uses Twilio’s preset support message and omits the lot number.
            </p>
        </template>
        <p v-if="sending" role="status">{{ trialSmsOnly ? 'Sending test SMS…' : 'Sending alert…' }}</p>
        <template #actions>
            <BaseButton :action="resultSummary ? 'close' : 'cancel'" :title="resultSummary ? 'Close' : 'Cancel'" :disabled="sending" @click="emit('close')" />
            <BaseButton action="send" :title="sendTitle" :disabled="!canSend" @click="sendAlerts" />
        </template>
    </BaseDialog>
</template>

<style scoped>
p { margin: 0 0 14px; line-height: 1.55; }
p:last-child { margin-bottom: 0; }
.lot-picker, .email-message { margin-bottom: 14px; }
.lot-picker :deep(.selected-tags) { max-height: 6rem; overflow-y: auto; }
.scope-note { color: var(--muted); }
.review { --table-inset: 0px; margin-bottom: 14px; }
.review-toggle { min-height: 36px; color: var(--teal); text-decoration: underline; cursor: pointer; }
.recipients { display: grid; gap: .45rem; margin: 0; list-style: none; padding: 0; }
.recipients[tabindex] { max-height: min(18rem, 40dvh); overflow-y: auto; }
.recipient { display: grid; gap: .45rem; padding: 12px 14px; background: #f1f7f6; border-radius: 6px; overflow-wrap: anywhere; }
.recipient span { color: var(--muted); font-size: .86rem; }
.recipient span, .recipient strong { display: block; }
.delivery-channels { margin: 0 0 14px; }
.delivery-channels legend { font-weight: 600; }
.channel-options { display: flex; flex-wrap: wrap; gap: 1.5rem; }
.channel-options label { display: inline-flex; align-items: center; gap: .45rem; min-height: 44px; }
.channel-options input { width: 1rem; height: 1rem; accent-color: var(--teal); }
.dialog-error { color: #9c2828; }
</style>
