<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { onMount } from "svelte";
    import { page } from "$app/state";
    import { EmptyDescription } from "#lib/components/ui/empty/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { Button } from "#lib/components/ui/button/index.ts";
    import * as Card from "#lib/components/ui/card/index.ts";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import type { IncidentDiagnosisPayload } from "#lib/api/monitoring.ts";
    import type { IncidentWorkspace, IncidentWorkspaceResponse } from "#lib/api/incidents.ts";
    import IncidentDiagnosis from "#lib/components/IncidentDiagnosis.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import { formatDateTime } from "#lib/i18n/format.ts";
    import { translate, type TranslationMessages } from "#lib/i18n/localize.ts";

    interface Props { data: { incidentId: string; locale: string; messages: TranslationMessages }; }
    let { data }: Props = $props();
    let workspace = $state<IncidentWorkspace | null>(null);
    let diagnosis = $state<IncidentDiagnosisPayload["diagnosis"]>(null);
    let loading = $state(true);
    let acknowledging = $state(false);
    let errorMessage = $state("");

    function text(value: string): string {
        return translate(value, data.locale, data.messages);
    }

    async function loadIncident(): Promise<void> {
        loading = true;
        errorMessage = "";

        try {
            const [workspacePayload, diagnosisPayload] = await Promise.all([
                requestFirstPartyApi<IncidentWorkspace>(`/api/incidents/${encodeURIComponent(data.incidentId)}/workspace`),
                requestFirstPartyApi<IncidentDiagnosisPayload>(`/api/incidents/${encodeURIComponent(data.incidentId)}/diagnosis`),
            ]);
            workspace = workspacePayload.data;
            diagnosis = diagnosisPayload.data.diagnosis;
        } catch (caught) {
            errorMessage = caught instanceof FirstPartyApiError && caught.status === 404
                ? text("This incident could not be found.")
                : text("Incident details could not be loaded. Try again.");
        } finally {
            loading = false;
        }
    }

    async function acknowledgeIncident(): Promise<void> {
        if (!workspace || acknowledging) return;
        acknowledging = true;
        errorMessage = "";
        try {
            await requestFirstPartyApi(`/api/incidents/${encodeURIComponent(workspace.id)}/acknowledge`, { method: "POST" });
            await loadIncident();
        } catch (caught) {
            errorMessage = caught instanceof FirstPartyApiError ? caught.message : text("The incident could not be acknowledged.");
        } finally {
            acknowledging = false;
        }
    }

    function timestamp(value: string | null): string {
        return formatDateTime(value, text("Not available"), {
            year: "numeric", month: "short", day: "numeric", hour: "2-digit", minute: "2-digit",
        });
    }

    function safeExternalUrl(value: string | null): string | null {
        if (!value) return null;

        try {
            const url = new URL(value);
            return ["http:", "https:"].includes(url.protocol) ? url.toString() : null;
        } catch {
            return null;
        }
    }

    function followUpStatus(value: string): string {
        const labels: Record<string, string> = {
            open: "Follow-up task open", in_progress: "Follow-up task in progress", completed: "Follow-up task completed",
        };
        return text(labels[value] ?? value);
    }

    function updateStatus(value: string): string {
        const labels: Record<string, string> = {
            investigating: "Incident status: investigating", identified: "Incident status: identified", monitoring: "Incident status: monitoring", resolved: "Resolved",
        };
        return text(labels[value] ?? value);
    }

    function timelineTitle(title: string, sourceType: string): string {
        if (sourceType !== "incident_update") return text(title);
        const status = title.replace("Incident update: ", "");
        return text("Incident update: :status").replace(":status", updateStatus(status));
    }

    function timelineMarkerClass(sourceType: string, title: string): string {
        if (sourceType.includes("resolved") || title.toLowerCase().includes("resolved")) return "bg-wg-status-up-solid";
        if (sourceType.includes("opened") || sourceType.includes("created")) return "bg-wg-status-down-solid";
        if (sourceType === "incident_update") return "bg-wg-status-degraded-solid";

        return "bg-wg-text-muted";
    }

    onMount(() => { void loadIncident(); });
</script>

<svelte:head><title>{text("Incident details")} | WebGuard</title></svelte:head>

