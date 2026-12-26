import { enableAutoUnmount, mount } from '@vue/test-utils';
import axios from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { RouterView } from 'vue-router';
import { http } from '@/api/http';
import { router } from '@/router';
import { useAuthStore } from '@/stores/auth';
import { apiError, flush, signIn } from '../helpers';

// The real router and API client: only the network is replaced
enableAutoUnmount(afterEach);

const LINK = '/reset-password?token=abc123&email=olena%2Bshop%40example.com';
const EMAIL = 'olena+shop@example.com';

const spyOnPost = () => vi.spyOn(http, 'post').mockResolvedValue({ data: { message: 'ok' } });
const spyOnCsrf = () => vi.spyOn(axios, 'get').mockResolvedValue({});
let post: ReturnType<typeof spyOnPost>;
let csrf: ReturnType<typeof spyOnCsrf>;

beforeEach(async () => {
    csrf = spyOnCsrf();
    post = spyOnPost();
    vi.spyOn(window, 'scrollTo').mockImplementation(() => undefined);
    useAuthStore().checked = true;
    // The router is shared between tests: start each one away from the pages under test
    await router.push('/certificates/start');
});

async function open(path: string) {
    await router.push(path);
    const wrapper = mount(RouterView, { attachTo: document.body, global: { plugins: [router] } });
    await flush();
    return wrapper;
}

type Page = Awaited<ReturnType<typeof open>>;
const submit = async (page: Page) => {
    await page.find('form').trigger('submit');
    await flush();
};
const query = () => router.currentRoute.value.query;
const routeName = () => router.currentRoute.value.name;
const focused = () => document.activeElement as HTMLElement;

/** Text of the message linked to the field through aria-describedby */
const fieldError = (page: Page, selector: string) => {
    const input = page.find(selector);
    expect(input.attributes('aria-invalid')).toBe('true');
    return page.find(`[id="${input.attributes('aria-describedby')!.split(' ')[0]}"]`).text();
};

describe('password reset routes', () => {
    it.each([
        ['/forgot-password', 'forgot-password', ''],
        ['/en/forgot-password', 'forgot-password', 'en'],
        ['/reset-password', 'reset-password', ''],
        ['/en/reset-password', 'reset-password', 'en'],
    ])('%s resolves', (path, name, locale) => {
        const route = router.resolve(path);
        expect(route.name).toBe(name);
        expect(route.params.locale ?? '').toBe(locale);
    });

    it('sets a translated title', async () => {
        await router.push('/forgot-password');
        expect(document.title).toBe('Відновлення пароля — Craft Woman');
        await router.push('/en/reset-password');
        expect(document.title).toBe('New password — Craft Woman');
    });

    it('keeps the link data when a signed-in English user is moved to /en', async () => {
        vi.resetModules();
        window.history.replaceState({}, '', '/');
        const { router: fresh } = await import('@/router');
        const { useAuthStore: freshStore } = await import('@/stores/auth');
        const { createPinia, setActivePinia } = await import('pinia');
        setActivePinia(createPinia());
        const auth = freshStore();
        auth.checked = true;
        auth.user = { uuid: 'u-1', locale: 'en' } as never;

        await fresh.push(LINK);

        expect(fresh.currentRoute.value.path).toBe('/en/reset-password');
        expect(fresh.currentRoute.value.query).toEqual({ token: 'abc123', email: EMAIL });
    });
});

describe('forgot password', () => {
    it('opens from the sign-in page and carries the typed e-mail outside the URL', async () => {
        const page = await open('/login');
        await page.find('input[type="email"]').setValue('olena@example.com');
        const link = page.findAll('a').find((a) => a.text() === 'Забули пароль?')!;
        expect(link.attributes('href')).toBe('/forgot-password');

        await link.trigger('click');
        await vi.waitFor(() => expect(routeName()).toBe('forgot-password'));
        await flush();

        expect(router.currentRoute.value.fullPath).toBe('/forgot-password');
        expect((page.find('input[type="email"]').element as HTMLInputElement).value).toBe('olena@example.com');
    });

    it('confirms without saying whether the account exists', async () => {
        const page = await open('/forgot-password');
        await page.find('input[type="email"]').setValue('olena@example.com');
        await submit(page);

        expect(csrf).toHaveBeenCalledWith('/sanctum/csrf-cookie', expect.anything());
        expect(post).toHaveBeenCalledExactlyOnceWith('/forgot-password', { email: 'olena@example.com' });
        const status = page.find('[role="status"]');
        expect(status.text()).toContain('Якщо акаунт з адресою olena@example.com існує');
        expect(status.text()).toContain('60 хвилин');
        expect(status.text()).toContain('Спам');
        expect(focused()).toBe(status.element);
        expect(page.find('form').exists()).toBe(false);
        expect(page.find('a[href="/login"]').exists()).toBe(true);
    });

    it('goes back to the form with the address kept', async () => {
        const page = await open('/forgot-password');
        await page.find('input[type="email"]').setValue('olena@example.com');
        await submit(page);
        await page.findAll('button').find((b) => b.text().startsWith('Надіслати ще раз'))!.trigger('click');
        await flush();

        const input = page.find('input[type="email"]').element as HTMLInputElement;
        expect(input.value).toBe('olena@example.com');
        expect(focused()).toBe(input);
    });

    it('shows a 422 next to the field and focuses it', async () => {
        post.mockRejectedValueOnce(apiError(422, { message: 'Помилка', errors: { email: ['Вкажіть правильну пошту.'] } }));
        const page = await open('/forgot-password');
        await submit(page);

        expect(fieldError(page, 'input[type="email"]')).toBe('Вкажіть правильну пошту.');
        expect(focused()).toBe(page.find('input[type="email"]').element);
        expect(page.find('[role="alert"]').exists()).toBe(false);
    });

    it('shows a 429 as an alert above the form', async () => {
        post.mockRejectedValueOnce(apiError(429, { message: 'Забагато спроб.' }));
        const page = await open('/forgot-password');
        await submit(page);

        const alert = page.find('[role="alert"]');
        expect(alert.text()).toBe('Забагато спроб.');
        expect(focused()).toBe(alert.element);
        expect(page.find('form').exists()).toBe(true);
    });

    it('sends one request when the form is submitted twice', async () => {
        const page = await open('/forgot-password');
        const form = page.find('form');
        void form.trigger('submit');
        void form.trigger('submit');
        await flush();

        expect(post).toHaveBeenCalledTimes(1);
    });
});

