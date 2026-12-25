<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { requestConfirmation } from "#lib/confirmation.ts";
    import { page } from "$app/state";
    import * as Alert from "#lib/components/ui/alert/index.ts";
    import { invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { formatNumber } from "#lib/i18n/format.ts";
    import { translate } from "#lib/i18n/localize.ts";
    import Button from "#lib/components/Button.svelte";
    import RowActions from "#lib/components/RowActions.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import MonitoringGroupForm from "#lib/components/MonitoringGroupForm.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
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

        if (!(await requestConfirmation({ title: "Delete monitoring group?", description: "Delete monitoring group :name? Its monitorings will not be deleted.", confirmLabel: "Delete", replacements: { name: group.name } }))) return;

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

<PageContainer width="wide">
    <PageHeader title="Monitoring groups" description="Organize privately owned monitorings into reusable groups.">
        {#snippet actions()}<Button class="min-h-9 w-full sm:w-auto" onclick={() => (createOpen = true)}>Create group</Button>{/snippet}
    </PageHeader>
    {#if actionError}<Alert.Root variant="destructive" class="mb-6 font-bold" role="alert"><Alert.Description>{actionError}</Alert.Description></Alert.Root>{/if}
    {#if data.groups.data.length === 0}<EmptyState title="No monitoring groups yet" description="Create a group to organize related private monitorings." />{:else}<section class="overflow-visible rounded-xl border border-wg-border" aria-label="Monitoring groups"><div class="hidden grid-cols-[minmax(0,1.8fr)_7rem_8rem_8rem_11rem_3rem] gap-4 border-b border-wg-border px-4 py-3 text-xs text-wg-text-muted sm:grid"><span>Group</span><span>Status</span><span class="text-right">Monitorings</span><span class="text-right">SLA</span><span>Escalation policy</span><span></span></div>{#each data.groups.data as group (group.id)}<article class="grid gap-3 border-b border-wg-border px-4 py-4 last:border-b-0 sm:grid-cols-[minmax(0,1.8fr)_7rem_8rem_8rem_11rem_3rem] sm:items-center sm:gap-4"><div class="min-w-0"><h2 class="truncate font-semibold">{group.name}</h2><p class="mt-1 truncate text-sm text-wg-text-muted">{group.description ?? "No description provided."}</p></div><div class="flex items-center justify-between gap-2 sm:justify-start"><span class="sm:hidden text-sm text-wg-text-muted">Status</span><StatusBadge tone={group.health?.down ? "danger" : group.health?.unknown ? "neutral" : "healthy"} label={group.health?.down ? "Down" : group.health?.unknown ? "Unknown" : "Healthy"} /></div><p class="m-0 flex justify-between text-sm tabular-nums sm:justify-end"><span class="sm:hidden text-wg-text-muted">Monitorings</span>{formatNumber(group.assignable_monitoring_count)}</p><p class="m-0 flex justify-between text-sm tabular-nums sm:justify-end"><span class="sm:hidden text-wg-text-muted">SLA</span>{group.sla.target_percentage === null ? "—" : `${group.sla.target_percentage.toFixed(2)}%`}</p><p class="m-0 text-sm text-wg-text-muted">{group.escalation_policy?.name ?? "—"}</p><div class="flex justify-end"><RowActions label="Actions"><Button variant="quiet" type="button" disabled={actionPending} aria-busy={actionPending} onclick={() => edit(group)}>Edit</Button>{#if group.sla.target_percentage !== null}<a href={`/api/monitoring-groups/${group.id}/sla-report`}>Download previous month CSV</a>{/if}<Button variant="quiet" type="button" disabled={actionPending} aria-busy={actionPending} onclick={() => remove(group)}>Delete</Button></RowActions></div></article>{/each}</section>{/if}
</PageContainer>

<Dialog bind:open={createOpen} title="Create monitoring group" description="Assign private monitorings now or update the group later."><MonitoringGroupForm action="/api/monitoring-groups" method="POST" assignments={data.assignments.data} escalationPolicies={data.escalationPolicies} escalationPoliciesError={data.escalationPoliciesError} onSuccess={reload} /></Dialog>
<Dialog bind:open={editOpen} title="Edit monitoring group" description="Update the group and its private monitoring assignments.">{#if editing}<MonitoringGroupForm action={`/api/monitoring-groups/${editing.id}`} method="PATCH" group={editing} assignments={data.assignments.data} escalationPolicies={data.escalationPolicies} escalationPoliciesError={data.escalationPoliciesError} onSuccess={reload} />{/if}</Dialog>
