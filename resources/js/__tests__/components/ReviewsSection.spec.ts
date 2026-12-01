import { mount } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import ReviewsSection from "@/components/reviews/ReviewsSection.vue";
import { reviewsApi } from "@/api/reviews";
import type { Review, ReviewPage } from "@/types/review";
import { apiError, flush, makeRouter, signIn } from "../helpers";

vi.mock("@/api/reviews", () => ({
    reviewsApi: { forTarget: vi.fn(), save: vi.fn(), remove: vi.fn() },
}));
const api = vi.mocked(reviewsApi);

function review(over: Partial<Review> = {}): Review {
    return {
        uuid: "r1",
        rating: 5,
        body: "Чудова миска",
        author: { name: "Оксана" },
        created_at: "2026-11-20T10:00:00Z",
        edited_at: null,
        reply: null,
        replied_at: null,
        is_mine: false,
        hidden: null,
        target: null,
        ...over,
    };
}

function page(
    over: Partial<ReviewPage["meta"]> = {},
    data: Review[] = [review()],
): ReviewPage {
    return {
        data,
        meta: {
            current_page: 1,
            last_page: 1,
            total: data.length,
            summary: { average: 4.5, count: 2, distribution: { 5: 1, 4: 1 } },
            mine: null,
            can_review: false,
            ...over,
        },
    };
}

async function mountSection() {
    const router = makeRouter("/product/miska");
    await router.isReady();
    const wrapper = mount(ReviewsSection, {
        props: { type: "product", uuid: "p1" },
        global: { plugins: [router] },
    });
    await flush();

    return wrapper;
}

const button = (w: Awaited<ReturnType<typeof mountSection>>, text: string) =>
    w.findAll("button").find((b) => b.text() === text)!;

describe("ReviewsSection", () => {
    beforeEach(() => {
        api.forTarget.mockResolvedValue(page());
    });

    it("shows the summary and other people's reviews", async () => {
        const w = await mountSection();

        expect(api.forTarget).toHaveBeenCalledWith("product", "p1", 1);
        expect(w.text()).toContain("4,5");
        expect(w.text()).toContain("2 відгуки");
        expect(w.text()).toContain("Чудова миска");
        expect(w.text()).toContain("20 листопада 2026");
    });

    it("invites guests to sign in and come back to the reviews", async () => {
        const w = await mountSection();
        const link = w.findAll("a").find((a) => a.text() === "Увійдіть,")!;

        expect(link.attributes("href")).toBe(
            "/login?redirect=/product/miska%23reviews",
        );
    });

    it("asks for a rating before publishing", async () => {
        signIn();
        api.forTarget.mockResolvedValue(page({ can_review: true }));
        const w = await mountSection();

        await button(w, "Написати відгук").trigger("click");
        await w.find("form").trigger("submit");

        expect(w.text()).toContain("Оберіть оцінку від 1 до 5.");
        expect(api.save).not.toHaveBeenCalled();
    });

    it("publishes a review, reloads and tells the page", async () => {
        signIn();
        api.forTarget.mockResolvedValueOnce(page({ can_review: true }));
        api.forTarget.mockResolvedValueOnce(
            page({
                mine: review({
                    uuid: "r2",
                    rating: 4,
                    body: "Добре",
                    is_mine: true,
                }),
            }),
        );
        api.save.mockResolvedValue(review());
        const w = await mountSection();

        await button(w, "Написати відгук").trigger("click");
        await w.findAll('input[type="radio"]')[3]!.setValue();
        await w.find("textarea").setValue("  Добре  ");
        await w.find("form").trigger("submit");
        await flush();

        expect(api.save).toHaveBeenCalledWith("product", "p1", 4, "Добре");
        expect(w.emitted("changed")).toHaveLength(1);
        expect(w.find("form").exists()).toBe(false);
        expect(button(w, "Змінити").exists()).toBe(true);
    });

    it("keeps the form open and shows the server message when saving fails", async () => {
        signIn();
        api.forTarget.mockResolvedValue(page({ can_review: true }));
        api.save.mockRejectedValue(
            apiError(422, {
                message: "Відгук можна залишити лише після покупки.",
                errors: {},
            }),
        );
        const w = await mountSection();

        await button(w, "Написати відгук").trigger("click");
        await w.findAll('input[type="radio"]')[4]!.setValue();
        await w.find("form").trigger("submit");
        await flush();

        expect(w.find('form [role="alert"]').text()).toBe(
            "Відгук можна залишити лише після покупки.",
        );
        expect(w.emitted("changed")).toBeUndefined();
    });

    it("offers a retry when the list fails to load", async () => {
        api.forTarget.mockRejectedValueOnce(apiError(null));
        const w = await mountSection();
        expect(w.find('[role="alert"]').text()).toContain("Немає з’єднання");

        await w.find('[role="alert"] button').trigger("click");
        await flush();
        expect(w.text()).toContain("Чудова миска");
    });
});
