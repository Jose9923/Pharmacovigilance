<script setup>
import BaseButton from '../BaseButton.vue';
import AppIcon from '../AppIcon.vue';

defineProps({
    username: { type: String, required: true },
    homeHref: { type: String, default: '' },
    menuOpen: Boolean,
    hasSections: Boolean,
});
const emit = defineEmits(['home', 'toggle-menu', 'sign-out']);
</script>

<template>
    <header class="app-navbar">
        <nav aria-label="Account navigation" class="app-navbar-inner">
            <div class="navbar-leading">
                <BaseButton v-if="hasSections" class="sidebar-toggle" action="menu"
                    :title="menuOpen ? 'Close navigation' : 'Open navigation'"
                    :aria-expanded="menuOpen" aria-controls="app-sidebar" @click="emit('toggle-menu', $event)" />
                <h1>
                    <component :is="homeHref ? 'a' : 'span'" class="navbar-brand" :href="homeHref || undefined"
                        @click="homeHref && emit('home', $event)">
                        <span class="pharmacy-mark" aria-hidden="true"></span>
                        Pharmacovigilance
                    </component>
                </h1>
            </div>
            <div class="navbar-account">
                <span class="navbar-identity">
                    <AppIcon name="buyer" :size="18" />
                    <span class="navbar-username" :title="username">{{ username }}</span>
                </span>
                <BaseButton action="logout" title="Sign out" @click="emit('sign-out')" />
            </div>
        </nav>
    </header>
</template>

<style scoped>
.app-navbar { color: white; background: var(--navy); }
.app-navbar-inner, .navbar-leading, .navbar-account, .navbar-brand { display: flex; align-items: center; }
.app-navbar-inner { min-height: 58px; padding: 8px 22px; justify-content: space-between; gap: 6px 16px; flex-wrap: wrap; }
.navbar-leading, .navbar-account { min-width: 0; gap: 12px; }
.navbar-account { margin-inline-start: auto; }
.navbar-identity { display: inline-flex; align-items: center; min-width: 0; gap: .4rem; }
.navbar-leading h1 { margin: 0; font-size: clamp(1.12rem, 2.4vw, 1.4rem); font-weight: 650; letter-spacing: -.025em; }
.navbar-brand { gap: 9px; min-height: 44px; color: inherit; text-decoration: none; }
a.navbar-brand:hover { text-decoration: underline; text-underline-offset: 4px; }
.navbar-username { max-width: min(42vw, 22rem); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .92rem; }
.app-navbar :focus-visible { outline-color: white; }
@media (max-width: 900px) {
    .app-navbar-inner { padding: 6px 12px; }
    .navbar-leading, .navbar-account { gap: 8px; }
    .app-navbar button { min-width: 44px; min-height: 44px; }
}
</style>
