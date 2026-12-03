<script setup>
import AppIcon from './AppIcon.vue';

defineProps({
    action: { type: String, required: true },
    title: { type: String, required: true },
    type: { type: String, default: 'button' },
    showLabel: Boolean,
});

const variants = {
    menu: 'quiet',
    add: 'primary',
    view: 'quiet',
    edit: 'secondary',
    delete: 'danger',
    save: 'primary',
    cancel: 'quiet',
    close: 'quiet',
    prev: 'quiet',
    next: 'quiet',
    retry: 'quiet',
    buyer: 'quiet',
    alert: 'primary',
    search: 'primary',
    export: 'quiet',
    logout: 'quiet',
    send: 'primary',
    login: 'secondary',
};
</script>

<template>
    <button :type="type" :title="title" :aria-label="title" class="btn"
        :class="['btn--' + variants[action], { 'btn--icon': action !== 'login' && !showLabel }]">
        <AppIcon v-if="action !== 'login'" :name="action" :size="19" />
        <template v-if="action === 'login' || showLabel">{{ title }}</template>
    </button>
</template>

<style scoped>
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .45rem;
    padding: .42rem 1rem;
    border: 1px solid transparent;
    border-radius: 3px;
    cursor: pointer;
    font-size: .9rem;
    font-weight: 600;
    line-height: 1.25;
    text-align: center;
}
.btn--primary { color: white; background: var(--teal); border-color: #1b6155; }
.btn--primary:hover:enabled { background: #185c51; }
.btn--secondary { color: white; background: var(--navy); border-color: var(--navy-dark); }
.btn--secondary:hover:enabled { background: var(--navy-dark); }
.btn--quiet { color: var(--navy); background: white; border-color: var(--border); }
.btn--quiet:hover:enabled { background: #edf2f4; border-color: #9caab6; }
.btn:disabled { opacity: .55; cursor: default; }
.btn--danger { color: white; background: #a3332d; border-color: #8e2a26; }
.btn--danger:hover:enabled { background: #872923; }
.btn--icon { width: 38px; height: 38px; flex-shrink: 0; padding: 0; }
@media (pointer: coarse) {
    .btn--icon { width: 44px; height: 44px; }
}
</style>
