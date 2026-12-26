import { describe, expect, it } from "vitest";
import { toApiError } from "@/api/http";
import { apiError } from "../helpers";

describe("toApiError", () => {
    it("collects the first message of every invalid field", () => {
        const e = apiError(422, {
            message: "Перевірте поля.",
            errors: {
                email: ["Невірна пошта", "ще одна"],
                password: ["Закороткий"],
            },
        });
        expect(toApiError(e)).toEqual({
            status: 422,
            message: "Перевірте поля.",
            fields: { email: "Невірна пошта", password: "Закороткий" },
        });
    });

    it("passes domain and rate-limit messages through", () => {
        expect(
            toApiError(apiError(409, { message: "Місць немає." })).message,
        ).toBe("Місць немає.");
        expect(
            toApiError(apiError(429, { message: "Забагато спроб входу." }))
                .status,
        ).toBe(429);
    });

    it("never shows server error details", () => {
        expect(
            toApiError(
                apiError(500, { message: "SQLSTATE[42P01] relation missing" }),
            ).message,
        ).toBe("На сервері сталася помилка. Спробуйте трохи пізніше.");
    });

    it("explains a missing connection and unknown errors", () => {
        expect(toApiError(apiError(null)).message).toBe(
            "Немає з’єднання із сервером. Перевірте інтернет і спробуйте ще раз.",
        );
        expect(toApiError(new Error("boom"))).toEqual({
            status: null,
            message: "Щось пішло не так. Спробуйте ще раз.",
            fields: {},
        });
    });
});
