<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { api } from '../api.js';
import BaseDialog from './BaseDialog.vue';
import BaseButton from './BaseButton.vue';
import ViewHeading from './ViewHeading.vue';

const props = defineProps({
    orderId: { type: Number, required: true },
    canWrite: { type: Boolean, required: true },
    canDelete: { type: Boolean, required: true },
    initialNotice: { type: String, default: '' },
});
const emit = defineEmits(['close']);
const order = ref(null);
const catalog = ref(null);
const loading = ref(true);
const loadingCatalog = ref(false);
const loadError = ref('');
const catalogError = ref('');
const actionError = ref('');
const notice = ref(props.initialNotice);
const adding = ref(false);
const medicationId = ref('');
const pendingRemoval = ref(null);
const busy = ref(false);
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

function resetAction() {
    adding.value = false;
    pendingRemoval.value = null;
    medicationId.value = '';
    actionError.value = '';
}

async function openAdd() {
    resetAction();
    notice.value = '';
    adding.value = true;
    if (catalog.value || loadingCatalog.value) return;
    loadingCatalog.value = true;
    catalogError.value = '';
    try {
        const result = await api('/medications', { signal: controller.signal });
        catalog.value = result.data;
    } catch (cause) {
        if (!controller.signal.aborted) catalogError.value = cause.message;
    } finally {
        loadingCatalog.value = false;
    }
}

async function addMedication() {
    if (busy.value || !props.canWrite || !adding.value || !medicationId.value) return;
    busy.value = true;
    actionError.value = '';
    try {
        const medication = catalog.value.find(item => item.id === medicationId.value);
        const result = await api('/order-items', {
            method: 'POST', body: { order_id: props.orderId, medication_id: medication.id },
        });
        order.value.medications.push({ ...medication, pivot: { id: result.data.id } });
        resetAction();
        notice.value = `Added ${medication.name} to the order.`;
    } catch (cause) {
        actionError.value = cause.message;
    } finally {
        busy.value = false;
    }
}

function confirmRemoval(medication) {
    resetAction();
    notice.value = '';
    pendingRemoval.value = medication;
}

async function removeMedication() {
    const medication = pendingRemoval.value;
    if (busy.value || !props.canDelete || !medication) return;
    busy.value = true;
    actionError.value = '';
    try {
        const id = medication.pivot.id;
        await api(`/order-items/${id}`, { method: 'DELETE' });
        order.value.medications = order.value.medications.filter(item => item.pivot.id !== id);
        resetAction();
        notice.value = `Removed ${medication.name} (line item #${id}) from the order.`;
    } catch (cause) {
        actionError.value = cause.message;
    } finally {
        busy.value = false;
    }
}

onMounted(loadOrder);
onBeforeUnmount(() => controller.abort());
</script>

<template>
    <BaseDialog icon="orders" :title="`Order #${orderId} details`" :busy="busy" @close="emit('close')">
        <p v-if="notice" class="notice" role="status">{{ notice }}</p>
        <p v-if="loading" role="status">Loading order…</p>
        <p v-else-if="loadError" class="notice notice--error" role="alert">{{ loadError }}</p>
        <template v-else-if="order">
            <dl class="detail-list-grid">
                <div><dt>Customer</dt><dd>{{ order.customer.name }}</dd></div>
                <div><dt>Email</dt><dd>{{ order.customer.email }}</dd></div>
                <div><dt>Purchase date (UTC)</dt><dd><time :datetime="order.purchase_date">{{ dateFormat.format(new Date(order.purchase_date)) }}</time></dd></div>
            </dl>
            <div class="items-heading">
                <ViewHeading as="h3" icon="medications">Medications in this order</ViewHeading>
                <BaseButton v-if="canWrite && !adding && !pendingRemoval" action="add" title="Add a medication to this order" @click="openAdd" />
            </div>
            <ul v-if="order.medications.length" class="order-items">
                <li v-for="medication in order.medications" :key="medication.pivot.id">
                    <div><strong>{{ medication.name }}</strong><small>Lot {{ medication.lot_number }} · Line item #{{ medication.pivot.id }}</small></div>
                    <BaseButton v-if="canDelete && !adding && !pendingRemoval" action="delete"
                        :title="`Remove ${medication.name}, line item #${medication.pivot.id}`" @click="confirmRemoval(medication)" />
                </li>
            </ul>
            <p v-else>This order has no medications yet.</p>

            <form v-if="adding && canWrite" class="record-form item-action" @submit.prevent="addMedication">
                <p v-if="loadingCatalog" role="status">Loading medications…</p>
                <p v-else-if="catalogError" class="notice notice--error" role="alert">{{ catalogError }}</p>
                <label v-else-if="catalog?.length" class="field">Medication and lot number
                    <select v-model="medicationId" required :disabled="busy">
                        <option disabled value="">Select a medication</option>
                        <option v-for="item in catalog" :key="item.id" :value="item.id">{{ item.name }} · {{ item.lot_number }} (#{{ item.id }})</option>
                    </select>
                </label>
                <p v-else>No medications found.</p>
                <div class="action-group">
                    <BaseButton action="cancel" title="Cancel adding medication" :disabled="busy" @click="resetAction" />
                    <BaseButton v-if="catalogError" action="retry" title="Retry loading medications" @click="openAdd" />
                    <BaseButton v-else action="save" title="Add medication to order" type="submit" :disabled="busy || !medicationId" />
                </div>
            </form>
            <div v-if="pendingRemoval && canDelete" class="item-action" role="group" aria-label="Confirm medication removal">
                <p>Remove <strong>{{ pendingRemoval.name }}</strong> (lot {{ pendingRemoval.lot_number }}, line item #{{ pendingRemoval.pivot.id }}) from this order?</p>
                <div class="action-group">
                    <BaseButton action="cancel" title="Cancel removal" :disabled="busy" @click="resetAction" />
                    <BaseButton action="delete" title="Confirm medication removal" :disabled="busy" @click="removeMedication" />
                </div>
            </div>
            <p v-if="actionError" class="notice notice--error" role="alert">{{ actionError }}</p>
        </template>
        <template #actions>
            <BaseButton v-if="loadError" action="retry" title="Reload order" @click="loadOrder" />
            <BaseButton action="close" title="Close" :disabled="busy" @click="emit('close')" />
        </template>
    </BaseDialog>
</template>

<style scoped>
.items-heading, .order-items li { display: flex; justify-content: space-between; align-items: center; gap: .75rem; }
.items-heading { margin: 1.25rem 0 .5rem; }
.items-heading h3 { margin: 0; font-size: 1rem; }
.order-items { list-style: none; margin: 0; padding: 0; }
.order-items li { padding: .6rem 0; border-bottom: 1px solid var(--border); }
.order-items small { display: block; color: var(--muted); margin-top: .25rem; }
.item-action { margin-top: .8rem; padding: .85rem; border: 1px solid var(--border); border-radius: 4px; }
.item-action p { margin: 0 0 .7rem; }
</style>
