import { readFile } from "node:fs/promises";

const css = await readFile(new URL("../src/app.css", import.meta.url), "utf8");
const root = css.match(/:root\s*\{([\s\S]*?)\n\}/)?.[1];
const dark = css.match(/:root\.dark\s*\{([\s\S]*?)\n\}/)?.[1];
if (!root || !dark) throw new Error("Could not find light and dark token blocks in app.css");

function tokens(block: string): Map<string, string> {
    return new Map([...block.matchAll(/(--wg-[\w-]+):\s*([^;]+);/g)].map(([, key, value]) => [key, value.trim()]));
}
const lightTokens = tokens(root);
const darkTokens = new Map([...lightTokens, ...tokens(dark)]);
function resolve(key: string, values: Map<string, string>, depth = 0): string {
    if (depth > 12) throw new Error(`Token cycle at ${key}`);
    const raw = values.get(key);
    if (!raw) throw new Error(`Missing token ${key}`);
    const ref = raw.match(/^var\((--wg-[\w-]+)\)$/);
    return ref ? resolve(ref[1], values, depth + 1) : raw;
}
function rgb(value: string): [number, number, number] {
    const hex = value.match(/^#([\da-f]{6})$/i)?.[1];
    if (!hex) throw new Error(`Unsupported color token: ${value}`);
    return [0, 2, 4].map((i) => Number.parseInt(hex.slice(i, i + 2), 16)) as [number, number, number];
}
function ratio(fg: string, bg: string): number {
    const lum = (value: string) => {
        const [r, g, b] = rgb(value).map((channel) => channel / 255).map((channel) => channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4);
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const [a, b] = [lum(fg), lum(bg)].sort((x, y) => y - x);
    return (a + 0.05) / (b + 0.05);
}
function composite(foreground: string, backdrop: string, opacity: number): string {
    return `#${rgb(foreground).map((channel, index) => Math.round(channel * opacity + rgb(backdrop)[index] * (1 - opacity)).toString(16).padStart(2, "0")).join("")}`;
}
const pairs = [
    ["Body text / canvas", "--wg-text", "--wg-canvas", 4.5],
    ["Muted text / surface", "--wg-text-muted", "--wg-surface", 4.5],
    ["Link / surface", "--wg-link", "--wg-surface", 4.5],
    ["Primary / button", "--wg-accent-contrast", "--wg-accent", 4.5],
    ["Healthy status", "--wg-status-up-foreground", "--wg-status-up", 4.5],
    ["Down status", "--wg-status-down-foreground", "--wg-status-down", 4.5],
    ["Degraded status", "--wg-status-degraded-foreground", "--wg-status-degraded", 4.5],
    ["Maintenance status", "--wg-status-maintenance-foreground", "--wg-status-maintenance", 4.5],
    ["Focus ring / canvas", "--wg-focus", "--wg-canvas", 3],
] as const;
let failed = false;
console.log("| Pair | Light | Dark | Minimum |\n| --- | ---: | ---: | ---: |");
for (const [label, fg, bg, minimum] of pairs) {
    const values = [lightTokens, darkTokens].map((theme) => ratio(resolve(fg, theme), resolve(bg, theme)));
    console.log(`| ${label} | ${values[0].toFixed(2)}:1 | ${values[1].toFixed(2)}:1 | ${minimum.toFixed(1)}:1 |`);
    if (values.some((value) => value < minimum)) failed = true;
}
for (const [label, theme, opacity] of [["Light glass / canvas", lightTokens, 0.56], ["Dark glass / canvas", darkTokens, 0.07]] as const) {
    const surface = composite(resolve("--wg-glass-solid", theme), resolve("--wg-canvas", theme), opacity);
    const value = ratio(resolve("--wg-text", theme), surface);
    console.log(`| ${label} | ${value.toFixed(2)}:1 | — | 4.5:1 |`);
    if (value < 4.5) failed = true;
}
if (failed) process.exitCode = 1;
