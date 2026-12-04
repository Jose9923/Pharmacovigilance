<script setup>
import { computed, nextTick, ref, useId, watch } from 'vue';
import AppIcon from './AppIcon.vue';

const props = defineProps({
    options: { type: Array, required: true },
    label: { type: String, required: true },
    searchLabel: { type: String, required: true },
    id: String,
    describedBy: String,
    multiple: Boolean,
    disabled: Boolean,
    placeholder: { type: String, default: 'Select an option' },
});
const selected = defineModel({ type: [Array, String, Number], required: true });
const generatedId = useId();
const controlId = computed(() => props.id || generatedId);
const singleOption = computed(() => props.options.find(option => String(option.value) === String(selected.value)));
const hasTags = computed(() => props.multiple && selected.value.length > 0);
const summary = computed(() => props.multiple ? selected.value.join(', ') : singleOption.value?.label);
const root = ref(null);
const trigger = ref(null);
const search = ref(null);
const choices = ref(null);
const open = ref(false);
const query = ref('');

function searchText(text) {
    return text.trim().toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
}

const matches = computed(() => {
    const text = searchText(query.value);
    if (!text) return props.options;
    return props.options.filter(option => searchText(option.label).includes(text));
});

async function show() {
    if (props.disabled) return;
    open.value = true;
    await nextTick();
    search.value?.focus();
}

function close() {
    open.value = false;
    query.value = '';
}

function isSelected(option) {
    return props.multiple ? selected.value.includes(option.value) : option === singleOption.value;
}

function removeTag(value) {
    if (props.disabled) return;
    selected.value = selected.value.filter(item => item !== value);
    if (open.value) search.value?.focus();
    else trigger.value?.focus();
}

function choose(option) {
    if (props.disabled) return;
    if (props.multiple) {
        if (isSelected(option)) removeTag(option.value);
        else selected.value = [...selected.value, option.value];
        return;
    }
    selected.value = option.value;
    close();
    trigger.value?.focus();
}

function focusChoice(event, step) {
    const controls = Array.from(choices.value.querySelectorAll('button'));
    const index = controls.indexOf(event.target);
    const next = index === -1 && step < 0 ? controls.length - 1 : index + step;
    if (next < 0) search.value.focus();
    else controls[next]?.focus();
}

function escape(event) {
    if (!open.value) return;
    event.preventDefault();
    event.stopPropagation();
    close();
    trigger.value?.focus();
}

function outside(event) {
    if (open.value && !root.value.contains(event.target)) close();
}

function leave(event) {
    if (event.relatedTarget && !root.value.contains(event.relatedTarget)) close();
}

watch(() => props.disabled, disabled => { if (disabled) close(); });
watch(open, (visible, _, onCleanup) => {
    if (!visible) return;
    document.addEventListener('pointerdown', outside);
    onCleanup(() => document.removeEventListener('pointerdown', outside));
});
</script>

<template>
    <div ref="root" class="searchable-select" @keydown.esc="escape" @focusout="leave">
        <label :for="controlId">{{ label }}</label>
        <div class="select-control">
            <button :id="controlId" ref="trigger" type="button" class="select-trigger" :class="{ 'has-tags': hasTags }" :disabled="disabled"
                :aria-expanded="open" :aria-controls="open ? controlId + '-choices' : undefined"
                :aria-describedby="[controlId + '-summary', describedBy].filter(Boolean).join(' ')"
                @click="open ? close() : show()" @keydown.down.prevent="show">
                <span :id="controlId + '-summary'" :class="{ 'sr-only': hasTags }">{{ summary || placeholder }}</span>
                <AppIcon name="next" :size="16" class="chevron" />
            </button>
            <ul v-if="hasTags" class="selected-tags" :aria-label="'Selected ' + label">
                <li v-for="value in selected" :key="value">
                    <span>{{ value }}</span>
                    <button type="button" :disabled="disabled" :title="'Remove ' + value" :aria-label="'Remove ' + value" @click="removeTag(value)">
                        <AppIcon name="close" :size="14" />
                    </button>
                </li>
            </ul>
        </div>
        <div v-if="open" :id="controlId + '-choices'" class="select-panel"
            @keydown.down.prevent="focusChoice($event, 1)" @keydown.up.prevent="focusChoice($event, -1)">
            <input ref="search" v-model="query" type="search" :aria-label="searchLabel" :placeholder="searchLabel"
                autocomplete="off" @keydown.enter.prevent="matches.length && choose(matches[0])">
            <div ref="choices" role="group" :aria-label="label" class="select-options">
                <button v-for="option in matches" :key="option.value" type="button" :aria-pressed="isSelected(option)" @click="choose(option)">
                    {{ option.label }} <span v-if="!multiple && isSelected(option)" aria-hidden="true">✓</span>
                </button>
                <p v-if="!matches.length" role="status">No matching options.</p>
            </div>
        </div>
    </div>
</template>

<style scoped>
.searchable-select { position: relative; min-width: 0; color: var(--ink); font-size: .85rem; }
.searchable-select > label { display: block; margin-bottom: .35rem; font-weight: 600; }
.select-control { display: grid; min-width: 0; }
.select-trigger, .selected-tags { grid-area: 1 / 1; }
.select-trigger, .select-panel > input { width: 100%; min-height: 38px; border: 1px solid #aebbc5; border-radius: 3px; background: white; color: var(--ink); font-size: .94rem; }
.select-trigger { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .45rem .65rem; text-align: left; cursor: pointer; }
.select-trigger:disabled { opacity: .6; cursor: default; }
.select-trigger span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.select-trigger.has-tags { justify-content: flex-end; }
.selected-tags { position: relative; display: flex; flex-wrap: wrap; align-self: center; gap: 4px; min-width: 0; margin: 4px 2.15rem 4px 5px; padding: 0; list-style: none; pointer-events: none; }
.selected-tags li { display: inline-flex; align-items: center; max-width: 100%; gap: 2px; padding-left: 6px; border-radius: 3px; background: #e4f0ed; color: #185c51; }
.selected-tags li > span { min-width: 0; overflow-wrap: anywhere; }
.selected-tags button { display: grid; place-items: center; flex: none; width: 26px; height: 26px; border-radius: 3px; pointer-events: auto; cursor: pointer; }
.selected-tags button:hover:enabled, .selected-tags button:focus-visible { background: #c9e2dc; }
.selected-tags button:disabled { opacity: .55; cursor: default; }
.chevron { flex: none; transform: rotate(90deg); }
[aria-expanded="true"] .chevron { transform: rotate(-90deg); }
.select-panel { position: absolute; inset: calc(100% + 3px) 0 auto; z-index: 2; padding: 8px; background: white; border: 1px solid var(--border); border-radius: 3px; box-shadow: 0 4px 12px rgb(30 50 68 / 14%); }
:global(.modal-body .select-panel) { position: static; margin-top: 3px; }
.select-panel > input { padding: .4rem .55rem; }
.select-options { max-height: min(14rem, 38dvh); margin-top: 5px; overflow: auto; overscroll-behavior: contain; }
.select-options button { display: flex; align-items: center; justify-content: space-between; gap: 8px; width: 100%; min-height: 36px; padding: 4px 8px; text-align: left; overflow-wrap: anywhere; cursor: pointer; }
.select-options button[aria-pressed="true"] { color: var(--teal); background: #e4f0ed; font-weight: 600; }
.select-options button:hover, .select-options button:focus-visible { background: #f1f7f6; }
.select-options p { margin: .5rem .25rem; color: var(--muted); }
</style>
