<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { requestConfirmation } from "#lib/confirmation.ts";
    import * as Alert from "#lib/components/ui/alert/index.ts";
    import { Button as ActionLink } from "#lib/components/ui/button/index.ts";
    import { formatNumber } from "#lib/i18n/format.ts";
    import { goto, invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import type { StatusPage, StatusPageMonitoring, StatusPageMonitoringGroup } from "#lib/api/status-pages.ts";
    import Button from "#lib/components/Button.svelte";
    import Card from "#lib/components/Card.svelte";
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
    <PageHeader title="Status pages" description="Publish a clear, component-based status view for your customers.">
        {#snippet actions()}<Button class="min-h-9 w-full sm:w-auto" onclick={() => (createOpen = true)}>Create status page</Button>{/snippet}
    </PageHeader>
    {#if error}<Alert.Root variant="destructive" class="mb-6 font-bold" role="alert" aria-live="assertive"><Alert.Description>{error}</Alert.Description></Alert.Root>{/if}
    {#if data.statusPages.data.length === 0}<EmptyState title="No status pages yet" description="Create a status page to share service availability with subscribers." />{:else}<section class="grid grid-cols-[repeat(auto-fit,minmax(18rem,1fr))] gap-4" aria-label="Status pages">{#each data.statusPages.data as statusPage (statusPage.id)}<Card title={statusPage.name} description={statusPage.description ?? "No description provided."}>{#snippet actions()}<div class="flex flex-wrap items-center gap-2"><StatusBadge tone={statusPage.publication.is_public ? "healthy" : "paused"} label={statusPage.publication.is_public ? "Public" : "Private"} /><span class="text-sm font-medium text-wg-text-muted">{formatNumber(statusPage.component_count)} components</span></div>{/snippet}<div class="flex flex-wrap gap-2">{#if statusPage.publication.is_public}<ActionLink variant="outline" class="min-h-10 no-underline" href={`/status/${statusPage.id}`} target="_blank" rel="noreferrer">Public page</ActionLink>{/if}<Button class="min-h-10 px-3 py-1.5" variant="secondary" type="button" onclick={() => goto(`/status-pages/${statusPage.id}`)}>Open</Button><Button class="min-h-10 px-3 py-1.5" variant="secondary" type="button" disabled={actionPending} aria-busy={actionPending} onclick={() => edit(statusPage)}>Edit</Button><Button class="min-h-10 px-3 py-1.5" variant="danger" type="button" disabled={actionPending} aria-busy={actionPending} onclick={() => remove(statusPage)}>Delete</Button></div></Card>{/each}</section>{/if}
</PageContainer>

<Dialog bind:open={createOpen} title="Create status page" description="Add service components without nested panels or a second submit."><StatusPageForm action="/api/status-pages" method="POST" monitorings={data.options.data.monitorings} monitoringGroups={data.options.data.monitoring_groups} onSuccess={reload} /></Dialog>
<Dialog bind:open={editOpen} title="Edit status page" description="Update status-page details and components in one request.">{#if editing}<StatusPageForm action={`/api/status-pages/${editing.id}`} method="PATCH" statusPage={editing} monitorings={data.options.data.monitorings} monitoringGroups={data.options.data.monitoring_groups} onSuccess={reload} />{/if}</Dialog>
