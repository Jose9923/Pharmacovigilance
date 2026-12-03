<script setup>
import AppIcon from './AppIcon.vue';

defineProps({
    icon: { type: String, required: true },
    as: { type: String, default: 'h2' },
});
</script>

<template>
    <component :is="as" class="view-heading">
        <AppIcon :name="icon" />
        <span><slot /></span>
    </component>
</template>

<style scoped>
.view-heading { display: flex; align-items: center; gap: .55rem; min-width: 0; }
</style>
