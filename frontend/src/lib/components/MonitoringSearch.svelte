<script lang="ts">
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { afterNavigate } from "$app/navigation";
    import { Command as CommandPrimitive } from "bits-ui";
    import * as Command from "#lib/components/ui/command/index.ts";
    import { Input } from "#lib/components/ui/input/index.ts";
    import Button from "#lib/components/Button.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import { requestFirstPartyApi } from "#lib/api/client.ts";
    import { appRoutes } from "#lib/routes.ts";
    import { page } from "$app/state";
    import { translate } from "#lib/i18n/localize.ts";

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
    const text = (value: string): string => translate(value, page.data.locale, page.data.messages);
    const navigation = [
        { label: "Dashboard", href: appRoutes.dashboard }, { label: "Notifications", href: appRoutes.notifications },
        { label: "Monitorings", href: appRoutes.monitorings }, { label: "Monitoring groups", href: appRoutes.monitoringGroups },
        { label: "Status pages", href: appRoutes.statusPages }, { label: "Incidents", href: appRoutes.incidents },
        { label: "Maintenance", href: appRoutes.maintenance }, { label: "Teams", href: appRoutes.teams }, { label: "Profile", href: appRoutes.profile },
    ];
    const adminNavigation = [
        { label: "Dashboard", href: appRoutes.adminDashboard }, { label: "Users", href: appRoutes.adminUsers },
        { label: "Packages", href: appRoutes.adminPackages }, { label: "Server instances", href: appRoutes.adminInstances },
        { label: "API access", href: appRoutes.adminApi }, { label: "Activity logs", href: appRoutes.adminActivityLogs },
    ];
    let recent = $state<string[]>([]);
    let actionMessage = $state("");
    let actionPending = $state(false);

    type ContextAction = "pause" | "resume" | "acknowledge";
    let pendingAction = $state<ContextAction | null>(null);
    const actionLabel = (action: ContextAction): string => action === "pause" ? text("Pause monitoring") : action === "resume" ? text("Resume monitoring") : text("Acknowledge incident");

    // Destructive page actions ask for confirmation inside the palette, not with a native dialog.
    function runContextAction(action: ContextAction): void {
        if (!actionPending) pendingAction = action;
    }

    async function confirmContextAction(action: ContextAction): Promise<void> {
        pendingAction = null;
        if (actionPending) return;
        const path = page.url.pathname;
        const monitoringId = path.match(/^\/monitorings\/([^/]+)$/)?.[1];
        const incidentId = path.match(/^\/incidents\/([^/]+)$/)?.[1];
        actionPending = true;
        actionMessage = "";
        try {
            if (monitoringId && action !== "acknowledge") {
                await requestFirstPartyApi("/api/monitorings/bulk", { method: "POST", body: JSON.stringify({ monitoring_ids: [decodeURIComponent(monitoringId)], action }) });
            } else if (incidentId && action === "acknowledge") {
                await requestFirstPartyApi(`/api/incidents/${encodeURIComponent(decodeURIComponent(incidentId))}/acknowledge`, { method: "POST" });
            }
            actionMessage = text("Action completed.");
            close();
        } catch {
            actionMessage = text("The action could not be completed.");
        } finally {
            actionPending = false;
        }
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
        pendingAction = null;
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
                {#if pendingAction}
                    <div class="mt-3 grid gap-3 rounded-lg border border-wg-border p-4" role="alertdialog" aria-labelledby="palette-confirm-text">
                        <p id="palette-confirm-text" class="m-0 text-sm font-semibold">{text("Confirm action for current page?").replace(":action", actionLabel(pendingAction))}</p>
                        <div class="flex justify-end gap-2">
                            <Button type="button" variant="secondary" onclick={() => (pendingAction = null)}>{text("Cancel")}</Button>
                            <Button type="button" onclick={() => void confirmContextAction(pendingAction!)}>{text("Confirm")}</Button>
                        </div>
                    </div>
                {:else if search.trim().length === 0}
                    {#if page.url.pathname.match(/^\/monitorings\/[^/]+$/)}
                        <Command.Group heading={text("Current page actions")} class="mt-3 rounded-lg border border-wg-border">
                            <Command.Item value="pause monitoring" class="min-h-11 px-3 py-2" disabled={actionPending} onSelect={() => runContextAction("pause")}>{text("Pause monitoring")}</Command.Item>
                            <Command.Item value="resume monitoring" class="min-h-11 px-3 py-2" disabled={actionPending} onSelect={() => runContextAction("resume")}>{text("Resume monitoring")}</Command.Item>
                        </Command.Group>
                    {:else if page.url.pathname.match(/^\/incidents\/[^/]+$/)}
                        <Command.Group heading={text("Current page actions")} class="mt-3 rounded-lg border border-wg-border">
                            <Command.Item value="acknowledge incident" class="min-h-11 px-3 py-2" disabled={actionPending} onSelect={() => runContextAction("acknowledge")}>{text("Acknowledge incident")}</Command.Item>
                        </Command.Group>
                    {/if}
                    <Command.Group heading={text("Navigate")} class="mt-3 rounded-lg border border-wg-border">
                        {#each [...navigation, ...(isAdmin ? adminNavigation : [])] as item (item.href)}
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
