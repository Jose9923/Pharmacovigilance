import { shallowRef } from 'vue';

const storageKey = 'pharmacovigilance.session';
const expired = 'Your session has expired. Please sign in again.';
let sessionVersion = 0;
let pendingRefresh = null;

function readSession() {
    try {
        const saved = JSON.parse(sessionStorage.getItem(storageKey));
        return saved?.access_token && saved.user && Array.isArray(saved.permissions) ? saved : null;
    } catch {
        return null;
    }
}

export const session = shallowRef(readSession());

function saveSession(value) {
    session.value = value;
    try {
        if (value) sessionStorage.setItem(storageKey, JSON.stringify(value));
        else sessionStorage.removeItem(storageKey);
    } catch {
        // Si el navegador bloquea el almacenamiento, la sesión dura hasta recargar.
    }
}

async function requestApi(path, options, token) {
    const headers = { Accept: 'application/json' };
    if (token) headers.Authorization = 'Bearer ' + token;
    if (options.body !== undefined) headers['Content-Type'] = 'application/json';
    try {
        return await fetch('/api' + path, {
            method: options.method || 'GET',
            headers,
            cache: 'no-store',
            signal: options.signal,
            body: options.body === undefined ? undefined : JSON.stringify(options.body),
        });
    } catch (error) {
        if (error.name === 'AbortError') throw error;
        throw new Error('Could not connect to the server. Check your internet connection.');
    }
}

async function responseJson(response) {
    const result = await response.json().catch(() => null);
    if (!response.ok || !result?.success) {
        const details = result?.errors && Object.values(result.errors).flat().find(value => typeof value === 'string');
        const error = new Error(details || result?.message || 'The request could not be completed.');
        error.details = result?.errors;
        throw error;
    }
    return result;
}

export async function login(username, password) {
    const response = await requestApi('/login', { method: 'POST', body: { username, password } });
    const result = await responseJson(response);
    sessionVersion++;
    saveSession(result.data);
}

export function logout() {
    sessionVersion++;
    pendingRefresh = null;
    saveSession(null);
}

async function refresh(token, version) {
    const response = await requestApi('/refresh', { method: 'POST' }, token);
    if (sessionVersion !== version) throw new Error(expired);
    if (response.status === 401) {
        logout();
        throw new Error(expired);
    }
    const result = await responseJson(response);
    if (sessionVersion !== version) throw new Error(expired);
    saveSession(result.data);
}

async function authenticatedRequest(path, options = {}) {
    const token = session.value?.access_token;
    if (!token) throw new Error(expired);
    const version = sessionVersion;
    let response = await requestApi(path, options, token);
    if (sessionVersion !== version) throw new Error(expired);
    if (response.status === 401) {
        // Las consultas en paralelo comparten la renovación del mismo token.
        if (session.value.access_token === token) {
            pendingRefresh ??= refresh(token, version);
            const currentRefresh = pendingRefresh;
            try {
                await currentRefresh;
            } finally {
                if (pendingRefresh === currentRefresh) pendingRefresh = null;
            }
        }
        if (sessionVersion !== version) throw new Error(expired);
        response = await requestApi(path, options, session.value.access_token);
        if (sessionVersion !== version) throw new Error(expired);
        if (response.status === 401) {
            logout();
            throw new Error(expired);
        }
    }
    return response;
}

export async function api(path, options = {}) {
    return responseJson(await authenticatedRequest(path, options));
}

export async function downloadOrders(query = '') {
    const filters = query.toString();
    const response = await authenticatedRequest('/orders/export' + (filters ? '?' + filters : ''));
    if (!response.ok) await responseJson(response);
    const url = URL.createObjectURL(await response.blob());
    const link = document.createElement('a');
    link.href = url;
    link.download = 'orders.csv';
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}
