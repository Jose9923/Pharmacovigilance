<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { api } from '../api.js';
import BaseDialog from './BaseDialog.vue';
import BaseButton from './BaseButton.vue';
import SearchableSelect from './SearchableSelect.vue';

const props = defineProps({
    resource: { type: String, required: true },
    label: { type: String, required: true },
    record: { type: Object, default: null },
    session: { type: Object, required: true },
});
const emit = defineEmits(['close', 'saved']);
const busy = ref(false);
const error = ref('');
const draft = reactive({
    name: props.record?.name ?? '',
    email: props.record?.email ?? '',
    phone: props.record?.phone ?? '',
    lot_number: props.record?.lot_number ?? '',
    username: props.record?.username ?? '',
    role: props.record?.role ?? 'cliente',
    customer_id: props.record?.customer_id ?? '',
    password: '',
});
const title = computed(() => (props.record ? 'Edit ' : 'Create ') + props.label);
const needsCustomer = computed(() => props.resource === 'users' && draft.role === 'cliente');
const roleOptions = computed(() => {
    const roles = [
        { value: 'cliente', label: 'Customer' },
        { value: 'operador', label: 'Operator' },
    ];
    if (props.session.user.role === 'administrador') {
        roles.push({ value: 'administrador', label: 'Administrator' });
    }
    const currentRole = props.record?.role;
    if (currentRole && !['cliente', 'operador', 'administrador'].includes(currentRole)) {
        roles.push({ value: currentRole, label: currentRole });
    }
    return roles;
});
const customers = ref(null);
const loadingCustomers = ref(false);
const customerError = ref('');
const customerOptions = computed(() => (customers.value ?? []).map(customer => ({
    value: customer.id,
    label: customer.email ? customer.name + ' · ' + customer.email : customer.name,
})));
const hasCustomer = computed(() => customers.value?.some(customer => String(customer.id) === String(draft.customer_id)));
const canSave = computed(() => {
    if (busy.value) return false;
    if (props.resource !== 'users') return true;
    const hasRole = roleOptions.value.some(role => role.value === draft.role);
    return hasRole && (!needsCustomer.value || hasCustomer.value);
});
const controller = new AbortController();

async function loadCustomers() {
    if (loadingCustomers.value) return;
    loadingCustomers.value = true;
    customerError.value = '';
    try {
        const path = props.session.permissions.includes('operations.read') ? '/customers' : '/users/customer-options';
        const result = await api(path, { signal: controller.signal });
        if (!controller.signal.aborted) customers.value = result.data;
    } catch (cause) {
        if (!controller.signal.aborted) customerError.value = cause.message || 'Could not load customers.';
    } finally {
        loadingCustomers.value = false;
    }
}

watch(needsCustomer, (required) => {
    if (required && !customers.value) loadCustomers();
}, { immediate: true });
onBeforeUnmount(() => controller.abort());

function formData() {
    if (props.resource === 'customers') {
        return { name: draft.name.trim(), email: draft.email.trim(), phone: draft.phone.trim() || null };
    }
    if (props.resource === 'medications') {
        return { name: draft.name.trim(), lot_number: draft.lot_number.trim() };
    }
    const fields = { username: draft.username.trim(), role: draft.role };
    if (needsCustomer.value) fields.customer_id = draft.customer_id;
    if (draft.password || !props.record) fields.password = draft.password;
    return fields;
}

async function save() {
    if (!canSave.value) return;
    const fields = formData();
    if (props.record) {
        for (const key of Object.keys(fields)) {
            if (key !== 'password' && fields[key] === props.record[key]) delete fields[key];
        }
        if (Object.keys(fields).length === 0) {
            emit('close');
            return;
        }
    }
    busy.value = true;
    error.value = '';
    try {
        const path = '/' + props.resource + (props.record ? '/' + props.record.id : '');
        const result = await api(path, { method: props.record ? 'PATCH' : 'POST', body: fields });
        draft.password = '';
        emit('saved', result.data);
    } catch (cause) {
        error.value = cause.message || 'Could not save the record.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <BaseDialog :icon="resource" :title="title" :busy="busy" @close="emit('close')">
        <form id="record-editor" class="record-form" :aria-busy="busy" @submit.prevent="save">
            <fieldset :disabled="busy">
                <label v-if="resource !== 'users'" class="field">
                    Name
                    <input v-model="draft.name" type="text" name="name" maxlength="255" required>
                </label>
                <template v-if="resource === 'customers'">
                    <label class="field">
                        Email
                        <input v-model="draft.email" type="email" name="email" maxlength="255" required>
                    </label>
                    <label class="field">
                        Phone (optional)
                        <input v-model="draft.phone" type="tel" name="phone" maxlength="30">
                    </label>
                </template>
                <label v-if="resource === 'medications'" class="field">
                    Lot number
                    <input v-model="draft.lot_number" type="text" name="lot_number" maxlength="255" required>
                </label>
                <template v-if="resource === 'users'">
                    <label class="field">
                        Username
                        <input v-model="draft.username" type="text" name="username" autocomplete="off" maxlength="255" required>
                    </label>
                    <SearchableSelect id="record-role" v-model="draft.role" :options="roleOptions" label="Role"
                        placeholder="Select a role" search-label="Search roles" :disabled="busy" />
                    <template v-if="needsCustomer">
                        <SearchableSelect id="record-customer" v-model="draft.customer_id" :options="customerOptions" label="Linked customer"
                            placeholder="Select a customer" search-label="Search customers" :disabled="busy || !customerOptions.length" />
                        <p v-if="loadingCustomers" role="status">Loading customers…</p>
                        <div v-else-if="customerError" class="notice notice--error" role="alert">
                            {{ customerError }}
                            <BaseButton action="retry" title="Reload customers" @click="loadCustomers" />
                        </div>
                        <p v-else-if="!customers?.length" role="status">No customers are available to link.</p>
                    </template>
                    <label class="field">
                        {{ record ? 'New password (optional)' : 'Password' }}
                        <input v-model="draft.password" type="password" name="password" autocomplete="new-password" minlength="8" :required="!record">
                    </label>
                </template>
            </fieldset>
            <p v-if="error" class="notice notice--error" role="alert">{{ error }}</p>
        </form>
        <template #actions>
            <BaseButton action="cancel" :title="(record ? 'Cancel editing ' : 'Cancel creating ') + label" :disabled="busy" @click="emit('close')" />
            <BaseButton form="record-editor" type="submit" action="save" :title="'Save ' + label"
                :disabled="!canSave" />
        </template>
    </BaseDialog>
</template>

<style scoped>
fieldset { display: grid; gap: 14px; min-width: 0; padding: 0; margin: 0; border: 0; }
</style>
