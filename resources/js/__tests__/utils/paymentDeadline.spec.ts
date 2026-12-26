import { describe, expect, it } from "vitest";
import {
    REMINDER_HOURS,
    deadlineOf,
    formatLeft,
} from "@/utils/paymentDeadline";

const NOW = Date.parse("2026-12-01T12:00:00Z");
const inHours = (h: number) => new Date(NOW + h * 3_600_000).toISOString();

describe("deadlineOf", () => {
    it("is null when nothing has to be paid", () => {
        expect(
            deadlineOf(
                { status: "processing", payment_due_at: inHours(5) },
                NOW,
            ),
        ).toBeNull();
        expect(
            deadlineOf(
                { status: "pending_payment", payment_due_at: null },
                NOW,
            ),
        ).toBeNull();
    });

    it("turns urgent within the reminder period and passed after the deadline", () => {
        expect(
            deadlineOf(
                {
                    status: "pending_payment",
                    payment_due_at: inHours(REMINDER_HOURS + 1),
                },
                NOW,
            ),
        ).toMatchObject({ urgent: false, passed: false });
        expect(
            deadlineOf(
                {
                    status: "pending_payment",
                    payment_due_at: inHours(REMINDER_HOURS),
                },
                NOW,
            ),
        ).toMatchObject({ urgent: true, passed: false });
        expect(
            deadlineOf(
                { status: "pending_payment", payment_due_at: inHours(-0.1) },
                NOW,
            ),
        ).toMatchObject({ urgent: true, passed: true });
    });
});

describe("formatLeft", () => {
    it("shows hours and minutes and never says zero while time is left", () => {
        expect(formatLeft(23 * 3_600_000 + 12 * 60_000)).toBe("23 год 12 хв");
        expect(formatLeft(2 * 3_600_000)).toBe("2 год");
        expect(formatLeft(45 * 60_000)).toBe("45 хв");
        expect(formatLeft(5_000)).toBe("1 хв");
    });
});
