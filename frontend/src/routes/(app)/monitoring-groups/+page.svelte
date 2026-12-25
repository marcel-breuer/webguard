<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { requestConfirmation } from "#lib/confirmation.ts";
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
    {#if data.groups.data.length === 0}<EmptyState title="No monitoring groups yet" description="Create a group to organize related private monitorings." />{:else}<section class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,17rem),1fr))] gap-4" aria-label="Monitoring groups">{#each data.groups.data as group (group.id)}<Card title={group.name} description={group.description ?? "No description provided."}>{#snippet actions()}<span class="text-sm font-medium tabular-nums text-wg-text-muted">{formatNumber(group.assignable_monitoring_count)} monitorings</span>{/snippet}{#if group.sla.target_percentage !== null}<p class="mb-4 text-sm text-wg-text-muted">SLA target: <strong class="font-semibold tabular-nums text-wg-text">{group.sla.target_percentage.toFixed(2)}%</strong> · Monthly email {group.sla.monthly_reports_enabled ? "enabled" : "disabled"}</p>{/if}{#if group.escalation_policy}<p class="mb-4 text-sm text-wg-text-muted">{translate("Escalation policy", page.data.locale, page.data.messages)}: <strong class="font-semibold text-wg-text">{group.escalation_policy.name}</strong></p>{/if}<div class="flex flex-wrap gap-3"><Button class="min-h-10 px-3 py-1.5" variant="secondary" type="button" disabled={actionPending} aria-busy={actionPending} onclick={() => edit(group)}>Edit</Button>{#if group.sla.target_percentage !== null}<ActionLink variant="outline" class="min-h-10 no-underline" href={`/api/monitoring-groups/${group.id}/sla-report`}>Download previous month CSV</ActionLink>{/if}<Button class="min-h-10 px-3 py-1.5" variant="danger" type="button" disabled={actionPending} aria-busy={actionPending} onclick={() => remove(group)}>Delete</Button></div></Card>{/each}</section>{/if}
</PageContainer>

<Dialog bind:open={createOpen} title="Create monitoring group" description="Assign private monitorings now or update the group later."><MonitoringGroupForm action="/api/monitoring-groups" method="POST" assignments={data.assignments.data} escalationPolicies={data.escalationPolicies} escalationPoliciesError={data.escalationPoliciesError} onSuccess={reload} /></Dialog>
<Dialog bind:open={editOpen} title="Edit monitoring group" description="Update the group and its private monitoring assignments.">{#if editing}<MonitoringGroupForm action={`/api/monitoring-groups/${editing.id}`} method="PATCH" group={editing} assignments={data.assignments.data} escalationPolicies={data.escalationPolicies} escalationPoliciesError={data.escalationPoliciesError} onSuccess={reload} />{/if}</Dialog>
