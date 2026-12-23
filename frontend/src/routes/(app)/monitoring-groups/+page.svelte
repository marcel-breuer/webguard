<script lang="ts">
    import { page } from "$app/state";
    import * as Alert from "#lib/components/ui/alert/index.ts";
    import { Button as ActionLink } from "#lib/components/ui/button/index.ts";
    import { invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { formatNumber } from "#lib/i18n/format.ts";
    import { translate } from "#lib/i18n/localize.ts";
    import Button from "#lib/components/Button.svelte";
    import Card from "#lib/components/Card.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import MonitoringGroupForm from "#lib/components/MonitoringGroupForm.svelte";
    import type { EscalationPolicy, MonitoringAssignment, MonitoringGroup } from "./+page.server";

    interface Props { data: { groups: { data: MonitoringGroup[] }; assignments: { data: MonitoringAssignment[] }; escalationPolicies: EscalationPolicy[] | null; escalationPoliciesError: string | null }; }
    let { data }: Props = $props();
    let createOpen = $state(false);
    let editOpen = $state(false);
    let editing = $state<MonitoringGroup | null>(null);
    let actionError = $state("");
    let actionPending = $state(false);

    async function reload(): Promise<void> {
        createOpen = false;
        editOpen = false;
        editing = null;
        await invalidateAll();
    }

    async function edit(group: MonitoringGroup): Promise<void> {
        if (actionPending) {
            return;
        }

        actionPending = true;
        actionError = "";
        try {
            editing = (await requestFirstPartyApi<MonitoringGroup>(`/api/monitoring-groups/${group.id}`)).data;
            editOpen = true;
        } catch (exception) {
            actionError = exception instanceof FirstPartyApiError ? exception.message : "The monitoring group could not be loaded.";
        } finally {
            actionPending = false;
        }
    }

    async function remove(group: MonitoringGroup): Promise<void> {
        if (actionPending) {
            return;
        }

        if (!window.confirm(`Delete ${group.name}? Monitorings will not be deleted.`)) return;

        actionPending = true;
        actionError = "";
        try {
            await requestFirstPartyApi(`/api/monitoring-groups/${group.id}`, { method: "DELETE" });
            await reload();
        } catch (exception) {
            actionError = exception instanceof FirstPartyApiError ? exception.message : "The monitoring group could not be deleted.";
        } finally {
            actionPending = false;
        }
    }
</script>

<svelte:head><title>Monitoring groups | WebGuard</title></svelte:head>

<main class="mx-auto w-[min(70rem,calc(100%_-_2rem))] py-6 sm:py-10">
    <header class="mb-6 flex flex-col gap-4 border-b border-wg-border pb-6 sm:flex-row sm:items-end sm:justify-between"><div class="min-w-0"><p class="m-0 text-sm font-medium text-wg-text-muted">Operations</p><h1 class="mt-2 text-[clamp(2rem,6vw,3rem)] leading-[1.1] font-semibold">Monitoring groups</h1><p class="mt-3 leading-6 text-wg-text-muted">Organize privately owned monitorings into reusable groups.</p></div><Button class="min-h-11 w-full sm:w-auto" onclick={() => (createOpen = true)}>Create group</Button></header>
    {#if actionError}<Alert.Root variant="destructive" class="mb-6 font-bold" role="alert"><Alert.Description>{actionError}</Alert.Description></Alert.Root>{/if}
    {#if data.groups.data.length === 0}<EmptyState title="No monitoring groups yet" description="Create a group to organize related private monitorings." />{:else}<section class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,17rem),1fr))] gap-4" aria-label="Monitoring groups">{#each data.groups.data as group (group.id)}<Card title={group.name} description={group.description ?? "No description provided."}>{#snippet actions()}<span class="text-sm font-medium tabular-nums text-wg-text-muted">{formatNumber(group.assignable_monitoring_count)} monitorings</span>{/snippet}{#if group.sla.target_percentage !== null}<p class="mb-4 text-sm text-wg-text-muted">SLA target: <strong class="font-semibold tabular-nums text-wg-text">{group.sla.target_percentage.toFixed(2)}%</strong> · Monthly email {group.sla.monthly_reports_enabled ? "enabled" : "disabled"}</p>{/if}{#if group.escalation_policy}<p class="mb-4 text-sm text-wg-text-muted">{translate("Escalation policy", page.data.locale, page.data.messages)}: <strong class="font-semibold text-wg-text">{group.escalation_policy.name}</strong></p>{/if}<div class="flex flex-wrap gap-3"><Button class="min-h-10 px-3 py-1.5" variant="secondary" type="button" disabled={actionPending} aria-busy={actionPending} onclick={() => edit(group)}>Edit</Button>{#if group.sla.target_percentage !== null}<ActionLink variant="outline" class="min-h-10 no-underline" href={`/api/monitoring-groups/${group.id}/sla-report`}>Download previous month CSV</ActionLink>{/if}<Button class="min-h-10 px-3 py-1.5" variant="danger" type="button" disabled={actionPending} aria-busy={actionPending} onclick={() => remove(group)}>Delete</Button></div></Card>{/each}</section>{/if}
</main>

<Dialog bind:open={createOpen} title="Create monitoring group" description="Assign private monitorings now or update the group later."><MonitoringGroupForm action="/api/monitoring-groups" method="POST" assignments={data.assignments.data} escalationPolicies={data.escalationPolicies} escalationPoliciesError={data.escalationPoliciesError} onSuccess={reload} /></Dialog>
<Dialog bind:open={editOpen} title="Edit monitoring group" description="Update the group and its private monitoring assignments.">{#if editing}<MonitoringGroupForm action={`/api/monitoring-groups/${editing.id}`} method="PATCH" group={editing} assignments={data.assignments.data} escalationPolicies={data.escalationPolicies} escalationPoliciesError={data.escalationPoliciesError} onSuccess={reload} />{/if}</Dialog>
