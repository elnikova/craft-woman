import { mount } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import PostCard from "@/components/community/PostCard.vue";
import { communityApi } from "@/api/community";
import type { Post } from "@/types/community";
import { flush, makeRouter, signIn } from "../helpers";

vi.mock("@/api/community", () => ({
    communityApi: { like: vi.fn(), unlike: vi.fn() },
}));
const api = vi.mocked(communityApi);

function post(over: Partial<Post> = {}): Post {
    return {
        uuid: "p1",
        body: "Нова серія мисок",
        link_url: null,
        images: [],
        product: null,
        product_uuid: null,
        maker: {
            uuid: "m1",
            display_name: "Глиняна хата",
            slug: "hlyniana-khata",
            avatar_url: null,
            city: null,
        },
        likes_count: 4,
        comments_count: 2,
        liked: false,
        is_mine: false,
        created_at: new Date().toISOString(),
        edited_at: null,
        hidden: null,
        ...over,
    };
}

async function mountCard(props: Record<string, unknown> = {}) {
    const router = makeRouter("/community");
    await router.isReady();
    const wrapper = mount(PostCard, {
        props: { post: post(), ...props },
        global: { plugins: [router] },
    });
    const like = () => wrapper.find("footer button");

    return { wrapper, router, like };
}

describe("PostCard", () => {
    beforeEach(() => {
        api.like.mockResolvedValue({ liked: true, likes_count: 5 });
    });

    it("shows the counters and links to the comments", async () => {
        const { wrapper, like } = await mountCard();

        expect(like().text()).toBe("4 вподобання");
        expect(like().attributes("aria-pressed")).toBe("false");
        const comments = wrapper
            .findAll("footer a")
            .find((a) => a.attributes("href")!.endsWith("/p1#comments"));
        expect(comments?.text()).toContain("2 коментарі");
    });

    it("cuts long posts in the feed only", async () => {
        const body = "а".repeat(500);
        const feed = (await mountCard({ post: post({ body }) })).wrapper;
        expect(feed.text()).toContain("Читати далі");

        const full = (await mountCard({ post: post({ body }), full: true }))
            .wrapper;
        expect(full.text()).not.toContain("Читати далі");
    });

    it("likes at once and takes the count from the server", async () => {
        signIn();
        let resolve!: (v: { liked: boolean; likes_count: number }) => void;
        api.like.mockReturnValueOnce(new Promise((r) => (resolve = r)));
        const { like } = await mountCard();

        await like().trigger("click");
        expect(like().attributes("aria-pressed")).toBe("true");
        expect(like().text()).toBe("5 вподобань");

        resolve({ liked: true, likes_count: 9 }); // someone else liked it meanwhile
        await flush();
        expect(like().text()).toBe("9 вподобань");
    });

    it("rolls back when the like fails", async () => {
        signIn();
        api.like.mockRejectedValueOnce(new Error("429"));
        const { like } = await mountCard();

        await like().trigger("click");
        await flush();
        expect(like().attributes("aria-pressed")).toBe("false");
        expect(like().text()).toBe("4 вподобання");
    });

    it("sends guests to sign in instead of liking", async () => {
        const { like, router } = await mountCard();
        await like().trigger("click");
        await flush();

        expect(api.like).not.toHaveBeenCalled();
        expect(router.currentRoute.value).toMatchObject({
            name: "login",
            query: { redirect: "/community" },
        });
    });
});
