import { ensureCsrfCookie, http } from './http';
import type { LoginPayload, RegisterPayload, ResetPasswordPayload, User, VerifyEmailPayload, Wrapped } from '@/types/user';

export const authApi = {
    async login(payload: LoginPayload): Promise<User> {
        await ensureCsrfCookie();
        const { data } = await http.post<Wrapped<User>>('/login', payload);
        return data.data;
    },

    async register(payload: RegisterPayload): Promise<User> {
        await ensureCsrfCookie();
        const { data } = await http.post<Wrapped<User>>('/register', payload);
        return data.data;
    },

    /** Always succeeds for a well-formed e-mail, whether or not the account exists */
    async forgotPassword(email: string): Promise<void> {
        await ensureCsrfCookie();
        await http.post('/forgot-password', { email });
    },

    /** The server also signs the user out on every device */
    async resetPassword(payload: ResetPasswordPayload): Promise<void> {
        await ensureCsrfCookie();
        await http.post('/reset-password', payload);
    },

    async verifyEmail(payload: VerifyEmailPayload): Promise<void> {
        await ensureCsrfCookie();
        await http.post('/verify-email', payload);
    },

    async me(): Promise<User> {
        const { data } = await http.get<Wrapped<User>>('/me');
        return data.data;
    },

    async logout(): Promise<void> {
        await http.post('/logout');
    },
};
