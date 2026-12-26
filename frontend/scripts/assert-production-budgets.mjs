import { readFile, stat } from "node:fs/promises";
import { resolve } from "node:path";

const maximumJavaScriptAssetBytes = 200 * 1024;
const maximumRouteJavaScriptBytes = 700 * 1024;
const clientDirectory = resolve("build/client");
const serverManifestPath = resolve("build/server/manifest.js");
const clientManifestPath = resolve(".svelte-kit/output/client/.vite/manifest.json");

const [{ manifest }, clientManifestText] = await Promise.all([
    import(serverManifestPath),
    readFile(clientManifestPath, "utf8"),
]);
const clientManifest = JSON.parse(clientManifestText);
const clientEntries = Object.entries(clientManifest);

if (!manifest?.client?.start || !manifest.client.app || !Array.isArray(manifest.nodes) || !Array.isArray(manifest.routes)) {
    throw new Error("SvelteKit production manifests are missing route or client entry data.");
}

const routes = manifest.routes.filter((route) => route.page);

if (routes.length === 0) {
    throw new Error("SvelteKit production manifest contains no page routes.");
}

const sizes = new Map();

async function sizeOf(file) {
    if (!sizes.has(file)) {
        sizes.set(file, (await stat(resolve(clientDirectory, file))).size);
    }

    return sizes.get(file);
}

async function staticJavaScriptFiles(entryKeys) {
    const visited = new Set();
    const files = new Set();
    const pending = [...entryKeys];

    while (pending.length > 0) {
        const key = pending.pop();

        if (visited.has(key)) {
            continue;
        }

        visited.add(key);
        const entry = clientManifest[key];

        if (!entry?.file) {
            throw new Error(`SvelteKit production manifest references missing client entry ${key}.`);
        }

        if (entry.file.endsWith(".js")) {
            files.add(entry.file);
            await sizeOf(entry.file);
        }
        pending.push(...(entry.imports ?? []));
    }

    return [...files];
}

function clientEntryForFile(file) {
    const match = clientEntries.find(([, entry]) => entry.file === file);

    if (!match) {
        throw new Error(`SvelteKit production manifest references missing client entry ${file}.`);
    }

    return match[0];
}

const clientEntryKeys = [clientEntryForFile(manifest.client.start), clientEntryForFile(manifest.client.app)];
const clientEntryFiles = await staticJavaScriptFiles(clientEntryKeys);
const routeSizes = await Promise.all(
    routes.map(async (route) => {
        // A route that resets its layout leaves holes in this list.
        const nodeIndexes = [...route.page.layouts, route.page.leaf].filter((index) => index !== undefined);
        const nodeImports = [];

        for (const index of nodeIndexes) {
            const node = await manifest.nodes[index]();

            if (!Array.isArray(node.imports) || node.imports.length === 0) {
                throw new Error(`SvelteKit production manifest is missing JavaScript imports for ${route.id}.`);
            }

            nodeImports.push(...node.imports);
        }

        const files = new Set([...clientEntryFiles, ...nodeImports.filter((file) => file.endsWith(".js"))]);
        const bytes = (await Promise.all([...files].map(sizeOf))).reduce((total, size) => total + size, 0);

        return {
            id: route.id.replace(/\/\([^/]+\)/g, ""),
            bytes,
        };
    }),
);

const allJavaScriptFiles = clientEntries.map(([, entry]) => entry.file).filter((file) => file.endsWith(".js"));
const oversizedAssets = [];

for (const file of new Set(allJavaScriptFiles)) {
    const bytes = await sizeOf(file);

    if (bytes > maximumJavaScriptAssetBytes) {
        oversizedAssets.push([file, bytes]);
    }
}

const oversizedRoutes = routeSizes.filter(({ bytes }) => bytes > maximumRouteJavaScriptBytes);
const largestRoute = routeSizes.reduce((largest, route) => (route.bytes > largest.bytes ? route : largest));

console.log(`Largest SvelteKit route: ${largestRoute.id} (${largestRoute.bytes} bytes).`);

if (oversizedAssets.length > 0 || oversizedRoutes.length > 0) {
    const violations = oversizedAssets.map(([file, bytes]) => `${file}: ${bytes} bytes`);
    violations.push(...oversizedRoutes.map(({ id, bytes }) => `${id}: ${bytes} bytes`));

    throw new Error(`SvelteKit production budget exceeded:\n${violations.join("\n")}`);
}

console.log(`SvelteKit production budgets passed: ${new Set(allJavaScriptFiles).size} JavaScript assets checked.`);
