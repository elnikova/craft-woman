import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { notificationsApi } from "@/api/notifications";
import { useNotificationsStore } from "@/stores/notifications";

vi.mock("@/api/notifications", () => ({
    notificationsApi: { unreadCount: vi.fn() },
}));
const api = vi.mocked(notificationsApi);

describe("notifications store", () => {
    beforeEach(() => {
        vi.useFakeTimers();
        api.unreadCount.mockResolvedValue(3);
    });
    afterEach(() => {
        useNotificationsStore().track(false);
        vi.useRealTimers();
    });

    it("asks for the counter when a user signs in and then once a minute", async () => {
        const store = useNotificationsStore();
        store.track(true);
        await vi.advanceTimersByTimeAsync(0);
        expect(store.unread).toBe(3);
        expect(api.unreadCount).toHaveBeenCalledTimes(1);

        api.unreadCount.mockResolvedValue(5);
        await vi.advanceTimersByTimeAsync(60_000);
        expect(store.unread).toBe(5);
        expect(api.unreadCount).toHaveBeenCalledTimes(2);
    });

    it("stops polling and resets on sign-out", async () => {
        const store = useNotificationsStore();
        store.track(true);
        await vi.advanceTimersByTimeAsync(0);
        store.track(false);
        await vi.advanceTimersByTimeAsync(5 * 60_000);

        expect(store.unread).toBe(0);
        expect(api.unreadCount).toHaveBeenCalledTimes(1);
    });

    it("keeps the last number when a request fails", async () => {
        const store = useNotificationsStore();
        store.track(true);
        await vi.advanceTimersByTimeAsync(0);
        api.unreadCount.mockRejectedValue(new Error("offline"));
        await vi.advanceTimersByTimeAsync(60_000);

        expect(store.unread).toBe(3);
    });

    it("never goes below zero", () => {
        const store = useNotificationsStore();
        store.set(-2);
        expect(store.unread).toBe(0);
    });
});
