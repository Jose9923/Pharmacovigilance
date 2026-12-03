<script setup>
defineProps({
    name: { type: String, required: true },
    size: { type: Number, default: 20 },
});

const paths = {
    menu: 'M3 6h18M3 12h18M3 18h18',
    add: 'M12 5v14M5 12h14',
    view: 'M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Zm13 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
    edit: 'm14 6 4 4M4 20l4.7-1 11-11a2.8 2.8 0 0 0-4-4l-11 11L4 20Z',
    delete: 'M3 6h18M9 6V3h6v3M5 6l1 14h12l1-14M10 10v6m4-6v6',
    save: 'M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2ZM7 3v6h9V3M7 21v-8h10v8',
    cancel: 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM5.6 5.6l12.8 12.8',
    close: 'm6 6 12 12M18 6 6 18',
    prev: 'm15 18-6-6 6-6',
    next: 'm9 6 6 6-6 6',
    retry: 'M3 5v6h6M3.5 11a8.5 8.5 0 1 1 1.7 6.5',
    buyer: 'M16 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM4 21v-2a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v2',
    alert: 'M5 17h14l-2-3V9a5 5 0 0 0-10 0v5l-2 3ZM10 20a2.3 2.3 0 0 0 4 0M12 2v2',
    search: 'M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0Zm-2 5 6 6',
    export: 'M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5',
    logout: 'M9 3H4v18h5M9 12h12m-5-5 5 5-5 5',
    send: 'm22 2-7 20-4-9-9-4 20-7ZM11 13 22 2',
    customers: 'M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2ZM10 10a2 2 0 1 1-4 0 2 2 0 0 1 4 0ZM5 16a3 3 0 0 1 6 0M14 9h5m-5 4h4',
    medications: 'm4.2 11.8 7.6-7.6a5.7 5.7 0 0 1 8 8l-7.6 7.6a5.7 5.7 0 0 1-8-8ZM8 8l8 8',
    orders: 'M9 5H6a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-3M9 3h6v4H9zM8 12h8m-8 4h6',
    users: 'M12 8a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM2 20v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2M16 5a3 3 0 0 1 0 6m2 3a5 5 0 0 1 4 5v1',
};
</script>

<template>
    <svg viewBox="0 0 24 24" :width="size" :height="size" fill="none" stroke="currentColor"
        stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
        <path :d="paths[name]" />
    </svg>
</template>
