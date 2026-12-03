<script setup>
const year = new Date().getFullYear();
</script>

<template>
    <footer class="app-footer">© {{ year }} Pharmacovigilance</footer>
</template>

<style scoped>
.app-footer { padding: 10px 18px; border-top: 1px solid var(--border); background: var(--surface); color: var(--muted); text-align: center; font-size: .8rem; }
</style>
