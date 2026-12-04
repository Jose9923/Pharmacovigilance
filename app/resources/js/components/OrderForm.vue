<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { api } from '../api.js';
import BaseDialog from './BaseDialog.vue';
import BaseButton from './BaseButton.vue';
import SearchableSelect from './SearchableSelect.vue';

const props = defineProps({
    orderId: { type: Number, default: null },
    canDeleteItems: Boolean,
});
const emit = defineEmits(['close', 'saved']);
const customers = ref([]);
const medications = ref([]);
const medicationLines = ref([]);
const removedItemIds = ref([]);
let nextLineKey = 1;
const original = ref(null);
const customerId = ref('');
const purchaseDate = ref('');
const loading = ref(true);
const saving = ref(false);
const loadError = ref('');
const loadingMedications = ref(false);
const medicationError = ref('');
const saveError = ref('');
const controller = new AbortController();
const title = computed(() => props.orderId ? 'Edit order' : 'Create order');
const customerOptions = computed(() => customers.value.map(customer => ({
    value: customer.id,
    label: `${customer.name} · ${customer.email}`,
})));
const medicationOptions = computed(() => medications.value.map(medication => ({
    value: medication.id,
    label: `${medication.name} · Lot ${medication.lot_number}`,
})));
const needsFirstMedication = computed(() => medicationLines.value.length === 1 && !medicationLines.value[0].medicationId);
const canSave = computed(() => customerId.value && purchaseDate.value && !saving.value
    && !loading.value && !loadError.value && !loadingMedications.value && !medicationError.value
    && medications.value.length && medicationLines.value.length && medicationLines.value.every(line => line.medicationId)
    && (!removedItemIds.value.length || props.canDeleteItems));

function medicationLine(medication) {
    return {
        key: nextLineKey++,
        itemId: medication?.pivot.id,
        originalMedicationId: medication?.id,
        medicationId: medication?.id ?? '',
    };
}

async function load() {
    loading.value = true;
    loadError.value = '';
    try {
        const options = { signal: controller.signal };
        const [list, detail] = await Promise.all([
            api('/customers', options),
            props.orderId ? api(`/orders/${props.orderId}`, options) : null,
        ]);
        customers.value = list.data;
        original.value = detail?.data;
        customerId.value = original.value?.customer_id ?? '';
        medicationLines.value = original.value?.medications.length
            ? original.value.medications.map(medicationLine)
            : [medicationLine()];
        removedItemIds.value = [];
        const date = original.value ? new Date(original.value.purchase_date) : new Date();
        purchaseDate.value = date.toISOString().slice(0, 19);
    } catch (cause) {
        if (!controller.signal.aborted) loadError.value = cause.message;
    } finally {
        loading.value = false;
    }
}

async function loadMedications() {
    loadingMedications.value = true;
    medicationError.value = '';
    try {
        const result = await api('/medications', { signal: controller.signal });
        medications.value = result.data;
    } catch (cause) {
        if (!controller.signal.aborted) medicationError.value = cause.message;
    } finally {
        loadingMedications.value = false;
    }
}

async function addLine() {
    const line = medicationLine();
    medicationLines.value.push(line);
    await nextTick();
    document.getElementById('order-medication-' + line.key)?.focus();
}

async function removeLine(index) {
    const lines = medicationLines.value;
    if (lines.length <= 1) return;
    const itemId = lines[index].itemId;
    if (itemId && !props.canDeleteItems) return;
    if (itemId) removedItemIds.value.push(itemId);
    lines.splice(index, 1);
    const next = lines[index] ?? lines.at(-1);
    await nextTick();
    document.getElementById('order-medication-' + next.key)?.focus();
}

