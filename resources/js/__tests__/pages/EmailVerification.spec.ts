import { enableAutoUnmount, mount } from '@vue/test-utils';
import axios from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { RouterView } from 'vue-router';
import { http } from '@/api/http';
import EmailVerificationNotice from '@/components/auth/EmailVerificationNotice.vue';
import { router } from '@/router';
import { useAuthStore } from '@/stores/auth';
import { apiError, flush, signIn } from '../helpers';

enableAutoUnmount(afterEach);

const LINK = '/verify-email?user=u-1&expires=1800000000&signature=abc';
const spyOnPost = () => vi.spyOn(http, 'post').mockResolvedValue({ data: { message: 'ok' } });
let post: ReturnType<typeof spyOnPost>;

beforeEach(async () => {
    vi.spyOn(axios, 'get').mockResolvedValue({});
    post = spyOnPost();
    vi.spyOn(window, 'scrollTo').mockImplementation(() => undefined);
    useAuthStore().checked = true;
    await router.push('/certificates/start');
});

async function open(path: string) {
    await router.push(path);
    const page = mount(RouterView, { global: { plugins: [router] } });
    await flush();
    return page;
}

describe('verify e-mail page', () => {
    it.each(['', '/en'])('confirms for a guest with the data from the link (%s)', async (prefix) => {
        const page = await open(prefix + LINK);

        expect(post).toHaveBeenCalledExactlyOnceWith('/verify-email', { user: 'u-1', expires: '1800000000', signature: 'abc' });
        expect(page.find('h1').text()).toBe(prefix ? 'E-mail confirmed' : 'Пошту підтверджено');
        expect(page.find('[role="alert"]').exists()).toBe(false);
        expect(page.find(`a[href="${prefix}/account"]`).exists()).toBe(true);
    });

    it('refreshes the signed-in user', async () => {
        const user = signIn({ email_verified: false });
        vi.spyOn(http, 'get').mockResolvedValue({ data: { data: { ...user, email_verified: true } } });
        await open(LINK);

        expect(useAuthStore().user?.email_verified).toBe(true);
    });

    it('explains a bad link', async () => {
        post.mockRejectedValueOnce(apiError(422, { message: 'x', errors: { signature: ['x'] } }));
        const page = await open('/verify-email');

        expect(page.find('h1').text()).toBe('Посилання не працює');
        expect(page.find('[role="alert"]').text()).toContain('термін минув');
    });

    it('offers to try again when the check did not happen', async () => {
        post.mockRejectedValueOnce(apiError(429, { message: 'Забагато спроб.' }));
        const page = await open(LINK);
        expect(page.find('[role="alert"]').text()).toBe('Забагато спроб.');

        await page.find('button').trigger('click');
        await flush();
        expect(page.find('h1').text()).toBe('Пошту підтверджено');
    });
});

describe('reminder in the account', () => {
    it('is hidden for a confirmed address', () => {
        signIn();
        expect(mount(EmailVerificationNotice).find('section').exists()).toBe(false);
    });

    it.each([
        [null, false],
        ['draft', true],
        ['rejected', true],
        ['pending_review', false],
        ['approved', false],
        ['suspended', false],
    ] as const)('mentions the review only while the profile can be sent: %s', (maker_status, mentioned) => {
        signIn({ email_verified: false, maker_status });
        const text = mount(EmailVerificationNotice).text();

        expect(text).toContain('olena@example.com');
        expect(text.includes('на перевірку')).toBe(mentioned);
    });

    it('sends the e-mail again, and forgets the message when the address changes', async () => {
        const user = signIn({ email_verified: false });
        post.mockResolvedValue({ data: { data: user } });
        const notice = mount(EmailVerificationNotice);
        await notice.find('button').trigger('click');
        await flush();

        expect(post).toHaveBeenCalledExactlyOnceWith('/me/email-verification');
        expect(notice.find('[role="status"]').text()).toContain('Лист надіслано');

        useAuthStore().setUser({ ...user, email: 'new@example.com' });
        await flush();
        expect(notice.find('[role="status"]').text()).toBe('');
    });

    it('disappears when the address turns out to be confirmed', async () => {
        const user = signIn({ email_verified: false });
        post.mockResolvedValue({ data: { data: { ...user, email_verified: true } } });
        const notice = mount(EmailVerificationNotice);
        await notice.find('button').trigger('click');
        await flush();

        expect(notice.find('section').exists()).toBe(false);
    });

    it('shows the limit', async () => {
        signIn({ email_verified: false });
        post.mockRejectedValueOnce(apiError(429, { message: 'Забагато дій поспіль.' }));
        const notice = mount(EmailVerificationNotice);
        await notice.find('button').trigger('click');
        await flush();

        expect(notice.find('[role="alert"]').text()).toBe('Забагато дій поспіль.');
    });
});
