import { expect, test } from "@playwright/test";

const email = process.env.A11Y_EMAIL;
const password = process.env.A11Y_PASSWORD;
if (!email || !password) throw new Error("Set A11Y_EMAIL and A11Y_PASSWORD to a seeded account before running the keyboard suite.");

test("login controls follow a usable tab order", async ({ page }) => {
    await page.goto("/login");
    await page.keyboard.press("Tab");
    await expect(page.getByRole("link", { name: /skip to main content/i })).toBeFocused();
    const email = page.getByLabel("Email");
    for (let step = 0; step < 10 && !(await email.evaluate((node) => node === document.activeElement)); step += 1) await page.keyboard.press("Tab");
    await expect(email).toBeFocused();
});

test("skip link focuses the main landmark", async ({ page }) => {
    await page.goto("/login");
    await page.keyboard.press("Tab");
    await page.keyboard.press("Enter");
    await expect(page.locator("main#main-content")).toBeFocused();
});

test("search dialog traps focus, closes with Escape, and restores its trigger", async ({ page }) => {
    await page.goto("/login");
    await page.getByLabel("Email").fill(email);
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole("button", { name: "Sign in" }).last().click();
    await page.waitForURL((url) => !url.pathname.startsWith("/login"));
    const trigger = page.getByRole("button", { name: "Search monitorings" }).first();
    await trigger.focus();
    await page.keyboard.press("Meta+k");
    await expect(page.getByRole("dialog")).toBeVisible();
    await expect(page.locator("#monitoring-search-input")).toBeFocused();
    await page.keyboard.press("Shift+Tab");
    await expect(page.getByRole("dialog").locator(":focus")).toHaveCount(1);
    await page.keyboard.press("Escape");
    await expect(page.getByRole("dialog")).toBeHidden();
    await expect(trigger).toBeFocused();
});

test("client navigation updates title and focuses the main landmark", async ({ page }) => {
    await page.goto("/login");
    await page.getByLabel("Email").fill(email);
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole("button", { name: "Sign in" }).last().click();
    await page.waitForURL((url) => !url.pathname.startsWith("/login"));
    await page.getByRole("link", { name: "Monitorings" }).click();
    await expect(page).toHaveURL(/\/monitorings$/);
    await expect(page).toHaveTitle(/Monitorings/);
    await expect(page.locator("main#main-content")).toBeFocused();
});
