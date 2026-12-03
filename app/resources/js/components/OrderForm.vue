<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { api } from '../api.js';
import BaseDialog from './BaseDialog.vue';
import BaseButton from './BaseButton.vue';

const props = defineProps({ orderId: { type: Number, default: null } });
const emit = defineEmits(['close', 'saved']);
const customers = ref([]);
const original = ref(null);
const customerId = ref('');
const purchaseDate = ref('');
const loading = ref(true);
const saving = ref(false);
const loadError = ref('');
const saveError = ref('');
const controller = new AbortController();
const title = computed(() => props.orderId ? `Edit order #${props.orderId}` : 'Create order');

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
        const date = original.value ? new Date(original.value.purchase_date) : new Date();
        purchaseDate.value = date.toISOString().slice(0, 19);
    } catch (cause) {
        if (!controller.signal.aborted) loadError.value = cause.message;
    } finally {
        loading.value = false;
    }
}

async function save() {
    if (saving.value || loading.value || loadError.value || !customerId.value || !purchaseDate.value) return;
    saving.value = true;
    saveError.value = '';
    try {
        const body = {};
        const isoDate = new Date(purchaseDate.value + 'Z').toISOString();
        if (customerId.value !== original.value?.customer_id) body.customer_id = customerId.value;
        if (!original.value || isoDate !== new Date(original.value.purchase_date).toISOString()) {
            body.purchase_date = isoDate;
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

onMounted(load);
onBeforeUnmount(() => controller.abort());
</script>

<template>
    <BaseDialog icon="orders" :title="title" :busy="saving" @close="emit('close')">
        <p v-if="loading" role="status">Loading order details…</p>
        <p v-else-if="loadError" class="notice notice--error" role="alert">{{ loadError }}</p>
        <p v-else-if="!customers.length" role="status">Create a customer before saving the order.</p>
        <form v-else id="order-header-form" class="record-form" @submit.prevent="save">
            <label class="field">Customer
                <select v-model="customerId" required :disabled="saving">
                    <option disabled value="">Select a customer</option>
                    <option v-for="customer in customers" :key="customer.id" :value="customer.id">{{ customer.name }} · {{ customer.email }}</option>
                </select>
            </label>
            <label class="field">Purchase date (UTC)
                <input v-model="purchaseDate" type="datetime-local" step="1" required :disabled="saving">
            </label>
            <p v-if="!orderId">After you save the order, you can add medications.</p>
            <p v-if="saveError" class="notice notice--error" role="alert">{{ saveError }}</p>
        </form>
        <template #actions>
            <BaseButton action="cancel" title="Cancel" :disabled="saving" @click="emit('close')" />
            <BaseButton v-if="loadError" action="retry" title="Retry loading order details" @click="load" />
            <BaseButton v-else action="save" type="submit" form="order-header-form" title="Save order"
                :disabled="saving || loading || !customerId || !purchaseDate" />
        </template>
    </BaseDialog>
</template>
