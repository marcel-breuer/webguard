<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { page } from "$app/state";
    import { requestConfirmation } from "#lib/confirmation.ts";
    import * as Alert from "#lib/components/ui/alert/index.ts";
    import { formatNumber } from "#lib/i18n/format.ts";
    import { translate } from "#lib/i18n/localize.ts";
    import { goto, invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import type { StatusPage, StatusPageMonitoring, StatusPageMonitoringGroup } from "#lib/api/status-pages.ts";
    import Button from "#lib/components/Button.svelte";
    import * as DropdownMenu from "#lib/components/ui/dropdown-menu/index.ts";
    import { MoreHorizontal } from "@lucide/svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import StatusPageForm from "#lib/components/StatusPageForm.svelte";

    interface Props { data: { statusPages: { data: StatusPage[] }; options: { data: { monitorings: StatusPageMonitoring[]; monitoring_groups: StatusPageMonitoringGroup[] } } }; }
    let { data }: Props = $props();
    let createOpen = $state(false);
    let editOpen = $state(false);
    let editing = $state<StatusPage | null>(null);
    let error = $state("");
    let actionPending = $state(false);

    function text(value: string): string { return translate(value, page.data.locale, page.data.messages); }

    async function reload(): Promise<void> {
        createOpen = false;
        editOpen = false;
        editing = null;
        await invalidateAll();
    }

    async function edit(statusPage: StatusPage): Promise<void> {
        if (actionPending) {
            return;
        }

        actionPending = true;
        error = "";
        try {
            editing = (await requestFirstPartyApi<StatusPage>(`/api/status-pages/${statusPage.id}`)).data;
            editOpen = true;
        } catch (exception) { error = exception instanceof FirstPartyApiError ? exception.message : "The status page could not be loaded."; } finally { actionPending = false; }
    }

    async function remove(statusPage: StatusPage): Promise<void> {
        if (actionPending) {
            return;
        }

        if (!(await requestConfirmation({ title: "Delete status page?", description: "Delete status page :name? This action cannot be undone.", confirmLabel: "Delete", replacements: { name: statusPage.name } }))) return;

        actionPending = true;
        error = "";
        try {
            await requestFirstPartyApi(`/api/status-pages/${statusPage.id}`, { method: "DELETE" });
            await reload();
        } catch (exception) { error = exception instanceof FirstPartyApiError ? exception.message : "The status page could not be deleted."; } finally { actionPending = false; }
    }
</script>

<svelte:head><title>Status pages | WebGuard</title></svelte:head>

<PageContainer width="wide">
    <PageHeader title={text("Status pages")} description={text("Publish a clear, component-based status view for your customers.")}>
        {#snippet actions()}<Button class="min-h-9 w-full sm:w-auto" onclick={() => (createOpen = true)}>{text("Create status page")}</Button>{/snippet}
    </PageHeader>
    {#if error}<Alert.Root variant="destructive" class="mb-6 font-bold" role="alert" aria-live="assertive"><Alert.Description>{error}</Alert.Description></Alert.Root>{/if}
    {#if data.statusPages.data.length === 0}<EmptyState title={text("No status pages yet")} description={text("Create a status page to share service availability with subscribers.")} />{:else}<section class="overflow-visible rounded-xl border border-wg-border" aria-label={text("Status pages")}><div class="hidden grid-cols-[minmax(0,1.8fr)_7rem_8rem_10rem_2.25rem] gap-4 border-b border-wg-border px-4 py-3 text-xs text-wg-text-muted sm:grid"><span>{text("Status page")}</span><span>{text("Status")}</span><span class="text-right">{text("Components")}</span><span>{text("Public page")}</span><span></span></div>{#each data.statusPages.data as statusPage (statusPage.id)}<article class="grid gap-3 border-b border-wg-border px-4 py-4 last:border-b-0 sm:grid-cols-[minmax(0,1.8fr)_7rem_8rem_10rem_2.25rem] sm:items-center sm:gap-4"><div class="flex min-w-0 items-start justify-between gap-3 sm:contents"><div class="min-w-0"><a class="font-semibold text-wg-text underline-offset-4 hover:underline" href={`/status-pages/${statusPage.id}`}>{statusPage.name}</a><p class="mt-1 truncate text-sm text-wg-text-muted">{statusPage.description ?? text("No description provided.")}</p></div><DropdownMenu.Root><DropdownMenu.Trigger class="flex size-9 sm:order-last shrink-0 items-center justify-center rounded-lg border border-wg-border text-wg-text-muted hover:bg-wg-surface-muted focus-visible:ring-2 focus-visible:ring-wg-focus" aria-label={text("Status page actions")} title={text("Status page actions")}><MoreHorizontal class="size-4" aria-hidden="true" /></DropdownMenu.Trigger><DropdownMenu.Content variant="raised" class="w-48 p-1.5 text-wg-text" align="end" sideOffset={8} portalProps={{ to: "#localized-app" }}><DropdownMenu.Item class="cursor-pointer px-3 py-2" onSelect={() => void goto(`/status-pages/${statusPage.id}`)}>{text("Open")}</DropdownMenu.Item><DropdownMenu.Item class="cursor-pointer px-3 py-2" disabled={actionPending} onSelect={() => void edit(statusPage)}>{text("Edit")}</DropdownMenu.Item><DropdownMenu.Separator /><DropdownMenu.Item variant="destructive" class="cursor-pointer px-3 py-2" disabled={actionPending} onSelect={() => void remove(statusPage)}>{text("Delete")}</DropdownMenu.Item></DropdownMenu.Content></DropdownMenu.Root></div><div><StatusBadge tone={statusPage.publication.is_public ? "healthy" : "paused"} label={text(statusPage.publication.is_public ? "Public" : "Private")} /></div><p class="m-0 flex justify-between text-sm tabular-nums sm:justify-end"><span class="sm:hidden text-wg-text-muted">{text("Components")}</span>{formatNumber(statusPage.component_count)}</p><div class="text-sm">{#if statusPage.publication.is_public}<a class="text-wg-text-muted underline underline-offset-4" href={`/status/${statusPage.id}`} target="_blank" rel="noreferrer">{text("Open public page")}</a>{:else}<span class="text-wg-text-muted">—</span>{/if}</div></article>{/each}</section>{/if}
</PageContainer>

<Dialog bind:open={createOpen} title="Create status page" description="Add service components without nested panels or a second submit."><StatusPageForm action="/api/status-pages" method="POST" monitorings={data.options.data.monitorings} monitoringGroups={data.options.data.monitoring_groups} onSuccess={reload} /></Dialog>
<Dialog bind:open={editOpen} title="Edit status page" description="Update status-page details and components in one request.">{#if editing}<StatusPageForm action={`/api/status-pages/${editing.id}`} method="PATCH" statusPage={editing} monitorings={data.options.data.monitorings} monitoringGroups={data.options.data.monitoring_groups} onSuccess={reload} />{/if}</Dialog>
