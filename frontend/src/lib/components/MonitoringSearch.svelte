<script lang="ts">
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { afterNavigate } from "$app/navigation";
    import { Command as CommandPrimitive } from "bits-ui";
    import * as Command from "#lib/components/ui/command/index.ts";
    import { Input } from "#lib/components/ui/input/index.ts";
    import Dialog from "#lib/components/Dialog.svelte";
    import { requestFirstPartyApi } from "#lib/api/client.ts";
    import { appRoutes } from "#lib/routes.ts";

    interface MonitoringSearchResult {
        id: string;
        name: string;
        target: string;
    }

    let { open = $bindable(false), isAdmin = false, canCreateMonitoring = false, canManageMaintenance = false }: { open?: boolean; isAdmin?: boolean; canCreateMonitoring?: boolean; canManageMaintenance?: boolean } = $props();
    let search = $state("");
    let results = $state<MonitoringSearchResult[]>([]);
    let loading = $state(false);
    let failed = $state(false);
    const navigation = [
        { label: "Dashboard", href: "/dashboard" }, { label: "Notifications", href: "/notifications" },
        { label: "Monitorings", href: "/monitorings" }, { label: "Monitoring groups", href: "/monitoring-groups" },
        { label: "Status pages", href: "/status-pages" }, { label: "Incidents", href: "/incidents/analytics" },
        { label: "Maintenance", href: "/maintenance" }, { label: "Teams", href: "/teams" }, { label: "Profile", href: "/profile" },
    ];
    const adminNavigation = ["/admin", "/admin/users", "/admin/packages", "/admin/server-instances", "/admin/api", "/admin/activity-logs"];
    let recent = $state<string[]>([]);

    function text(value: string): string {
        if (document.documentElement.lang !== "de") return value;
        return ({ "Search monitorings": "Monitorings suchen", "Find a monitoring by name or target URL": "Monitoring nach Name oder Zieladresse suchen", "Type at least two characters": "Gib mindestens zwei Zeichen ein", "Searching monitorings…": "Monitorings werden gesucht …", "Search could not be loaded. Try again.": "Suche fehlgeschlagen. Bitte erneut versuchen.", "No matching monitorings": "Keine passenden Monitorings", Navigate: "Navigation", Actions: "Aktionen", Recent: "Zuletzt verwendet", "Create monitoring": "Monitoring erstellen", "Schedule maintenance": "Wartung planen" } as Record<string, string>)[value] ?? value;
    }

    function remember(href: string): void {
        recent = [href, ...recent.filter((item) => item !== href)].slice(0, 5);
        sessionStorage.setItem("webguard.command-recent", JSON.stringify(recent));
        close();
    }

    $effect(() => {
        if (open) recent = (JSON.parse(sessionStorage.getItem("webguard.command-recent") ?? "[]") as string[]).slice(0, 5);
    });

    function close(): void {
        open = false;
        search = "";
        results = [];
    }

    afterNavigate(close);

    function handleShortcut(event: KeyboardEvent): void {
        if (event.metaKey && !event.ctrlKey && !event.altKey && !event.shiftKey
            && !event.repeat && !event.isComposing && event.code === "KeyK") {
            event.preventDefault();
            if (!open) open = true;
            else document.getElementById("monitoring-search-input")?.focus();
        }
    }

    $effect(() => {
        const query = search.trim();
        results = [];
        failed = false;
        loading = open && query.length >= 2;
        if (!open || query.length < 2) return;

        const controller = new AbortController();
        const timer = setTimeout(() => {
            void requestFirstPartyApi<MonitoringSearchResult[]>(
                `/api/monitorings/search?${new URLSearchParams({ search: query })}`,
                { signal: controller.signal },
            ).then((payload) => {
                if (!controller.signal.aborted) results = payload.data;
            }).catch(() => {
                if (!controller.signal.aborted) failed = true;
            }).finally(() => {
                if (!controller.signal.aborted) loading = false;
            });
        }, 200);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    });

</script>

<svelte:window onkeydown={handleShortcut} />

