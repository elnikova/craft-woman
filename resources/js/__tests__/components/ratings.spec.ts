import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import { defineComponent, ref } from "vue";
import RatingBadge from "@/components/reviews/RatingBadge.vue";
import RatingStars from "@/components/reviews/RatingStars.vue";
import StarInput from "@/components/reviews/StarInput.vue";

describe("RatingStars", () => {
    it("reads as a single image with the rating", () => {
        const w = mount(RatingStars, { props: { value: 4.3 } });

        expect(w.attributes("role")).toBe("img");
        expect(w.attributes("aria-label")).toBe("Оцінка 4,3 з 5");
        expect(w.findAll("svg")).toHaveLength(5);
    });

    it("fills stars partly", () => {
        const offsets = mount(RatingStars, { props: { value: 4.3 } })
            .findAll("stop")
            .filter((_, i) => i % 2 === 0)
            .map((s) => parseFloat(s.attributes("offset")!));

        // four full stars, then 30 %
        expect(offsets.slice(0, 4)).toEqual([100, 100, 100, 100]);
        expect(offsets[4]).toBeCloseTo(30, 5);
    });
});

describe("RatingBadge", () => {
    it("shows the average and the count", () => {
        const w = mount(RatingBadge, {
            props: { rating: { average: 4.5, count: 2 } },
        });
        expect(w.text()).toMatch(/4,5\s*·\s*2 відгуки/);
        expect(w.attributes("aria-label")).toBe("Оцінка 4,5 з 5, 2 відгуки");
    });

    it("stays hidden until the first review", () => {
        expect(
            mount(RatingBadge, {
                props: { rating: { average: null, count: 0 } },
            }).html(),
        ).not.toContain("svg");
    });
});

describe("StarInput", () => {
    it("is a group of five labelled radios bound to v-model", async () => {
        const Host = defineComponent({
            components: { StarInput },
            setup: () => ({ value: ref(0) }),
            template: '<StarInput v-model="value" legend="Ваша оцінка" />',
        });
        const w = mount(Host);

        expect(w.find("legend").text()).toBe("Ваша оцінка");
        const radios = w.findAll('input[type="radio"]');
        expect(radios).toHaveLength(5);
        expect(w.findAll("label")[3]!.text()).toContain("4 з 5");

        await radios[3]!.setValue();
        expect((w.vm as unknown as { value: number }).value).toBe(4);
        expect(w.text()).toContain("Добре");
    });

    it("shows an error", () => {
        expect(
            mount(StarInput, {
                props: {
                    modelValue: 0,
                    legend: "Оцінка",
                    error: "Оберіть оцінку",
                },
            }).text(),
        ).toContain("Оберіть оцінку");
    });
});
