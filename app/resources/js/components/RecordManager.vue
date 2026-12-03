<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { api } from '../api.js';
import BaseDialog from './BaseDialog.vue';
import BaseButton from './BaseButton.vue';
import RecordForm from './RecordForm.vue';
import TablePagination from './TablePagination.vue';
import ViewHeading from './ViewHeading.vue';

const props = defineProps({
    resource: { type: String, required: true },
    icon: { type: String, required: true },
    session: { type: Object, required: true },
});
const emit = defineEmits(['session-changed']);
const resources = {
    customers: { title: 'Customers', label: 'customer', columns: { name: 'Name', email: 'Email', phone: 'Phone' } },
    medications: { title: 'Medications', label: 'medication', columns: { name: 'Name', lot_number: 'Lot number' } },
    users: { title: 'Users', label: 'user', columns: { username: 'Username', role: 'Role' } },
};
const roleLabels = new Map([
    ['administrador', 'Administrator'],
    ['operador', 'Operator'],
    ['cliente', 'Customer'],
]);
const definition = computed(() => resources[props.resource]);
const rows = ref([]);
const pagination = ref(null);
const loading = ref(false);
const error = ref('');
const notice = ref('');
const dialog = ref(null);
let listRequest;
let detailRequest;
let requestedPage = 1;

function permitted(operation) {
    const permission = props.resource === 'users' ? 'users.manage' : 'operations.' + operation;
    return props.session.permissions.includes(permission);
}
const canRead = computed(() => permitted('read'));
const canWrite = computed(() => permitted('write'));
const canDelete = computed(() => permitted('delete'));

function protectedUser(row) {
    return props.resource === 'users' && row.role === 'administrador' && props.session.user.role !== 'administrador';
}

function displayField(key, value) {
    if (key === 'role' && roleLabels.has(value)) return roleLabels.get(value);
    return value ?? '—';
}

function ownAccount(row) {
    return props.resource === 'users' && row.id === props.session.user.id;
}

function closeDialog() {
    detailRequest?.abort();
    dialog.value = null;
}

async function loadList(page = 1) {
    listRequest?.abort();
    requestedPage = page;
    rows.value = [];
    pagination.value = null;
    error.value = '';
    loading.value = canRead.value;
    if (!canRead.value) return;
    const request = new AbortController();
    listRequest = request;
    try {
        const result = await api('/' + props.resource + '?page=' + page, { signal: request.signal });
        if (request.signal.aborted) return;
        if (page > result.pagination.last_page) return loadList(result.pagination.last_page);
        rows.value = result.data;
        pagination.value = result.pagination;
    } catch (cause) {
        if (!request.signal.aborted) error.value = cause.message || 'Could not load the list.';
    } finally {
        if (listRequest === request) loading.value = false;
    }
}

function openDialog(mode, row = null) {
    closeDialog();
    notice.value = '';
    dialog.value = { mode, row, detail: null, busy: false, error: '' };
    if (mode === 'view') loadDetail();
}

async function loadDetail() {
    detailRequest?.abort();
    const request = new AbortController();
    detailRequest = request;
    const current = dialog.value;
    current.busy = true;
    current.error = '';
    try {
        const result = await api('/' + props.resource + '/' + current.row.id, { signal: request.signal });
        if (!request.signal.aborted) current.detail = result.data;
    } catch (cause) {
        if (!request.signal.aborted) current.error = cause.message || 'Could not load the details.';
    } finally {
        if (!request.signal.aborted) current.busy = false;
    }
}

function saved(row) {
    const editedSelf = dialog.value?.mode === 'edit' && ownAccount(row);
    closeDialog();
    if (editedSelf) {
        emit('session-changed');
        return;
    }
    notice.value = 'Saved ' + definition.value.label + ' #' + row.id + '.';
    loadList(requestedPage);
}

async function removeRecord() {
    const current = dialog.value;
    if (!current || current.mode !== 'delete' || current.busy || !canDelete.value || protectedUser(current.row)) return;
    current.busy = true;
    current.error = '';
    try {
        await api('/' + props.resource + '/' + current.row.id, { method: 'DELETE' });
        if (dialog.value !== current) return;
        closeDialog();
        if (ownAccount(current.row)) {
            emit('session-changed');
            return;
        }
        notice.value = 'Deleted ' + definition.value.label + ' #' + current.row.id + '.';
        loadList(requestedPage);
    } catch (cause) {
        current.error = cause.message || 'Could not delete the record.';
    } finally {
        current.busy = false;
    }
}

watch([() => props.resource, canRead], () => {
    closeDialog();
    notice.value = '';
    loadList();
}, { immediate: true });

