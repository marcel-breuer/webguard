import { expect, test } from "@playwright/test";

const routes = ["/login", "/", "/monitorings", "/incidents", "/status-pages", "/maintenance", "/teams", "/profile", "/admin", `/status/${process.env.A11Y_STATUS_PAGE_ID ?? "1Z5N33RTB97XBM269Z7XY3YFSZ"}`];
const email = process.env.A11Y_EMAIL;
const password = process.env.A11Y_PASSWORD;
if (!email || !password) throw new Error("Set A11Y_EMAIL and A11Y_PASSWORD to a seeded account before running the reflow suite.");
// WCAG 1.4.12 text spacing overrides
const textSpacing = "*{line-height:1.5!important;letter-spacing:0.12em!important;word-spacing:0.16em!important}p{margin-bottom:2em!important}";

for (const path of routes) {
    test(`${path} reflows at 320px and survives text spacing overrides`, async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 640 });
        if (path !== "/login" && !path.startsWith("/status/")) {
            await page.goto("/login");
            await page.getByLabel("Email").fill(email);
            await page.locator('input[name="password"]').fill(password);
            await page.getByRole("button", { name: "Sign in" }).last().click();
            await page.waitForURL((url) => !url.pathname.startsWith("/login"));
        }
        await page.goto(path);
        await page.waitForLoadState("networkidle");
        const overflow = () => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(await overflow(), "horizontal scrolling at 320px").toBeLessThanOrEqual(1);
        await page.addStyleTag({ content: textSpacing });
        expect(await overflow(), "horizontal scrolling with text spacing overrides").toBeLessThanOrEqual(1);
        const clipped = await page.evaluate(() => [...document.querySelectorAll<HTMLElement>("main *, main")]
            .filter((node) => node.children.length === 0 && node.textContent?.trim() && /hidden|clip/.test(getComputedStyle(node).overflowY) && !getComputedStyle(node).textOverflow.includes("ellipsis") && node.clientWidth > 1 && node.clientHeight > 1 && node.scrollHeight > node.clientHeight + 2)
            .map((node) => node.tagName.toLowerCase() + "." + node.className.toString().slice(0, 60)));
        expect(clipped, "text clipped by text spacing overrides").toEqual([]);
    });
}
