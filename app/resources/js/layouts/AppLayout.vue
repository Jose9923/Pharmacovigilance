<script setup>
import { nextTick, ref, watch } from 'vue';
import AppNavbar from '../components/layout/AppNavbar.vue';
import AppSidebar from '../components/layout/AppSidebar.vue';
import AppFooter from '../components/layout/AppFooter.vue';

const props = defineProps({
    username: { type: String, required: true },
    sections: { type: Array, required: true },
    activeId: { type: String, required: true },
});
const emit = defineEmits(['navigate', 'sign-out']);
const menuOpen = ref(false);
const main = ref(null);
let menuButton;

function toggleMenu(event) {
    menuButton = event.currentTarget;
    menuOpen.value = !menuOpen.value;
}

function closeWithEscape() {
    if (menuOpen.value) {
        menuOpen.value = false;
        if (menuButton?.getClientRects().length) menuButton.focus();
    }
}

function follow(event, id) {
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    menuOpen.value = false;
    emit('navigate', id);
    nextTick(() => main.value?.focus({ preventScroll: true }));
}

watch(() => props.activeId, () => { menuOpen.value = false; });
</script>

<template>
    <div class="app-layout" @keydown.esc="closeWithEscape">
        <a class="skip-link" href="#app-main">Skip to content</a>
        <AppNavbar :username="username" :home-href="sections[0]?.href" :has-sections="sections.length > 0"
            :menu-open="menuOpen" @toggle-menu="toggleMenu" @home="follow($event, sections[0].id)"
            @sign-out="emit('sign-out')" />
        <div class="app-body">
            <AppSidebar v-if="sections.length" :sections="sections" :active-id="activeId" :open="menuOpen"
                @navigate="follow" />
            <main id="app-main" ref="main" tabindex="-1"><slot /></main>
        </div>
        <AppFooter />
    </div>
</template>

<style scoped>
.app-layout { display: flex; flex-direction: column; min-height: 100vh; min-height: 100dvh; }
.app-body { flex: 1; display: flex; width: 100%; }
.app-sidebar { flex: 0 0 14rem; min-width: 0; }
#app-main { flex: 1; min-width: 0; padding: clamp(20px, 3vw, 42px); }
#app-main:focus-visible { outline-offset: -3px; }
.skip-link { position: fixed; inset: .5rem auto auto .5rem; z-index: 2; transform: translateY(-180%); padding: .6rem 1rem; background: white; color: var(--navy); }
.skip-link:focus { transform: none; }
@media (min-width: 901px) {
    .app-layout :deep(.app-navbar .sidebar-toggle) { display: none; }
}
@media (max-width: 900px) {
    .app-body { flex-direction: column; }
    .app-body .app-sidebar { display: none; flex: none; }
    .app-body .app-sidebar.is-open { display: block; }
    #app-main { padding: clamp(10px, 2.5vw, 20px); }
}
</style>
