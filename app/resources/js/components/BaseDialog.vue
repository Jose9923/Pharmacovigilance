<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import BaseButton from './BaseButton.vue';
import ViewHeading from './ViewHeading.vue';

const props = defineProps({
    title: { type: String, required: true },
    icon: { type: String, required: true },
    busy: { type: Boolean, default: false },
});
const emit = defineEmits(['close']);
const dialog = ref(null);
let opener;

function requestClose() {
    if (!props.busy) emit('close');
}

onMounted(() => {
    opener = document.activeElement;
    dialog.value.showModal();
});

onBeforeUnmount(() => {
    dialog.value?.close();
    if (opener instanceof HTMLElement && opener.isConnected) {
        opener.focus({ preventScroll: true });
    }
});
</script>

<template>
    <Teleport to="body">
        <dialog ref="dialog" class="modal" :aria-label="title" @cancel.prevent="requestClose" @click.self="requestClose">
            <div class="modal-panel">
                <header class="modal-header">
                    <ViewHeading :icon="icon">{{ title }}</ViewHeading>
                    <BaseButton action="close" title="Close" autofocus :disabled="busy" @click="requestClose" />
                </header>
                <div class="modal-body"><slot /></div>
                <footer v-if="$slots.actions" class="modal-actions"><slot name="actions" /></footer>
            </div>
        </dialog>
    </Teleport>
</template>

<style scoped>
.modal {
    width: min(32rem, calc(100% - 2rem));
    max-height: calc(100dvh - 2rem);
    margin: auto;
    padding: 0;
    border: 1px solid var(--border);
    border-radius: 4px;
    background: #fff;
    color: var(--navy);
    box-shadow: 0 5px 20px rgb(10 35 51 / 18%);
    overflow: auto;
    overscroll-behavior: contain;
}
.modal::backdrop { background: rgb(11 35 53 / 20%); }
.modal-header, .modal-actions { display: flex; align-items: center; gap: 12px; }
.modal-header { justify-content: space-between; border-bottom: 1px solid var(--border); padding: 14px 20px; }
.modal-header h2 { margin: 0; font-size: 1.22rem; line-height: 1.3; font-weight: 650; }
.modal-body { padding: 20px; overflow-wrap: anywhere; }
.modal-actions { justify-content: flex-end; flex-wrap: wrap; border-top: 1px solid var(--border); padding: 14px 20px; }
</style>