<PageContainer width="wide" class="pb-[calc(6rem+env(safe-area-inset-bottom))] md:pb-10">
    {#if loading}
        <Card.Root class="p-6 text-sm text-wg-text-muted" role="status" aria-live="polite">{text("Loading incident details…")}</Card.Root>
    {:else if errorMessage}
        <Card.Root class="p-5 sm:p-7">
            <Alert variant="destructive" role="alert">{errorMessage}</Alert>
            <Button class="mt-4" type="button" onclick={() => void loadIncident()}>{text("Try again")}</Button>
        </Card.Root>
    {:else if workspace}
        <PageHeader title={workspace.monitoring.name} description={workspace.monitoring.target} back={{ href: `/monitorings/${encodeURIComponent(workspace.monitoring.id)}`, label: text("Back to monitoring") }}>
            {#snippet meta()}<StatusBadge tone={workspace!.lifecycle.state === "open" ? "danger" : "healthy"} label={text(workspace!.lifecycle.state === "open" ? "Open incident" : "Resolved incident")} />{/snippet}
            {#snippet details()}<p class="m-0 text-[13px] leading-5 text-wg-text-muted">{text("Started :time").replace(":time", timestamp(workspace!.lifecycle.opened_at))}{#if workspace!.lifecycle.resolved_at}{" · "}{text("Resolved :time").replace(":time", timestamp(workspace!.lifecycle.resolved_at))}{/if}</p>{/snippet}
        </PageHeader>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(18rem,0.8fr)]">
            <div class="grid content-start gap-6">
                <Card.Root as="section" class="p-5 sm:p-6" aria-labelledby="incident-timeline-heading">
                    <Card.Header class="p-0 sm:px-0"><Card.Title id="incident-timeline-heading">{text("Incident timeline")}</Card.Title></Card.Header>
                    {#if workspace.timeline.length === 0}
                        <EmptyDescription class="mt-4 text-sm text-wg-text-muted">{text("No timeline events have been recorded.")}</EmptyDescription>
                    {:else}
                        <ol class="relative mt-5 grid gap-0 p-0 before:absolute before:top-2 before:bottom-2 before:left-[5px] before:w-px before:bg-wg-border">
                            {#each workspace.timeline as event, index (`${event.id ?? event.source_type}-${index}`)}
                                <li class="relative list-none pb-5 pl-5 last:pb-0">
                                    <span class={`absolute left-0 top-1 size-2.5 rounded-full ring-4 ring-wg-surface ${timelineMarkerClass(event.source_type, event.title)}`} aria-hidden="true"></span>
                                    <div class="min-w-0"><div class="flex flex-wrap items-baseline gap-x-3 gap-y-1"><time class="whitespace-nowrap font-mono text-xs leading-5 tabular-nums text-wg-text-muted" datetime={event.occurred_at}>{formatDateTime(event.occurred_at, text("Not available"), { month: "short", day: "numeric", hour: "2-digit", minute: "2-digit" })}</time><p class="m-0 font-semibold">{timelineTitle(event.title, event.source_type)}</p></div>
                                        {#if event.description}<p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-wg-text-muted">{event.description}</p>{/if}
                                    </div>
                                </li>
                            {/each}
                        </ol>
                    {/if}
                </Card.Root>

                <Card.Root as="section" class="p-5 sm:p-6" aria-labelledby="incident-on-call-heading">
                    <Card.Header class="p-0 sm:px-0"><Card.Title id="incident-on-call-heading">{text("On-call response")}</Card.Title></Card.Header>
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-4">
                        <div class="min-w-0">
                            {#if workspace.acknowledgement.acknowledged_at}<p class="m-0 font-semibold">{text("Acknowledged by :name").replace(":name", workspace.acknowledgement.acknowledged_by ?? text("a team member"))}</p><p class="mt-1 text-sm text-wg-text-muted">{timestamp(workspace.acknowledgement.acknowledged_at)}</p>
                            {:else}<p class="m-0 text-sm text-wg-text-muted">{text(workspace.lifecycle.state === "open" ? "Waiting for acknowledgement" : "This incident was not acknowledged")}</p>{/if}
                            {#if workspace.escalation.step_count > 0}<p class="mt-2 text-sm text-wg-text-muted">{text("Escalation step :step of :total").replace(":step", String(workspace.escalation.step)).replace(":total", String(workspace.escalation.step_count))}{#if workspace.escalation.next_at} · {text("Next at :time").replace(":time", timestamp(workspace.escalation.next_at))}{/if}</p>{/if}
                        </div>
                        {#if workspace.acknowledgement.can_acknowledge}<Button type="button" disabled={acknowledging} aria-busy={acknowledging} onclick={() => void acknowledgeIncident()}>{text(acknowledging ? "Acknowledging…" : "Acknowledge incident")}</Button>{/if}
                    </div>
                </Card.Root>

                <Card.Root as="section" class="p-5 sm:p-6" aria-labelledby="incident-follow-ups-heading">
                    <Card.Header class="p-0 sm:px-0"><Card.Title id="incident-follow-ups-heading">{text("Follow-up tasks")}</Card.Title></Card.Header>
                    {#if workspace.follow_ups.length === 0}
                        <EmptyDescription class="mt-4 text-sm text-wg-text-muted">{text("No follow-up tasks have been added.")}</EmptyDescription>
                    {:else}
                        <ul class="mt-4 divide-y divide-wg-border border-y border-wg-border p-0">
                            {#each workspace.follow_ups as task (task.id)}
                                <li class="list-none py-3">
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <h3 class="m-0 font-semibold">{task.title}</h3>
                                        <span class="text-xs font-medium text-wg-text-muted">{followUpStatus(task.status)}</span>
                                    </div>
                                    {#if task.description}<p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-wg-text-muted">{task.description}</p>{/if}
                                    <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-wg-text-muted">
                                        {#if task.assigned_user}<span>{text("Assigned to :name").replace(":name", task.assigned_user.name)}</span>{/if}
                                        {#if task.due_at}<span>{text("Due :date").replace(":date", timestamp(task.due_at))}</span>{/if}
                                        {#if safeExternalUrl(task.external_url)}<a class="text-wg-text underline underline-offset-4" href={safeExternalUrl(task.external_url) ?? undefined} target="_blank" rel="noopener noreferrer">{text("Open task link")}</a>{/if}
                                    </div>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </Card.Root>
            </div>

            <aside class="grid content-start gap-6">
                <Card.Root as="section" class="p-5 sm:p-6" aria-labelledby="incident-documentation-heading">
                    <Card.Header class="p-0 sm:px-0"><Card.Title id="incident-documentation-heading">{text("Incident documentation")}</Card.Title></Card.Header>
                    {#if workspace.metadata.problem_description || workspace.metadata.resolution_description || workspace.updates.length > 0}
                        {#if workspace.metadata.problem_description}<div class="mt-4"><h3 class="text-sm font-semibold">{text("Problem description")}</h3><p class="mt-1 whitespace-pre-wrap text-sm leading-6 text-wg-text-muted">{workspace.metadata.problem_description}</p></div>{/if}
                        {#if workspace.metadata.resolution_description}<div class="mt-4"><h3 class="text-sm font-semibold">{text("Resolution")}</h3><p class="mt-1 whitespace-pre-wrap text-sm leading-6 text-wg-text-muted">{workspace.metadata.resolution_description}</p></div>{/if}
                        {#if workspace.updates.length > 0}<div class="mt-5 border-t border-wg-border pt-4"><h3 class="text-sm font-semibold">{text("Incident updates")}</h3><ul class="mt-3 grid gap-4 p-0">{#each workspace.updates as update (update.id)}<li class="list-none"><p class="m-0 text-sm font-medium">{updateStatus(update.status)}</p><p class="mt-1 whitespace-pre-wrap text-sm leading-6 text-wg-text-muted">{update.message}</p><time class="mt-1 block text-xs text-wg-text-muted" datetime={update.published_at ?? undefined}>{timestamp(update.published_at)}</time></li>{/each}</ul></div>{/if}
                    {:else}
                        <EmptyDescription class="mt-4 text-sm text-wg-text-muted">{text("No incident documentation has been added.")}</EmptyDescription>
                    {/if}
                </Card.Root>

                <section aria-label={text("Root cause and diagnosis")}>
                    <IncidentDiagnosis incidentId={workspace.id} diagnosis={diagnosis} />
                </section>
            </aside>
        </div>
    {/if}
</PageContainer>

{#if workspace}
    <nav aria-label={text("Incident response actions")} class="fixed inset-x-0 bottom-0 z-40 border-t border-wg-border bg-wg-surface px-3 pt-2 pb-[calc(0.5rem+env(safe-area-inset-bottom))] md:hidden">
        <div class="mx-auto grid w-full max-w-3xl grid-cols-3 gap-2">
            {#if workspace.acknowledgement.can_acknowledge}
                <Button class="min-h-11 px-2 text-xs" type="button" disabled={acknowledging} aria-busy={acknowledging} onclick={() => void acknowledgeIncident()}>{text("Acknowledge incident")}</Button>
            {/if}
            <a class="inline-flex min-h-11 items-center justify-center rounded-lg border border-wg-border px-2 text-center text-xs font-semibold text-wg-text no-underline" href="/status-pages">{text("Post update")}</a>
            <a class="inline-flex min-h-11 items-center justify-center rounded-lg border border-wg-border px-2 text-center text-xs font-semibold text-wg-text no-underline" href={`/monitorings/${encodeURIComponent(workspace.monitoring.id)}`}>{text("Open monitoring")}</a>
        </div>
    </nav>
{/if}
