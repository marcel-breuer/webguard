import { defineConfig } from "@playwright/test";

export default defineConfig({
    testDir: "./tests/keyboard",
    workers: 1,
    retries: 0,
    reporter: "list",
    use: {
        baseURL: process.env.A11Y_BASE_URL ?? "http://127.0.0.1:3000",
        browserName: "chromium",
    },
});
