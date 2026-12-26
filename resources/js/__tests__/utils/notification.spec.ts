import { afterEach, describe, expect, it, vi } from "vitest";
import { applyLocale } from "@/i18n";
import type { AppNotification } from "@/types/notification";
import {
    notificationLink,
    notificationText,
    timeAgo,
} from "@/utils/notification";

function make(over: Partial<AppNotification>): AppNotification {
    return {
        id: "n1",
        type: "order_paid",
        params: {},
        path: null,
        read_at: null,
        created_at: "2026-12-01T10:00:00Z",
        ...over,
    };
}

describe("notificationText", () => {
    it("fills the message with its params", () => {
        expect(notificationText(make({ params: { number: "CW-7" } }))).toEqual({
            title: "Замовлення CW-7 оплачено",
            detail: null,
        });
    });

    it("adds optional lines only when their param is present", () => {
        const shipped = make({
            type: "order_shipped",
            params: { number: "CW-7", maker: "Глиняна хата", tracking: "2045" },
        });
        expect(notificationText(shipped).detail).toBe(
            "Номер для відстеження: 2045",
        );
        expect(
            notificationText({
                ...shipped,
                params: { ...shipped.params, tracking: null },
            }).detail,
        ).toBeNull();
    });

    it("shows the reason as a note", () => {
        const n = make({
            type: "workshop_cancelled",
            params: { workshop: "Гончарство", note: "Захворіла" },
        });
        expect(notificationText(n)).toEqual({
            title: "Майстер-клас «Гончарство» скасовано",
            detail: "Причина: Захворіла",
        });
    });

    it("translates listing kinds and shows dates in the message time zone", () => {
        expect(
            notificationText(
                make({
                    type: "moderation_approved",
                    params: { kind: "course", title: "Вишивка" },
                }),
            ).title,
        ).toBe("Опубліковано: курс «Вишивка»");

        const reminder = make({
            type: "workshop_reminder",
            params: {
                workshop: "Гончарство",
                starts_at: "2026-12-05T08:00:00Z",
                timezone: "Europe/Kyiv",
            },
        });
        expect(notificationText(reminder).title).toContain("5 грудня о 10:00");
    });
});

describe("notificationLink", () => {
    it("keeps Ukrainian paths and prefixes English ones", () => {
        const n = make({ path: "/account/orders/CW-7" });
        expect(notificationLink(n)).toBe("/account/orders/CW-7");
        applyLocale("en");
        expect(notificationLink(n)).toBe("/en/account/orders/CW-7");
        expect(notificationLink(make({ path: null }))).toBeNull();
    });
});

describe("timeAgo", () => {
    afterEach(() => vi.useRealTimers());

    it('goes from "just now" to minutes, hours, days and a date', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date("2026-12-01T12:00:00Z"));
        expect(timeAgo("2026-12-01T11:59:40Z")).toBe("щойно");
        expect(timeAgo("2026-12-01T11:55:00Z")).toBe("5 хвилин тому");
        expect(timeAgo("2026-12-01T09:00:00Z")).toBe("3 години тому");
        expect(timeAgo("2026-11-30T12:00:00Z")).toBe("учора");
        expect(timeAgo("2026-11-10T12:00:00Z")).toMatch(/^10 лист/);
    });
});