async function save() {
    if (!canSave.value) return;
    saving.value = true;
    saveError.value = '';
    try {
        const body = {};
        const isoDate = new Date(purchaseDate.value + 'Z').toISOString();
        if (customerId.value !== original.value?.customer_id) body.customer_id = customerId.value;
        if (!original.value || isoDate.slice(0, 19) !== new Date(original.value.purchase_date).toISOString().slice(0, 19)) {
            body.purchase_date = isoDate;
        }
        if (props.orderId) {
            const changes = [];
            for (const line of medicationLines.value) {
                if (!line.itemId) changes.push({ medication_id: line.medicationId });
                else if (line.medicationId !== line.originalMedicationId) changes.push({ id: line.itemId, medication_id: line.medicationId });
            }
            if (changes.length) body.items = changes;
            if (removedItemIds.value.length) body.removed_item_ids = removedItemIds.value;
        } else {
            body.medication_ids = medicationLines.value.map(line => line.medicationId);
        }
        if (!Object.keys(body).length) {
            emit('close');
            return;
        }
        const path = props.orderId ? `/orders/${props.orderId}` : '/orders';
        const result = await api(path, { method: props.orderId ? 'PATCH' : 'POST', body });
        emit('saved', result.data, result.message);
    } catch (cause) {
        saveError.value = cause.message;
    } finally {
        saving.value = false;
    }
}

onMounted(() => {
    load();
    loadMedications();
});
onBeforeUnmount(() => controller.abort());
</script>

<template>
    <BaseDialog icon="orders" :title="title" :busy="saving" @close="emit('close')">
        <p v-if="loading" role="status">Loading order details…</p>
        <p v-else-if="loadError" class="notice notice--error" role="alert">{{ loadError }}</p>
        <p v-else-if="!customers.length" role="status">Create a customer before saving the order.</p>
        <form v-else id="order-header-form" class="record-form" @submit.prevent="save">
            <SearchableSelect v-model="customerId" :options="customerOptions" label="Customer"
                placeholder="Select a customer" search-label="Search customers" :disabled="saving" />
            <label class="field">Purchase date (UTC)
                <input v-model="purchaseDate" type="datetime-local" step="1" required :disabled="saving">
            </label>
            <fieldset class="record-form min-w-0" :disabled="saving">
                <legend class="mb-2 font-semibold">Medications</legend>
                <p v-if="loadingMedications" role="status">Loading medications…</p>
                <div v-else-if="medicationError" class="notice notice--error" role="alert">
                    {{ medicationError }}
                    <BaseButton action="retry" title="Retry loading medications" @click="loadMedications" />
                </div>
                <p v-else-if="!medications.length" role="status">Add a medication to the catalog before saving this order.</p>
                <template v-else>
                    <div v-for="(line, index) in medicationLines" :key="line.key" class="flex min-w-0 items-end gap-2">
                        <SearchableSelect :id="'order-medication-' + line.key" v-model="line.medicationId"
                            class="min-w-0 flex-1" :options="medicationOptions" :label="`Line ${index + 1} · Medication and lot number`"
                            placeholder="Select a medication" search-label="Search medications" :disabled="saving"
                            :described-by="needsFirstMedication ? 'order-medication-hint' : undefined" />
                        <BaseButton v-if="!line.itemId || canDeleteItems" action="delete"
                            :disabled="medicationLines.length === 1"
                            :title="medicationLines.length === 1 ? 'At least one medication line is required' : 'Remove medication line ' + (index + 1)"
                            @click="removeLine(index)" />
                    </div>
                    <p v-if="needsFirstMedication" id="order-medication-hint">Select at least one medication to save the order.</p>
                    <div class="action-group">
                        <BaseButton action="add" title="Add medication line" @click="addLine" />
                    </div>
                </template>
            </fieldset>
            <p v-if="saveError" class="notice notice--error" role="alert">{{ saveError }}</p>
        </form>
        <template #actions>
            <BaseButton action="cancel" title="Cancel" :disabled="saving" @click="emit('close')" />
            <BaseButton v-if="loadError" action="retry" title="Retry loading order details" @click="load" />
            <BaseButton v-else action="save" type="submit" form="order-header-form" title="Save order"
                :disabled="!canSave" />
        </template>
    </BaseDialog>
</template>
