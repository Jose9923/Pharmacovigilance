import { createApp } from 'vue';
import App from './App.vue';

const root = document.getElementById('pharmacovigilance');
if (root) createApp(App, { smsTrialMode: root.dataset.smsTrialMode === 'true' }).mount(root);
