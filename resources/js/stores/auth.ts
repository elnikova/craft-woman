import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { authApi } from '@/api/auth';
import type { LoginPayload, RegisterPayload, User } from '@/types/user';

export const useAuthStore = defineStore('auth', () => {
    const user = ref<User | null>(null);
    /** true after the first session check, so the guard doesn't flash redirects */
    const checked = ref(false);

    /** E-mail typed on one auth page and prefilled on the next; kept in memory because it must not appear in the URL */
    const emailDraft = ref('');

    const isAuthenticated = computed(() => user.value !== null);
    const isMaster = computed(() => user.value?.role === 'master');
    /** Has a maker profile (any status): show the entry to the studio */
    const hasStudio = computed(() => (user.value?.maker_status ?? null) !== null);
    const isAdmin = computed(() => user.value?.role === 'admin');

    async function fetchUser(): Promise<User | null> {
        try {
            user.value = await authApi.me();
        } catch {
            user.value = null; // 401 means a guest, which is fine
        } finally {
            checked.value = true;
        }
        return user.value;
    }

    async function login(payload: LoginPayload): Promise<User> {
        user.value = await authApi.login(payload);
        return user.value;
    }

    async function register(payload: RegisterPayload): Promise<User> {
        user.value = await authApi.register(payload);
        return user.value;
    }

    async function logout(): Promise<void> {
        await authApi.logout();
        user.value = null;
    }

    function setMakerStatus(status: User['maker_status']) {
        if (user.value) user.value = { ...user.value, maker_status: status };
    }

    function setUser(next: User) {
        user.value = next;
    }

    /** The server has already ended the session (password reset) */
    function clearUser() {
        user.value = null;
    }

    /** Read the carried-over e-mail once, so it doesn't stay around for the next person at this computer */
    function takeEmailDraft(): string {
        const email = emailDraft.value;
        emailDraft.value = '';
        return email;
    }

    return { user, checked, emailDraft, takeEmailDraft, setUser, clearUser, isAuthenticated, isMaster, isAdmin, hasStudio, fetchUser, login, register, logout, setMakerStatus };
});
