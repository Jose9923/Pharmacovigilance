<script setup>
import { computed } from 'vue';
import BaseButton from './BaseButton.vue';

const props = defineProps({
    pagination: { type: Object, required: true },
    singular: { type: String, required: true },
    plural: { type: String, required: true },
    disabled: Boolean,
});
const emit = defineEmits(['page']);

const page = computed(() => Number(props.pagination.current_page));
const count = computed(() => {
    const { per_page, total } = props.pagination;
    const first = (page.value - 1) * per_page + 1;
    const last = Math.min(page.value * per_page, total);
    const label = total === 1 ? props.singular : props.plural;
    return total > 0 && first <= last ? `${first}–${last} of ${total} ${label}` : `${total} ${label}`;
});
</script>

<template>
    <nav class="table-pagination" :aria-label="'Pagination for ' + plural">
        <p class="page-count" aria-live="polite">{{ count }}</p>
        <div class="page-controls">
            <BaseButton action="prev" title="Previous page" :disabled="disabled || !pagination.total || page <= 1"
                @click="emit('page', Math.min(page - 1, pagination.last_page))" />
            <span>Page {{ page }} of {{ pagination.last_page }}</span>
            <BaseButton action="next" title="Next page" :disabled="disabled || !pagination.total || page >= pagination.last_page"
                @click="emit('page', page + 1)" />
        </div>
    </nav>
</template>

<style scoped>
.table-pagination { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 16px; margin: 0; padding: 10px var(--table-inset); color: var(--muted); font-size: .88rem; }
.page-count { margin: 0; }
.page-controls { display: flex; align-items: center; gap: 8px; white-space: nowrap; }
</style>