describe('reset password', () => {
    async function fill(page: Page, password = 'new-secret-1') {
        for (const input of page.findAll('input[type="password"]')) await input.setValue(password);
    }

    it.each(['', '/en'])('takes the token and e-mail out of the address but keeps using them (%s)', async (prefix) => {
        const page = await open(prefix + LINK);

        expect(router.currentRoute.value.fullPath).toBe(`${prefix}/reset-password`);
        expect(window.location.href).not.toContain('abc123');
        expect(page.find('form').text()).toContain(EMAIL);

        await fill(page);
        await submit(page);
        expect(csrf).toHaveBeenCalled();
        expect(post).toHaveBeenCalledExactlyOnceWith('/reset-password', {
            token: 'abc123',
            email: EMAIL,
            password: 'new-secret-1',
            password_confirmation: 'new-secret-1',
        });
        expect(router.currentRoute.value.path).toBe(`${prefix}/login`);
    });

    it('works for a signed-in visitor: signs them out here and asks to sign in again', async () => {
        signIn();
        const page = await open(LINK);
        await fill(page);
        await submit(page);

        expect(useAuthStore().user).toBeNull();
        expect(routeName()).toBe('login');
        const status = page.find('[role="status"]');
        expect(status.text()).toBe('Пароль змінено. Увійдіть з новим паролем.');
        expect(focused()).toBe(status.element);
        expect((page.find('input[type="email"]').element as HTMLInputElement).value).toBe(EMAIL);
        expect(JSON.stringify(query())).not.toContain('olena');
    });

    it('shows password problems at the field', async () => {
        signIn();
        post.mockRejectedValueOnce(apiError(422, { message: 'Помилка', errors: { password: ['Паролі не збігаються.'] } }));
        const page = await open(LINK);
        await fill(page);
        await submit(page);

        expect(fieldError(page, 'input[type="password"]')).toBe('Паролі не збігаються.');
        expect(focused()).toBe(page.find('input[type="password"]').element);
        expect(routeName()).toBe('reset-password');
        expect(useAuthStore().user).not.toBeNull();
    });

    it('shows a 429 as an alert and keeps the form', async () => {
        post.mockRejectedValueOnce(apiError(429, { message: 'Забагато спроб.' }));
        const page = await open(LINK);
        await fill(page);
        await submit(page);

        expect(page.find('[role="alert"]').text()).toBe('Забагато спроб.');
        expect(focused()).toBe(page.find('[role="alert"]').element);
        expect(page.find('form').exists()).toBe(true);
    });

    it('offers a new link when the server refuses this one, also to a signed-in visitor', async () => {
        signIn();
        post.mockRejectedValueOnce(apiError(422, { message: 'Помилка', errors: { token: ['Недійсне посилання.'] } }));
        const page = await open(LINK);
        await fill(page);
        await submit(page);

        const alert = page.find('[role="alert"]');
        expect(alert.text()).toContain('уже використане');
        expect(focused()).toBe(alert.element);
        expect(page.find('form').exists()).toBe(false);

        await page.findAll('a').find((a) => a.text() === 'Отримати нове посилання')!.trigger('click');
        await vi.waitFor(() => expect(routeName()).toBe('forgot-password'));
        await flush();
        expect((page.find('input[type="email"]').element as HTMLInputElement).value).toBe(EMAIL);
    });

    it.each(['/reset-password', '/reset-password?token=abc123', '/reset-password?email=olena%40example.com'])(
        'explains an incomplete link: %s',
        async (path) => {
            const page = await open(path);

            expect(page.find('[role="alert"]').text()).toContain('бракує даних');
            expect(page.find('form').exists()).toBe(false);
            expect(page.findAll('a').find((a) => a.text() === 'Отримати нове посилання')!.attributes('href')).toBe('/forgot-password');
            expect(query()).toEqual({});
        },
    );
});
