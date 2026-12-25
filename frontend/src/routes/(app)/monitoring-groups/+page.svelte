<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { requestConfirmation } from "#lib/confirmation.ts";
    import { page } from "$app/state";
    import * as Alert from "#lib/components/ui/alert/index.ts";
    import { invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { formatNumber, formatPercentage } from "#lib/i18n/format.ts";
    import { translate } from "#lib/i18n/localize.ts";
    import Button from "#lib/components/Button.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import * as DropdownMenu from "#lib/components/ui/dropdown-menu/index.ts";
    import { MoreHorizontal } from "@lucide/svelte";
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

    function text(value: string): string { return translate(value, page.data.locale, page.data.messages); }

    function healthTone(group: MonitoringGroup): "healthy" | "danger" | "neutral" | "paused" {
        if (group.health.down > 0) return "danger";
        if (group.health.unknown > 0 || group.assignable_monitoring_count === 0) return "neutral";

        return group.health.active === 0 ? "paused" : "healthy";
    }

    function healthLabel(group: MonitoringGroup): string {
        if (group.health.down > 0) return text(":count down").replace(":count", formatNumber(group.health.down));
        if (group.assignable_monitoring_count === 0) return text("No monitorings");
        if (group.health.unknown > 0) return text(":count not checked").replace(":count", formatNumber(group.health.unknown));

        return text(group.health.active === 0 ? "Paused" : "Operational");
    }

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
    {#if data.groups.data.length === 0}<EmptyState title={text("No monitoring groups yet")} description={text("Create a group to organize related private monitorings.")} />{:else}<section class="overflow-visible rounded-xl border border-wg-border" aria-label={text("Monitoring groups")}><div class="hidden grid-cols-[minmax(0,1.8fr)_9rem_7rem_6rem_10rem_2.25rem] gap-4 border-b border-wg-border px-4 py-3 text-xs text-wg-text-muted sm:grid"><span>{text("Group")}</span><span>{text("Status")}</span><span class="text-right">{text("Monitorings")}</span><span class="text-right">SLA</span><span>{text("Escalation policy")}</span><span></span></div>{#each data.groups.data as group (group.id)}<article class="grid gap-2 border-b border-wg-border px-4 py-3 last:border-b-0 sm:grid-cols-[minmax(0,1.8fr)_9rem_7rem_6rem_10rem_2.25rem] sm:items-center sm:gap-4 sm:py-4"><div class="flex min-w-0 items-start justify-between gap-3 sm:contents"><div class="min-w-0"><h2 class="truncate font-semibold">{group.name}</h2><p class="mt-1 truncate text-sm text-wg-text-muted">{group.description ?? text("No description provided.")}</p></div><DropdownMenu.Root><DropdownMenu.Trigger class="flex size-9 sm:order-last shrink-0 items-center justify-center rounded-lg border border-wg-border text-wg-text-muted hover:bg-wg-surface-muted focus-visible:ring-2 focus-visible:ring-wg-focus" aria-label={text("Group actions")} title={text("Group actions")}><MoreHorizontal class="size-4" aria-hidden="true" /></DropdownMenu.Trigger><DropdownMenu.Content variant="raised" class="w-48 p-1.5 text-wg-text" align="end" sideOffset={8} portalProps={{ to: "#localized-app" }}><DropdownMenu.Item class="cursor-pointer px-3 py-2" disabled={actionPending} onSelect={() => void edit(group)}>{text("Edit")}</DropdownMenu.Item>{#if group.sla.target_percentage !== null}<DropdownMenu.Item class="cursor-pointer px-3 py-2" onSelect={() => window.location.assign(`/api/monitoring-groups/${group.id}/sla-report`)}>{text("Download previous month CSV")}</DropdownMenu.Item>{/if}<DropdownMenu.Separator /><DropdownMenu.Item variant="destructive" class="cursor-pointer px-3 py-2" disabled={actionPending} onSelect={() => void remove(group)}>{text("Delete")}</DropdownMenu.Item></DropdownMenu.Content></DropdownMenu.Root></div><div><StatusBadge tone={healthTone(group)} label={healthLabel(group)} /></div><p class="m-0 hidden text-sm tabular-nums sm:block sm:text-right">{formatNumber(group.assignable_monitoring_count)}</p><p class="m-0 hidden text-sm tabular-nums sm:block sm:text-right">{group.sla.target_percentage === null ? "—" : formatPercentage(group.sla.target_percentage)}</p><p class="m-0 hidden truncate text-sm text-wg-text-muted sm:block">{group.escalation_policy?.name ?? "—"}</p><p class="m-0 text-sm text-wg-text-muted sm:hidden">{formatNumber(group.assignable_monitoring_count)} {text("monitorings")}{group.sla.target_percentage === null ? "" : ` · SLA ${formatPercentage(group.sla.target_percentage)}`}{group.escalation_policy ? ` · ${group.escalation_policy.name}` : ""}</p></article>{/each}</section>{/if}
</PageContainer>

<Dialog bind:open={createOpen} title="Create monitoring group" description="Assign private monitorings now or update the group later."><MonitoringGroupForm action="/api/monitoring-groups" method="POST" assignments={data.assignments.data} escalationPolicies={data.escalationPolicies} escalationPoliciesError={data.escalationPoliciesError} onSuccess={reload} /></Dialog>
<Dialog bind:open={editOpen} title="Edit monitoring group" description="Update the group and its private monitoring assignments.">{#if editing}<MonitoringGroupForm action={`/api/monitoring-groups/${editing.id}`} method="PATCH" group={editing} assignments={data.assignments.data} escalationPolicies={data.escalationPolicies} escalationPoliciesError={data.escalationPoliciesError} onSuccess={reload} />{/if}</Dialog>
