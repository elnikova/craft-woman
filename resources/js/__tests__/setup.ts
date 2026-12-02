import { config } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { afterEach, beforeEach } from "vitest";
import { applyLocale, i18n } from "@/i18n";

// Every component gets the real messages, so tests read the same texts users see
config.global.plugins = [i18n];

beforeEach(() => {
    setActivePinia(createPinia());
    applyLocale("uk");
});

afterEach(() => {
    document.body.innerHTML = "";
});
