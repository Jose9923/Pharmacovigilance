<script setup>
import BaseButton from './BaseButton.vue';
import { ref } from 'vue';
import { login } from '../api.js';

const username = ref('');
const password = ref('');
const busy = ref(false);
const error = ref('');

async function submit() {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        await login(username.value.trim(), password.value);
    } catch (exception) {
        error.value = exception.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <main class="login-page">
        <section class="login-panel" aria-labelledby="login-title">
            <header class="login-header">
                <span class="pharmacy-mark" aria-hidden="true"></span>
                <h1 id="login-title">Pharmacovigilance</h1>
            </header>
            <form class="login-form" @submit.prevent="submit">
                <label class="field">
                    <span>Username</span>
                    <input v-model="username" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" required>
                </label>
                <label class="field">
                    <span>Password</span>
                    <input v-model="password" name="password" type="password" autocomplete="current-password" required>
                </label>
                <p v-if="error" class="notice notice--error" role="alert">{{ error }}</p>
                <BaseButton action="login" :title="busy ? 'Signing in…' : 'Sign in'" type="submit" :disabled="busy" />
            </form>
        </section>
    </main>
</template>
