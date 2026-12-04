<script setup>
import { ref, watch } from 'vue';
import { api } from '../api.js';
import BaseButton from './BaseButton.vue';
import BaseDialog from './BaseDialog.vue';

const props = defineProps({
    customerId: { type: Number, required: true },
});
const emit = defineEmits(['close']);
const customer = ref(null);
const loading = ref(false);
const error = ref('');
const retry = ref(0);

watch([() => props.customerId, retry], async ([id], _, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    customer.value = null;
    error.value = '';
    loading.value = true;
    try {
        const response = await api(`/customers/${id}`, { signal: controller.signal });
        if (!controller.signal.aborted) customer.value = response.data;
    } catch (cause) {
        if (!controller.signal.aborted) error.value = cause.message || 'Could not load the customer.';
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}, { immediate: true });
</script>

<template>
    <BaseDialog icon="customers" title="Customer details" @close="emit('close')">
        <p v-if="loading" role="status">Loading customer details…</p>
        <p v-else-if="error" class="notice notice--error" role="alert">{{ error }}</p>
        <dl v-else-if="customer" class="detail-list">
            <div><dt>Name</dt><dd>{{ customer.name }}</dd></div>
            <div><dt>Email</dt><dd>{{ customer.email }}</dd></div>
            <div><dt>Phone</dt><dd>{{ customer.phone || 'Not provided' }}</dd></div>
        </dl>
        <template #actions>
            <BaseButton v-if="error" action="retry" title="Retry" @click="retry++" />
            <BaseButton action="close" title="Close" @click="emit('close')" />
        </template>
    </BaseDialog>
</template>

<style scoped>
p, .detail-list { margin: 0; }
.detail-list { display: grid; gap: 12px; }
.detail-list div { display: grid; grid-template-columns: minmax(88px, 35%) minmax(0, 1fr); gap: 10px; align-items: baseline; }
dt { color: var(--muted); font-size: .86rem; }
dd { margin: 0; font-weight: 550; overflow-wrap: anywhere; }
</style>
