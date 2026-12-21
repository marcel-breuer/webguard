<script lang="ts">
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

    onMount(() => { void loadIncident(); });
</script>

<svelte:head><title>{text("Incident details")} | WebGuard</title></svelte:head>

<main class="mx-auto w-[min(76rem,calc(100%_-_2rem))] pb-[calc(6rem+env(safe-area-inset-bottom))] py-6 sm:py-10 md:pb-10">
    {#if loading}
        <Card.Root class="p-6 text-sm text-wg-text-muted" role="status" aria-live="polite">{text("Loading incident details…")}</Card.Root>
    {:else if errorMessage}
        <Card.Root class="p-5 sm:p-7">
            <Alert variant="destructive" role="alert">{errorMessage}</Alert>
            <Button class="mt-4" type="button" onclick={() => void loadIncident()}>{text("Try again")}</Button>
        </Card.Root>
    {:else if workspace}
        <header class="mb-7 border-b border-wg-border pb-6">
            <a class="text-sm font-semibold text-wg-accent underline-offset-4 hover:underline" href={`/monitorings/${encodeURIComponent(workspace.monitoring.id)}`}>{text("Back to monitoring")}</a>
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <StatusBadge tone={workspace.lifecycle.state === "open" ? "danger" : "healthy"} label={text(workspace.lifecycle.state === "open" ? "Open incident" : "Resolved incident")} />
                <p class="m-0 text-sm text-wg-text-muted">{text("Started :time").replace(":time", timestamp(workspace.lifecycle.opened_at))}</p>
            </div>
            <h1 class="mt-2 text-[clamp(2rem,5vw,2.75rem)] leading-tight font-semibold">{workspace.monitoring.name}</h1>
            <p class="mt-2 break-all text-sm text-wg-text-muted">{workspace.monitoring.target}</p>
            {#if workspace.lifecycle.resolved_at}
                <p class="mt-2 text-sm text-wg-text-muted">{text("Resolved :time").replace(":time", timestamp(workspace.lifecycle.resolved_at))}</p>
            {/if}
        </header>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(18rem,0.8fr)]">
            <div class="grid content-start gap-6">
                <Card.Root as="section" class="p-5 sm:p-6" aria-labelledby="incident-on-call-heading">
                    <Card.Header class="p-0"><Card.Title id="incident-on-call-heading">{text("On-call response")}</Card.Title></Card.Header>
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-4">
                        <div class="min-w-0">
                            {#if workspace.acknowledgement.acknowledged_at}<p class="m-0 font-semibold">{text("Acknowledged by :name").replace(":name", workspace.acknowledgement.acknowledged_by ?? text("a team member"))}</p><p class="mt-1 text-sm text-wg-text-muted">{timestamp(workspace.acknowledgement.acknowledged_at)}</p>
                            {:else}<p class="m-0 text-sm text-wg-text-muted">{text(workspace.lifecycle.state === "open" ? "Waiting for acknowledgement" : "This incident was not acknowledged")}</p>{/if}
                            {#if workspace.escalation.step_count > 0}<p class="mt-2 text-sm text-wg-text-muted">{text("Escalation step :step of :total").replace(":step", String(workspace.escalation.step)).replace(":total", String(workspace.escalation.step_count))}{#if workspace.escalation.next_at} · {text("Next at :time").replace(":time", timestamp(workspace.escalation.next_at))}{/if}</p>{/if}
                        </div>
                        {#if workspace.acknowledgement.can_acknowledge}<Button type="button" disabled={acknowledging} aria-busy={acknowledging} onclick={() => void acknowledgeIncident()}>{text(acknowledging ? "Acknowledging…" : "Acknowledge incident")}</Button>{/if}
                    </div>
                </Card.Root>
                <Card.Root as="section" class="p-5 sm:p-6" aria-labelledby="incident-timeline-heading">
                    <Card.Header class="p-0"><Card.Title id="incident-timeline-heading">{text("Incident timeline")}</Card.Title></Card.Header>
                    {#if workspace.timeline.length === 0}
                        <EmptyDescription class="mt-4 text-sm text-wg-text-muted">{text("No timeline events have been recorded.")}</EmptyDescription>
                    {:else}
                        <ol class="mt-5 grid gap-5 border-l border-wg-border pl-5">
                            {#each workspace.timeline as event, index (`${event.id ?? event.source_type}-${index}`)}
                                <li class="relative list-none">
                                    <span class="absolute -left-[1.55rem] top-1.5 size-2 rounded-full bg-wg-accent" aria-hidden="true"></span>
                                    <p class="m-0 font-semibold">{timelineTitle(event.title, event.source_type)}</p>
                                    <time class="mt-1 block text-xs text-wg-text-muted" datetime={event.occurred_at}>{timestamp(event.occurred_at)}</time>
                                    {#if event.description}<p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-wg-text-muted">{event.description}</p>{/if}
                                </li>
                            {/each}
                        </ol>
                    {/if}
                </Card.Root>

                <Card.Root as="section" class="p-5 sm:p-6" aria-labelledby="incident-follow-ups-heading">
                    <Card.Header class="p-0"><Card.Title id="incident-follow-ups-heading">{text("Follow-up tasks")}</Card.Title></Card.Header>
                    {#if workspace.follow_ups.length === 0}
                        <EmptyDescription class="mt-4 text-sm text-wg-text-muted">{text("No follow-up tasks have been added.")}</EmptyDescription>
                    {:else}
                        <ul class="mt-4 grid gap-3 p-0">
                            {#each workspace.follow_ups as task (task.id)}
                                <li class="list-none rounded-xl border border-wg-border p-4">
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <h3 class="m-0 font-semibold">{task.title}</h3>
                                        <span class="text-xs font-medium text-wg-text-muted">{followUpStatus(task.status)}</span>
                                    </div>
                                    {#if task.description}<p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-wg-text-muted">{task.description}</p>{/if}
                                    <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-wg-text-muted">
                                        {#if task.assigned_user}<span>{text("Assigned to :name").replace(":name", task.assigned_user.name)}</span>{/if}
                                        {#if task.due_at}<span>{text("Due :date").replace(":date", timestamp(task.due_at))}</span>{/if}
                                        {#if safeExternalUrl(task.external_url)}<a class="text-wg-accent underline underline-offset-4" href={safeExternalUrl(task.external_url) ?? undefined} target="_blank" rel="noopener noreferrer">{text("Open task link")}</a>{/if}
                                    </div>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </Card.Root>
            </div>

            <aside class="grid content-start gap-6">
                <Card.Root as="section" class="p-5 sm:p-6" aria-labelledby="incident-documentation-heading">
                    <Card.Header class="p-0"><Card.Title id="incident-documentation-heading">{text("Incident documentation")}</Card.Title></Card.Header>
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
</main>

{#if workspace}
    <nav aria-label={text("Incident response actions")} class="fixed inset-x-0 bottom-0 z-40 border-t border-wg-border bg-wg-surface/95 px-3 pt-2 pb-[calc(0.5rem+env(safe-area-inset-bottom))] backdrop-blur md:hidden motion-reduce:backdrop-blur-none">
        <div class="mx-auto grid w-full max-w-3xl grid-cols-3 gap-2">
            {#if workspace.acknowledgement.can_acknowledge}
                <Button class="min-h-11 px-2 text-xs" type="button" disabled={acknowledging} aria-busy={acknowledging} onclick={() => void acknowledgeIncident()}>{text("Acknowledge incident")}</Button>
            {/if}
            <a class="inline-flex min-h-11 items-center justify-center rounded-lg border border-wg-border px-2 text-center text-xs font-semibold text-wg-text no-underline" href={`/status-pages?incident=${encodeURIComponent(workspace.id)}`}>{text("Post update")}</a>
            <a class="inline-flex min-h-11 items-center justify-center rounded-lg border border-wg-border px-2 text-center text-xs font-semibold text-wg-text no-underline" href={`/monitorings/${encodeURIComponent(workspace.monitoring.id)}`}>{text("Open monitoring")}</a>
        </div>
    </nav>
{/if}
