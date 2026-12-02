/** Mirrors Modules\Reviews\Domain\ReviewTargetType */
export type ReviewTargetType = 'product' | 'course' | 'workshop';

/** Denormalized rating on products, courses, workshops and makers */
export interface Rating {
    average: number | null;
    count: number;
}

/** Mirrors ReviewPresenter */
export interface Review {
    uuid: string;
    rating: number;
    body: string | null;
    author: { name: string };
    created_at: string;
    edited_at: string | null;
    reply: string | null;
    replied_at: string | null;
    is_mine: boolean;
    /** Only for the author and moderators */
    hidden: { at: string; reason: string } | null;
    /** In the maker's and the administrator's lists */
    target: { type: ReviewTargetType; uuid: string; name: string; slug: string; image_url: string | null } | null;
}

export interface ReviewSummary {
    average: number | null;
    count: number;
    /** stars → number of reviews, 5 to 1 */
    distribution: Record<string, number>;
}

export interface ReviewPage {
    data: Review[];
    meta: {
        current_page: number;
        last_page: number;
        total: number;
        summary: ReviewSummary;
        mine: Review | null;
        can_review: boolean;
    };
}

export interface SimplePage<T> {
    data: T[];
    meta: { current_page: number; last_page: number; total: number };
}
