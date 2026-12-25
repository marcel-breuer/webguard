<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { requestConfirmation } from "#lib/confirmation.ts";
    import { EmptyDescription } from "#lib/components/ui/empty/index.ts";
    import { Card as Surface } from "#lib/components/ui/card/index.ts";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import { Button as ActionLink } from "#lib/components/ui/button/index.ts";
    import { Label } from "#lib/components/ui/label/index.ts";
    import Checkbox from "#lib/components/Checkbox.svelte";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { formatDateTime, formatNumber } from "#lib/i18n/format.ts";
    import type { StatusPage, StatusPageIncident } from "#lib/api/status-pages.ts";
    import Button from "#lib/components/Button.svelte";
    import Card from "#lib/components/Card.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import Field from "#lib/components/Field.svelte";
    import Input from "#lib/components/Input.svelte";
    import Select from "#lib/components/Select.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import StatusPageWebhooks from "#lib/components/StatusPageWebhooks.svelte";
    import { translate } from "#lib/i18n/localize.ts";
    import { page } from "$app/state";
    import { appRoutes } from "#lib/routes.ts";
    import Textarea from "#lib/components/Textarea.svelte";

    interface Props { data: { statusPage: { data: StatusPage }; incidents: { data: StatusPageIncident[] } }; }
    let { data }: Props = $props();
    const statusPage = $derived(data.statusPage.data);
    const announcement = $derived(statusPage.announcement);
    let publishOpen = $state(false);
    let announcementOpen = $state(false);
    let selectedIncident = $state<StatusPageIncident | null>(null);
    let editingUpdate = $state<StatusPageIncident["updates"][number] | null>(null);
    let updatingPublication = $state(false);
    let publishingUpdate = $state(false);
    let suppressingUpdateId = $state<string | null>(null);
    let publishingAnnouncement = $state(false);
    let dismissingAnnouncement = $state(false);
    let error = $state("");
    let message = $state("");
    const t = (value: string): string => translate(value, page.data.locale, page.data.messages);

    function dateTime(value: string | null): string {
        return formatDateTime(value, "Not recorded");
    }

    function incidentStatusLabel(state: StatusPageIncident["lifecycle"]["state"]): string {
        return state === "open" ? "Open incident" : "Resolved incident";
    }

    function updateStatusLabel(status: string): string {
        return status.charAt(0).toUpperCase() + status.slice(1);
    }

    async function updatePublication(): Promise<void> {
        if (updatingPublication || publishingUpdate) {
            return;
        }

        updatingPublication = true;
        error = "";
        message = "";
        try {
            await requestFirstPartyApi(`/api/status-pages/${statusPage.id}/publication`, { body: JSON.stringify({ is_public: !statusPage.publication.is_public }), method: "PATCH" });
            message = statusPage.publication.is_public ? "Status page unpublished." : "Status page published.";
            await invalidateAll();
        } catch (exception) { error = exception instanceof FirstPartyApiError ? exception.message : "The publication state could not be updated."; } finally { updatingPublication = false; }
    }

    async function publishIncidentUpdate(event: SubmitEvent): Promise<void> {
        event.preventDefault();

        if (!selectedIncident || publishingUpdate || updatingPublication) {
            return;
        }

        publishingUpdate = true;
        const wasEditingUpdate = editingUpdate !== null;
        error = "";
        try {
            const action = editingUpdate
                ? `/api/status-pages/${statusPage.id}/incidents/${selectedIncident.id}/updates/${editingUpdate.id}`
                : `/api/status-pages/${statusPage.id}/incidents/${selectedIncident.id}/updates`;
            await requestFirstPartyApi(action, {
                body: new FormData(event.currentTarget as HTMLFormElement),
                headers: editingUpdate ? {} : { "Idempotency-Key": crypto.randomUUID() },
                method: editingUpdate ? "PATCH" : "POST",
            });
            publishOpen = false;
            selectedIncident = null;
            editingUpdate = null;
            message = wasEditingUpdate ? "Incident update edited." : "Incident update published.";
            await invalidateAll();
        } catch (exception) { error = exception instanceof FirstPartyApiError ? exception.message : "The incident update could not be saved."; } finally { publishingUpdate = false; }
    }

    async function suppressIncidentUpdate(incident: StatusPageIncident, update: StatusPageIncident["updates"][number]): Promise<void> {
        if (suppressingUpdateId || publishingUpdate || !(await requestConfirmation({ title: "Suppress incident update?", description: "Suppress the automatic public incident update on :name?", confirmLabel: "Suppress update", replacements: { name: statusPage.name } }))) {
            return;
        }

        suppressingUpdateId = update.id;
        error = "";
        try {
            await requestFirstPartyApi(`/api/status-pages/${statusPage.id}/incidents/${incident.id}/updates/${update.id}`, { method: "DELETE" });
            message = "Automatic incident update suppressed.";
            await invalidateAll();
        } catch (exception) { error = exception instanceof FirstPartyApiError ? exception.message : "The incident update could not be suppressed."; } finally { suppressingUpdateId = null; }
    }

    async function saveAnnouncement(event: SubmitEvent): Promise<void> {
        event.preventDefault();

        if (publishingAnnouncement || dismissingAnnouncement || updatingPublication) {
            return;
        }

        publishingAnnouncement = true;
        error = "";
        try {
            await requestFirstPartyApi(
                announcement ? `/api/status-pages/${statusPage.id}/announcements/${announcement.id}` : `/api/status-pages/${statusPage.id}/announcements`,
                { body: new FormData(event.currentTarget as HTMLFormElement), method: announcement ? "PATCH" : "POST" },
            );
            announcementOpen = false;
            message = announcement ? "Announcement updated." : "Announcement published.";
            await invalidateAll();
        } catch (exception) { error = exception instanceof FirstPartyApiError ? exception.message : "The announcement could not be saved."; } finally { publishingAnnouncement = false; }
    }

    async function dismissAnnouncement(): Promise<void> {
        if (!announcement || dismissingAnnouncement || publishingAnnouncement || !(await requestConfirmation({ title: "Dismiss announcement?", description: "Dismiss the announcement on :name?", confirmLabel: "Dismiss announcement", replacements: { name: statusPage.name } }))) {
            return;
        }

        dismissingAnnouncement = true;
        error = "";
        try {
            await requestFirstPartyApi(`/api/status-pages/${statusPage.id}/announcements/${announcement.id}`, { method: "DELETE" });
            message = "Announcement dismissed.";
            await invalidateAll();
        } catch (exception) { error = exception instanceof FirstPartyApiError ? exception.message : "The announcement could not be dismissed."; } finally { dismissingAnnouncement = false; }
    }
