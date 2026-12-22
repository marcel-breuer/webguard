import AxeBuilder from "@axe-core/playwright";
import { expect, test } from "@playwright/test";
import { readFile, writeFile } from "node:fs/promises";

const routes = [
    "/login", "/login?mode=register", "/", "/monitorings", "/monitorings/create",
    "/incidents", "/status-pages", "/maintenance", "/teams", "/profile",
    "/admin", "/status/1Z5N33RTB97XBM269Z7XY3YFSZ",
];
const publicRoutes = new Set(["/login", "/login?mode=register", routes.at(-1)!]);
const viewports = [{ width: 1280, height: 900 }, { width: 390, height: 844 }];
const themes = ["light", "dark"] as const;
const tags = ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"];
const baseline = JSON.parse(await readFile(new URL("./baseline.json", import.meta.url), "utf8")) as string[];
const updateBaseline = process.env.A11Y_UPDATE_BASELINE === "1";
const observed = new Set<string>();
const email = process.env.A11Y_EMAIL;
const password = process.env.A11Y_PASSWORD;
if (!email || !password) throw new Error("Set A11Y_EMAIL and A11Y_PASSWORD to a seeded account before running the authenticated route suite.");

for (const path of routes) {
    for (const viewport of viewports) {
        for (const theme of themes) {
            test(`${path} ${viewport.width}px ${theme}`, async ({ page }) => {
                await page.setViewportSize(viewport);
                await page.emulateMedia({ colorScheme: theme });
                if (!publicRoutes.has(path)) {
                    await page.goto("/login");
                    await page.getByLabel("Email").fill(email);
                    await page.locator('input[name="password"]').fill(password);
                    await page.getByRole("button", { name: "Sign in" }).last().click();
                    await page.waitForURL((url) => !url.pathname.startsWith("/login"));
                }
                await page.goto(path);
                await page.addStyleTag({ content: "*,*::before,*::after{transition:none!important;animation:none!important}" });
                const results = await new AxeBuilder({ page }).withTags(tags).analyze();
                const current = results.violations.map((violation) => `${path}|${viewport.width}|${theme}|${violation.id}`);
                const added = current.filter((key) => !baseline.includes(key));
                current.forEach((key) => observed.add(key));
                if (updateBaseline) return;
                expect(added, `New axe violations: ${added.join(", ")}`).toEqual([]);
            });
        }
    }
}

test.afterAll(async () => {
    if (updateBaseline) await writeFile(new URL("./baseline.json", import.meta.url), `${JSON.stringify([...observed].sort(), null, 4)}\n`);
});
