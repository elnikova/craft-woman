import { fileURLToPath, URL } from "node:url";
import vue from "@vitejs/plugin-vue";
import { defineConfig } from "vitest/config";

// Frontend unit and component tests (`npm test`). The Laravel and Tailwind plugins aren't needed here.
export default defineConfig({
    plugins: [vue()],
    resolve: {
        alias: {
            "@": fileURLToPath(new URL("./resources/js", import.meta.url)),
        },
    },
    test: {
        environment: "jsdom",
        include: ["resources/js/**/*.spec.ts"],
        setupFiles: ["resources/js/__tests__/setup.ts"],
        restoreMocks: true,
        // One jsdom per worker instead of one per file (files stay isolated): noticeably faster
        pool: "vmThreads",
        // Intl output (dates, prices) must not depend on the machine running the tests
        env: { TZ: "UTC" },
    },
});
