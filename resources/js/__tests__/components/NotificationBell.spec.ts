import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import NotificationBell from "@/components/notifications/NotificationBell.vue";
import { useNotificationsStore } from "@/stores/notifications";
import { makeRouter } from "../helpers";

const mountBell = () =>
    mount(NotificationBell, { global: { plugins: [makeRouter("/")] } });

describe("NotificationBell", () => {
    it("has no badge and a plain label when everything is read", () => {
        const w = mountBell();

        expect(w.attributes("aria-label")).toBe("Сповіщення");
        expect(w.find("span").exists()).toBe(false);
        expect(w.attributes("href")).toBe("/account-notifications"); // stub route path
    });

    it("shows the unread count, capped at 99+", async () => {
        const store = useNotificationsStore();
        store.set(7);
        const w = mountBell();
        expect(w.find("span").text()).toBe("7");
        expect(w.attributes("aria-label")).toBe("Сповіщення, непрочитаних: 7");

        store.set(150);
        await w.vm.$nextTick();
        expect(w.find("span").text()).toBe("99+");
        expect(w.attributes("aria-label")).toContain("150");
    });
});
