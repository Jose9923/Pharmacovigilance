<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watchEffect } from 'vue';
import { logout, session } from './api.js';
import AppLayout from './layouts/AppLayout.vue';
import LoginForm from './components/LoginForm.vue';
import OrderManagement from './components/OrderManagement.vue';
import OrderWorkspace from './components/OrderWorkspace.vue';
import RecordManager from './components/RecordManager.vue';

const base = '/pharmacovigilance/';
const sections = [
    { id: 'orders', label: 'Lot search', icon: 'search', permissions: ['operations.read'] },
    { id: 'customers', label: 'Customers', icon: 'customers', permissions: ['operations.read', 'operations.write'] },
    { id: 'medications', label: 'Medications', icon: 'medications', permissions: ['operations.read', 'operations.write'] },
    { id: 'manage-orders', label: 'Orders', icon: 'orders', permissions: ['operations.read'] },
    { id: 'users', label: 'Users', icon: 'users', permissions: ['users.manage'] },
];

function currentPath() {
    return window.location.pathname.startsWith(base) ? window.location.pathname.slice(base.length) : '';
}

const page = ref(currentPath());
const allowed = computed(() => sections
    .filter(section => section.permissions.some(permission => session.value?.permissions.includes(permission)))
    .map(section => ({ ...section, href: base + section.id })));
const active = computed(() => allowed.value.find(section => section.id === page.value));
let afterLogin = '';

function navigate(id, replace = false) {
    const path = base + id;
    if (window.location.pathname !== path) {
        if (replace) window.history.replaceState(null, '', path);
        else window.history.pushState(null, '', path);
    }
    page.value = id;
}

function signOut() {
    afterLogin = '';
    navigate('login', true);
    logout();
}

function handleBack() {
    page.value = currentPath();
}

onMounted(() => window.addEventListener('popstate', handleBack));
onBeforeUnmount(() => window.removeEventListener('popstate', handleBack));

watchEffect(() => {
    if (!session.value) {
        if (sections.some(section => section.id === page.value)) afterLogin = page.value;
        navigate('login', true);
    } else if (!page.value || page.value === 'login') {
        navigate(afterLogin || allowed.value[0]?.id || 'orders', true);
        afterLogin = '';
    }
    const title = session.value ? (active.value?.label || 'Access denied') : 'Sign in';
    document.title = title + ' · Pharmacovigilance';
});
</script>

<template>
    <LoginForm v-if="!session" />
    <AppLayout v-else :username="session.user.username" :sections="allowed" :active-id="page"
        @navigate="navigate" @sign-out="signOut">
        <p v-if="!active" role="alert" class="notice notice--error">You don’t have permission to access this section.</p>
        <OrderWorkspace v-else-if="page === 'orders'" :session="session" :icon="active.icon" />
        <OrderManagement v-else-if="page === 'manage-orders'" :session="session" :icon="active.icon" />
        <RecordManager v-else :key="page" :resource="page" :icon="active.icon" :session="session" @session-changed="signOut" />
    </AppLayout>
</template>