</script>

<svelte:head><title>{statusPage.name} | Status pages | WebGuard</title></svelte:head>

<PageContainer width="wide">
    <PageHeader title={statusPage.name} description={statusPage.description ?? undefined} back={{ href: appRoutes.statusPages, label: t("Status pages") }}>
        {#snippet meta()}<StatusBadge tone={statusPage.publication.is_public ? "healthy" : "paused"} label={statusPage.publication.is_public ? "Public" : "Private"} />{/snippet}
        {#snippet actions()}
            {#if statusPage.publication.is_public}<ActionLink class="min-h-9 rounded-lg border-wg-border no-underline" variant="ghost" href={`/status/${statusPage.id}`} target="_blank" rel="noreferrer">Open public page</ActionLink>{/if}
            <Button class="min-h-9" variant="secondary" loading={updatingPublication} disabled={publishingUpdate} onclick={updatePublication}>{statusPage.publication.is_public ? "Unpublish" : "Publish"}</Button>
        {/snippet}
    </PageHeader>
    {#if message}<Alert variant="inline" class="mb-6 text-sm font-bold text-wg-status-up-foreground text-wg-status-up-foreground" role="status" aria-live="polite">{message}</Alert>{/if}{#if error}<Alert variant="destructive" class="mb-6 text-sm font-bold" role="alert" aria-live="assertive">{error}</Alert>{/if}
    <section class="mb-6"><Card title="Announcement" description={statusPage.publication.is_public ? "Share a proactive update without opening an incident." : "Publish this status page before sharing an announcement."}>{#if announcement}<Alert role="status" class="block rounded-xl border-wg-border bg-wg-surface-muted p-4 text-base text-wg-text dark:border-wg-border dark:bg-wg-surface-muted "><div class="flex flex-wrap items-start justify-between gap-3"><div><h2 class="font-bold">{announcement.title}</h2><p class="mt-2 whitespace-pre-line text-sm leading-6">{announcement.message}</p>{#if announcement.notify_subscribers}<p class="mt-3 text-xs font-bold text-wg-text-muted ">{announcement.notified_at ? `Sent to verified subscribers ${dateTime(announcement.notified_at)}.` : "Queued for verified subscribers."}</p>{/if}</div><div class="flex gap-2"><Button class="min-h-10 px-3 py-1.5" variant="secondary" type="button" disabled={publishingAnnouncement || dismissingAnnouncement} onclick={() => (announcementOpen = true)}>Edit</Button><Button class="min-h-10 px-3 py-1.5" variant="danger" type="button" loading={dismissingAnnouncement} disabled={publishingAnnouncement} onclick={dismissAnnouncement}>Dismiss</Button></div></div></Alert>{:else}<Button type="button" disabled={!statusPage.publication.is_public} onclick={() => (announcementOpen = true)}>Publish announcement</Button>{/if}</Card></section>
    <section class="mb-6"><Card title={t("Webhooks")} description={t("Receive signed events for incidents and scheduled maintenance at your own HTTPS endpoint.")}><StatusPageWebhooks statusPageId={statusPage.id} isPublic={statusPage.publication.is_public} /></Card></section>
    <section class="grid gap-6 xl:grid-cols-[0.9fr_1.1fr]"><Card title="Components" description={`${formatNumber(statusPage.verified_subscriber_count)} verified subscribers`}><div class="grid gap-4">{#each statusPage.components as component (component.id)}<article class="border-b border-wg-border pb-4 last:border-b-0"><div class="flex flex-wrap items-center justify-between gap-3"><h2 class="font-bold">{component.name}</h2><span class="text-sm font-bold text-wg-text-muted">{formatNumber(component.monitorings.length)} monitorings</span></div>{#if component.description}<p class="mt-1 text-sm leading-5 text-wg-text-muted">{component.description}</p>{/if}{#if component.monitoring_group}<p class="mt-3 text-sm text-wg-text-muted">Monitoring group: <span class="font-bold text-wg-text">{component.monitoring_group.name}</span></p>{/if}<ul class="mt-3 grid gap-2 p-0">{#each component.monitorings as monitoring (monitoring.id)}<Surface as="li" variant="inset" class="list-none rounded-xl border-0 bg-wg-surface-muted px-3 py-2 text-sm shadow-none"><span class="font-bold">{monitoring.name}</span><span class="ml-2 text-wg-text-muted">{monitoring.target}</span></Surface>{/each}</ul></article>{/each}</div></Card>
        <Card title="Incidents" description="Publish clear updates as incidents are investigated and resolved.">{#if data.incidents.data.length > 0}<div class="grid gap-4">{#each data.incidents.data as incident (incident.id)}<Surface as="article" variant="inset" class="overflow-visible rounded-xl border-wg-border bg-transparent p-4 shadow-none"><div class="flex flex-wrap items-start justify-between gap-3"><div><div class="flex flex-wrap items-center gap-2"><h2 class="font-bold">{incident.monitoring.name}</h2><StatusBadge tone={incident.lifecycle.state === "open" ? "danger" : "healthy"} label={incidentStatusLabel(incident.lifecycle.state)} /></div><p class="mt-1 text-sm text-wg-text-muted">Opened {dateTime(incident.lifecycle.opened_at)}</p></div><Button class="min-h-10 px-3 py-1.5" variant="secondary" type="button" onclick={() => { selectedIncident = incident; editingUpdate = null; publishOpen = true; }}>Publish update</Button></div>{#if incident.readiness.requires_public_update}<p class="mt-3 text-sm font-bold text-wg-status-degraded-foreground text-wg-status-degraded-foreground">This open incident has no public update yet.</p>{/if}{#if incident.updates.length > 0}<ol class="mt-4 grid gap-3 p-0">{#each incident.updates as update (update.id)}<li class="list-none rounded-lg bg-wg-surface-muted p-3"><div class="flex flex-wrap items-center justify-between gap-2"><p class="text-sm font-bold">{updateStatusLabel(update.status)}{#if update.is_automatic}<Badge variant="neutral" class="ml-2 rounded-full px-2 py-0.5 leading-normal font-normal">Automatic</Badge>{/if}{#if update.suppressed_at}<Badge variant="neutral" class="ml-2 rounded-full px-2 py-0.5 leading-normal font-normal">Suppressed</Badge>{/if}</p>{#if update.is_automatic && !update.suppressed_at}<div class="flex flex-wrap gap-2"><Button class="min-h-10 px-3 py-1.5" variant="secondary" type="button" disabled={Boolean(suppressingUpdateId)} onclick={() => { selectedIncident = incident; editingUpdate = update; publishOpen = true; }}>Edit</Button><Button class="min-h-10 px-3 py-1.5" variant="danger" type="button" loading={suppressingUpdateId === update.id} disabled={publishingUpdate} onclick={() => suppressIncidentUpdate(incident, update)}>Suppress</Button></div>{/if}</div><p class="mt-1 text-sm leading-5 text-wg-text-muted">{update.message}</p><p class="mt-1 text-xs text-wg-text-muted">{dateTime(update.published_at)}</p></li>{/each}</ol>{/if}</Surface>{/each}</div>{:else}<EmptyDescription class="text-sm leading-6 text-wg-text-muted">No incidents are associated with these components.</EmptyDescription>{/if}</Card></section>
</PageContainer>

<Dialog bind:open={announcementOpen} title={announcement ? "Edit announcement" : "Publish announcement"} description={announcement ? "Update the visible announcement without sending another email." : "Publish a visible update without opening an incident."}>{#if statusPage.publication.is_public}<form class="grid gap-5" onsubmit={saveAnnouncement} novalidate><Field label="Title" required><Input name="title" maxlength={120} required value={announcement?.title ?? ""} /></Field><Field label="Message" required><Textarea class="min-h-32" name="message" maxlength={2000} required value={announcement?.message ?? ""} /></Field>{#if !announcement}<input name="notify_subscribers" type="hidden" value="0" /><Label class="flex items-start gap-3 rounded-xl border border-wg-border p-3 text-sm"><Checkbox class="mt-1" name="notify_subscribers" value="1" /><span><span class="block font-bold">Notify verified subscribers</span><span class="mt-1 block leading-5 text-wg-text-muted">Send this announcement once to confirmed email subscribers.</span></span></Label>{/if}<Button type="submit" loading={publishingAnnouncement}>{announcement ? "Save announcement" : "Publish announcement"}</Button></form>{/if}</Dialog>

<Dialog bind:open={publishOpen} title={editingUpdate ? "Edit incident update" : "Publish incident update"} description={selectedIncident ? `${editingUpdate ? "Edit the customer-facing message for" : "Share an update for"} ${selectedIncident.monitoring.name}.` : ""}>{#if selectedIncident}<form class="grid gap-5" onsubmit={publishIncidentUpdate} novalidate><Field label="Status" required><Select name="status" required><option value="investigating" selected={editingUpdate?.status === "investigating"}>Investigating</option><option value="identified" selected={editingUpdate?.status === "identified"}>Identified</option><option value="monitoring" selected={editingUpdate?.status === "monitoring"}>Monitoring</option><option value="resolved" selected={editingUpdate?.status === "resolved"}>Resolved</option></Select></Field><Field label="Message" required><Textarea class="min-h-32" name="message" required value={editingUpdate?.message ?? ""} /></Field><Button type="submit" loading={publishingUpdate}>{editingUpdate ? "Save update" : "Publish update"}</Button></form>{/if}</Dialog>