onBeforeUnmount(() => {
    listRequest?.abort();
    closeDialog();
});
</script>

<template>
    <section class="management-panel" aria-labelledby="record-heading">
        <header class="management-heading">
            <ViewHeading id="record-heading" :icon="icon">{{ definition.title }}</ViewHeading>
            <BaseButton v-if="canWrite" action="add" :title="'Create ' + definition.label" @click="openDialog('create')" />
        </header>
        <p v-if="notice" class="notice" role="status">{{ notice }}</p>
        <p v-if="!canRead" class="record-status">You do not have permission to view this list.</p>
        <p v-else-if="loading" class="record-status" role="status">Loading {{ definition.title.toLowerCase() }}…</p>
        <div v-else-if="error" class="record-status">
            <p class="notice notice--error" role="alert">{{ error }}</p>
            <BaseButton action="retry" :title="'Retry loading ' + definition.title.toLowerCase()" @click="loadList(requestedPage)" />
        </div>
        <p v-else-if="!rows.length" class="record-status" role="status">No {{ definition.title.toLowerCase() }} found.</p>
        <div v-else class="management-scroll">
            <table class="management-table" :aria-label="definition.title">
                <thead>
                    <tr>
                        <th v-for="(label, key) in definition.columns" :key="key" scope="col" :class="'column-' + key">{{ label }}</th>
                        <th scope="col" class="column-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.id">
                        <td v-for="(label, key) in definition.columns" :key="key" :data-label="label">{{ displayField(key, row[key]) }}</td>
                        <td data-label="Actions" class="column-actions">
                            <div class="action-group">
                                <BaseButton action="view" :title="'View ' + definition.label + ' #' + row.id" @click="openDialog('view', row)" />
                                <BaseButton v-if="canWrite && !protectedUser(row)" action="edit" :title="'Edit ' + definition.label + ' #' + row.id" @click="openDialog('edit', row)" />
                                <BaseButton v-if="canDelete && !protectedUser(row)" action="delete" :title="'Delete ' + definition.label + ' #' + row.id" @click="openDialog('delete', row)" />
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <TablePagination v-if="pagination" :pagination="pagination" :singular="definition.label"
            :plural="definition.title.toLowerCase()" :aria-label="definition.title + ' pages'" @page="loadList" />

        <RecordForm v-if="dialog?.mode === 'create' || dialog?.mode === 'edit'" :resource="resource" :label="definition.label"
            :record="dialog.row" :session="session" @close="closeDialog" @saved="saved" />

        <BaseDialog v-if="dialog?.mode === 'view'" :icon="icon" :title="'Details for ' + definition.label + ' #' + dialog.row.id" @close="closeDialog">
            <p v-if="dialog.busy" role="status">Loading details…</p>
            <p v-else-if="dialog.error" class="notice notice--error" role="alert">{{ dialog.error }}</p>
            <dl v-else-if="dialog.detail" class="detail-list-grid">
                <div><dt>ID</dt><dd>{{ dialog.detail.id }}</dd></div>
                <div v-for="(label, key) in definition.columns" :key="key">
                    <dt>{{ label }}</dt><dd>{{ displayField(key, dialog.detail[key]) }}</dd>
                </div>
                <div v-if="resource === 'users' && dialog.detail.role === 'cliente'">
                    <dt>Linked customer</dt><dd>{{ dialog.detail.customer_id ? '#' + dialog.detail.customer_id : 'Not linked' }}</dd>
                </div>
            </dl>
            <template #actions>
                <BaseButton v-if="dialog.error" action="retry" title="Retry loading details" @click="loadDetail" />
                <BaseButton action="close" title="Close details" @click="closeDialog" />
            </template>
        </BaseDialog>

        <BaseDialog v-if="dialog?.mode === 'delete'" :icon="icon" :title="'Delete ' + definition.label" :busy="dialog.busy" @close="closeDialog">
            <p>Delete {{ definition.label }} <strong>{{ dialog.row.username ?? dialog.row.name }}</strong> (#{{ dialog.row.id }})?</p>
            <p v-if="dialog.error" class="notice notice--error" role="alert">{{ dialog.error }}</p>
            <template #actions>
                <BaseButton action="cancel" title="Cancel deletion" :disabled="dialog.busy" @click="closeDialog" />
                <BaseButton action="delete" :title="'Confirm deletion of ' + definition.label" :disabled="dialog.busy" @click="removeRecord" />
            </template>
        </BaseDialog>
    </section>
</template>

<style scoped>
.record-status { margin: 0; padding: 1rem; color: var(--muted); }
.record-status .notice { margin: 0 0 .7rem; }
</style>
