import { http } from './http';
import type { FollowState, Post, PostComment, PostMaker, PostPayload } from '@/types/community';
import type { SimplePage } from '@/types/review';

export const communityApi = {
    async feed(params: { page?: number; feed?: 'following'; maker?: string; per_page?: number } = {}): Promise<SimplePage<Post>> {
        const { data } = await http.get<SimplePage<Post>>('/posts', { params });
        return data;
    },
    post: (uuid: string) => http.get<{ data: Post }>(`/posts/${uuid}`).then((r) => r.data.data),
    like: (uuid: string) => http.put<{ data: { liked: boolean; likes_count: number } }>(`/posts/${uuid}/like`).then((r) => r.data.data),
    unlike: (uuid: string) => http.delete<{ data: { liked: boolean; likes_count: number } }>(`/posts/${uuid}/like`).then((r) => r.data.data),
    async comments(uuid: string, page = 1): Promise<SimplePage<PostComment>> {
        const { data } = await http.get<SimplePage<PostComment>>(`/posts/${uuid}/comments`, { params: { page } });
        return data;
    },
    comment: (uuid: string, body: string) => http.post<{ data: PostComment }>(`/posts/${uuid}/comments`, { body }).then((r) => r.data.data),
    deleteComment: (uuid: string) => http.delete(`/comments/${uuid}`),

    followState: (slug: string) => http.get<{ data: FollowState }>(`/makers/${slug}/follow`).then((r) => r.data.data),
    follow: (slug: string) => http.put<{ data: FollowState }>(`/makers/${slug}/follow`).then((r) => r.data.data),
    unfollow: (slug: string) => http.delete<{ data: FollowState }>(`/makers/${slug}/follow`).then((r) => r.data.data),
    following: () => http.get<{ data: PostMaker[] }>('/me/following').then((r) => r.data.data),

    // Maker
    async myPosts(page = 1): Promise<SimplePage<Post> & { meta: { followers_count: number; max_images: number } }> {
        const { data } = await http.get('/me/posts', { params: { page } });
        return data;
    },
    create(payload: PostPayload & { body: string }, images: File[]): Promise<Post> {
        const form = new FormData();
        form.append('body', payload.body);
        if (payload.link_url) form.append('link_url', payload.link_url);
        if (payload.product_uuid) form.append('product_uuid', payload.product_uuid);
        images.forEach((file) => form.append('images[]', file));
        return http.post<{ data: Post }>('/me/posts', form).then((r) => r.data.data);
    },
    update: (uuid: string, payload: PostPayload) => http.put<{ data: Post }>(`/me/posts/${uuid}`, payload).then((r) => r.data.data),
    remove: (uuid: string) => http.delete(`/me/posts/${uuid}`),
    addImage(uuid: string, file: File): Promise<Post> {
        const form = new FormData();
        form.append('image', file);
        return http.post<{ data: Post }>(`/me/posts/${uuid}/images`, form).then((r) => r.data.data);
    },
    removeImage: (uuid: string, image: string) => http.delete<{ data: Post }>(`/me/posts/${uuid}/images/${image}`).then((r) => r.data.data),

    // Administration
    async adminPosts(params: { page?: number; status?: string } = {}): Promise<SimplePage<Post>> {
        const { data } = await http.get<SimplePage<Post>>('/admin/community/posts', { params: { page: params.page, status: params.status || undefined } });
        return data;
    },
    async adminComments(params: { page?: number; status?: string } = {}): Promise<SimplePage<PostComment>> {
        const { data } = await http.get<SimplePage<PostComment>>('/admin/community/comments', { params: { page: params.page, status: params.status || undefined } });
        return data;
    },
    hidePost: (uuid: string, reason: string) => http.post<{ data: Post }>(`/admin/community/posts/${uuid}/hide`, { reason }).then((r) => r.data.data),
    restorePost: (uuid: string) => http.post<{ data: Post }>(`/admin/community/posts/${uuid}/restore`).then((r) => r.data.data),
    hideComment: (uuid: string, reason: string) => http.post<{ data: PostComment }>(`/admin/community/comments/${uuid}/hide`, { reason }).then((r) => r.data.data),
    restoreComment: (uuid: string) => http.post<{ data: PostComment }>(`/admin/community/comments/${uuid}/restore`).then((r) => r.data.data),
};