<Dialog bind:open title={text("Search monitorings")} description={text("Find a monitoring by name or target URL")} initialFocus="#monitoring-search-input" layer="overlay" onclose={close}>
    <Command.Root shouldFilter={false} loop class="bg-transparent p-0">
        <CommandPrimitive.Input id="monitoring-search-input" value={search}>
            {#snippet child({ props })}
                <Input {...props} aria-label={text("Search monitorings")} aria-keyshortcuts="Meta+K" bind:value={search} type="search" maxlength={120} placeholder={text("Search monitorings")} class="min-h-12 px-4 text-base" />
            {/snippet}
        </CommandPrimitive.Input>
        <Alert variant="inline" role="status" aria-live="polite" class="mt-3 text-sm text-wg-text-muted">
            {#if search.trim().length < 2}{text("Type at least two characters")}
            {:else if loading}{text("Searching monitorings…")}
            {:else if failed}{text("Search could not be loaded. Try again.")}
            {:else if results.length === 0}{text("No matching monitorings")}
            {:else}Up to 10 results · Use arrow keys and Enter to open{/if}
        </Alert>
        <Command.List id="monitoring-search-results" aria-label="Command palette results" aria-busy={loading} class="max-h-[50dvh] overflow-y-auto">
            <CommandPrimitive.Viewport>
                {#if search.trim().length === 0}
                    <Command.Group heading={text("Navigate")} class="mt-3 rounded-lg border border-wg-border">
                        {#each [...navigation, ...(isAdmin ? adminNavigation.map((href) => ({ label: href.split("/").at(-1)?.replaceAll("-", " ") ?? href, href })) : [])] as item (item.href)}
                            <Command.LinkItem value={`${item.label} ${item.href}`} href={item.href} class="min-h-10 px-3 py-2" onSelect={() => remember(item.href)}>{text(item.label)}</Command.LinkItem>
                        {/each}
                    </Command.Group>
                    {#if canCreateMonitoring || canManageMaintenance}<Command.Group heading={text("Actions")} class="mt-3 rounded-lg border border-wg-border">
                        {#if canCreateMonitoring}<Command.LinkItem value="create monitoring" href={appRoutes.monitorings} class="min-h-10 px-3 py-2" onSelect={() => remember(appRoutes.monitorings)}>{text("Create monitoring")}</Command.LinkItem>{/if}
                        {#if canManageMaintenance}<Command.LinkItem value="schedule maintenance" href={appRoutes.maintenance} class="min-h-10 px-3 py-2" onSelect={() => remember(appRoutes.maintenance)}>{text("Schedule maintenance")}</Command.LinkItem>{/if}
                    </Command.Group>{/if}
                    {#if recent.length}<Command.Group heading={text("Recent")} class="mt-3 rounded-lg border border-wg-border">{#each recent as href (href)}<Command.LinkItem value={`recent ${href}`} href={href} class="min-h-10 px-3 py-2" onSelect={() => remember(href)}>{navigation.find((item) => item.href === href)?.label ?? href}</Command.LinkItem>{/each}</Command.Group>{/if}
                {/if}
                <Command.Group class="mt-3 rounded-lg border border-wg-border">
                    {#each results as result, index (result.id)}
                        <Command.LinkItem
                            id={`monitoring-search-result-${index}`}
                            value={result.id}
                            href={`${appRoutes.monitorings}/${encodeURIComponent(result.id)}`}
                            class="min-h-12 border-b border-wg-border px-4 py-3 no-underline last:border-b-0"
                            onSelect={() => remember(`${appRoutes.monitorings}/${encodeURIComponent(result.id)}`)}
                        >
                            <span class="block truncate text-sm font-semibold text-wg-text">{result.name}</span>
                            <span class="mt-1 block truncate text-sm text-wg-text-muted">{result.target}</span>
                        </Command.LinkItem>
                    {/each}
                </Command.Group>
            </CommandPrimitive.Viewport>
        </Command.List>
    </Command.Root>
</Dialog>
