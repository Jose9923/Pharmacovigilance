<script setup>
import AppIcon from '../AppIcon.vue';

defineProps({
    sections: { type: Array, required: true },
    activeId: { type: String, required: true },
    open: Boolean,
});
const emit = defineEmits(['navigate']);
</script>

<template>
    <aside id="app-sidebar" class="app-sidebar" :class="{ 'is-open': open }">
        <nav aria-label="Main navigation">
            <ul class="sidebar-links">
                <li v-for="section in sections" :key="section.id">
                    <a :href="section.href" :aria-current="section.id === activeId ? 'page' : undefined"
                        @click="emit('navigate', $event, section.id)">
                        <AppIcon :name="section.icon" />
                        {{ section.label }}
                    </a>
                </li>
            </ul>
        </nav>
    </aside>
</template>

<style scoped>
.app-sidebar { min-width: 0; background: #f6f8f9; border-inline-end: 1px solid var(--border); }
.sidebar-links { display: grid; gap: 3px; padding: 14px 8px; margin: 0; list-style: none; }
.sidebar-links a { display: flex; align-items: center; gap: .65rem; min-height: 40px; padding: 7px 12px; border-inline-start: 3px solid transparent; border-radius: 3px; color: var(--navy); font-size: .94rem; text-decoration: none; overflow-wrap: anywhere; }
.sidebar-links a:hover { background: #e8eef1; }
.sidebar-links a[aria-current="page"] { background: #e3f0ec; border-inline-start-color: var(--teal); color: #18594f; font-weight: 650; }
@media (max-width: 900px) {
    .sidebar-links { padding-block: 8px; }
    .sidebar-links a { min-height: 44px; }
}
</style>
