import { AxiosError, AxiosHeaders } from "axios";
import { createMemoryHistory, createRouter, type Router } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import type { User } from "@/types/user";

/** A router that knows the route names components link to; every page is an empty stub */
export function makeRouter(initial = "/"): Router {
    const stub = { template: "<div />" };
    const names = [
        "home",
        "login",
        "catalog",
        "courses",
        "workshops",
        "makers",
        "maker",
        "product",
        "course",
        "workshop",
        "community",
        "community-post",
        "account-notifications",
        "account-settings",
        "account-favorites",
        "account",
        "cart",
        "register",
        "course-lesson",
    ];
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: "/", name: "home", component: stub },
            ...names
                .filter((n) => n !== "home")
                .map((name) => ({
                    path: `/${name}/:slug?/:uuid?`,
                    name,
                    component: stub,
                })),
        ],
    });
    void router.push(initial);
    return router;
}

/** Sign a user in without the API */
export function signIn(overrides: Partial<User> = {}): User {
    const user = {
        uuid: "u-1",
        name: "Олена",
        email: "olena@example.com",
        role: "buyer",
        locale: "uk",
        email_verified: true,
        gender: null,
        maker_status: null,
        created_at: "2026-11-01T10:00:00Z",
        updated_at: "2026-11-01T10:00:00Z",
        ...overrides,
    } as User;
    useAuthStore().user = user;
    return user;
}

/** An axios error as the API would return it */
export function apiError(
    status: number | null,
    data: unknown = {},
): AxiosError {
    const response =
        status === null
            ? undefined
            : {
                  status,
                  data,
                  statusText: "",
                  headers: {},
                  config: { headers: new AxiosHeaders() },
              };
    return new AxiosError(
        "Request failed",
        "ERR",
        { headers: new AxiosHeaders() },
        null,
        response,
    );
}

/** Let pending promises (optimistic updates, API mocks) settle */
export const flush = () => new Promise((resolve) => setTimeout(resolve, 0));
