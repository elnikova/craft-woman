import { describe, expect, it } from "vitest";
import { applyLocale } from "@/i18n";
import {
    formatPrice,
    formatRating,
    inputToMinor,
    minorToInput,
    plural,
} from "@/utils/format";

// Intl puts narrow no-break spaces into numbers; compare with plain spaces
const plain = (s: string) => s.replace(/[  ]/g, " ");

describe("formatPrice", () => {
    it("drops zero cents and keeps real ones", () => {
        expect(plain(formatPrice(2800, "EUR"))).toBe("28 EUR");
        expect(plain(formatPrice(2850, "EUR"))).toBe("28,50 EUR");
    });

    it("follows the interface language", () => {
        applyLocale("en");
        expect(formatPrice(2850, "USD")).toBe("US$28.50");
    });
});

describe("plural", () => {
    it.each([
        [1, "1 товар"],
        [2, "2 товари"],
        [5, "5 товарів"],
        [11, "11 товарів"],
        [21, "21 товар"],
        [24, "24 товари"],
        [0, "0 товарів"],
    ])("uses the Ukrainian form for %i", (n, expected) => {
        expect(plural(n, "products")).toBe(expected);
    });

    it("has two forms in English", () => {
        applyLocale("en");
        expect([plural(1, "products"), plural(3, "products")]).toEqual([
            "1 product",
            "3 products",
        ]);
    });
});

describe("ratings and money inputs", () => {
    it("shows one decimal with the local separator", () => {
        expect(formatRating(4.25)).toBe("4,3");
        applyLocale("en");
        expect(formatRating(4)).toBe("4.0");
    });

    it("turns input strings into minor units without float errors", () => {
        expect(inputToMinor("28,5")).toBe(2850);
        expect(inputToMinor(" 0.07 ")).toBe(7);
        expect(inputToMinor("19.99")).toBe(1999);
        expect(inputToMinor("")).toBeNull();
        expect(inputToMinor("12.345")).toBeNaN();
        expect(inputToMinor("abc")).toBeNaN();
    });

    it("turns minor units back into input strings", () => {
        expect([
            minorToInput(2800),
            minorToInput(2850),
            minorToInput(null),
        ]).toEqual(["28", "28.50", ""]);
    });
});
