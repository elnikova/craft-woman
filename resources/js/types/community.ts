import type { Currency } from './product';

export interface PostMaker {
    uuid: string;
    display_name: string;
    slug: string;
    avatar_url: string | null;
    city: string | null;
}

/** Mirrors CommunityPresenter::posts() */
export interface Post {
    uuid: string;
    body: string;
    link_url: string | null;
    images: { uuid: string; url: string; thumb_url?: string }[];
    product: {
        uuid: string;
        name: string;
        slug: string;
        image_url: string | null;
        price_amount_minor: number;
        currency: Currency;
    } | null;
    /** Only for the author: the referenced product even when it is off sale */
    product_uuid: string | null;
    maker: PostMaker | null;
    likes_count: number;
    comments_count: number;
    liked: boolean;
    is_mine: boolean;
    created_at: string;
    edited_at: string | null;
    hidden: { at: string; reason: string } | null;
}

export interface PostComment {
    uuid: string;
    body: string;
    author: { name: string; is_post_author: boolean };
    created_at: string;
    can_delete: boolean;
    hidden: { at: string; reason: string } | null;
    /** Moderation list only */
    post: { uuid: string; excerpt: string } | null;
}

export interface FollowState {
    followers_count: number;
    is_following: boolean;
    follow_enabled: boolean;
    is_own: boolean;
}

export interface PostPayload {
    body?: string;
    link_url?: string | null;
    product_uuid?: string | null;
}
