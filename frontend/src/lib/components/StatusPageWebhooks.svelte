<script lang="ts">
    import { onMount } from "svelte";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import { Label } from "#lib/components/ui/label/index.ts";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import Button from "#lib/components/Button.svelte";
    import Checkbox from "#lib/components/Checkbox.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import Field from "#lib/components/Field.svelte";
    import Input from "#lib/components/Input.svelte";
    import { formatDateTime } from "#lib/i18n/format.ts";
    import { translate } from "#lib/i18n/localize.ts";
    import { page } from "$app/state";

    interface Webhook {
        id: string;
        url_host: string | null;
        events: string[];
        enabled: boolean;
        disabled_at: string | null;
        last_delivered_at: string | null;
        last_status_code: number | null;
    }

    interface Props { statusPageId: string; isPublic: boolean; }

    const EVENTS = ["incident.created", "incident.updated", "incident.resolved", "maintenance.scheduled"] as const;
    const MAX_WEBHOOKS = 5;

    let { statusPageId, isPublic }: Props = $props();
    const t = (value: string): string => translate(value, page.data.locale, page.data.messages);
    const base = $derived(`/api/status-pages/${statusPageId}/webhooks`);
    let webhooks = $state<Webhook[]>([]);
    let loading = $state(true);
    let loadFailed = $state(false);
    let loadForbidden = $state(false);
    let busyId = $state<string | null>(null);
    let confirmDeleteId = $state<string | null>(null);
    let message = $state("");
    let failed = $state(false);
    let createOpen = $state(false);
    let creating = $state(false);
    let url = $state("");
    let selectedEvents = $state<string[]>([...EVENTS]);
    let errors = $state<Record<string, string[]>>({});
    let createdSecret = $state<string | null>(null);
    let secretOpen = $state(false);
    let copied = $state(false);

    async function load(): Promise<void> {
        loading = true;
        loadFailed = false;
        loadForbidden = false;
        try {
            webhooks = (await requestFirstPartyApi<Webhook[]>(base)).data;
        } catch (error) {
            if (error instanceof FirstPartyApiError && error.status === 403) {
                loadForbidden = true;
                return;
            }
            loadFailed = true;
        } finally {
            loading = false;
        }
    }

    onMount(load);

    function report(ok: boolean, text: string): void {
        failed = !ok;
        message = text;
    }

    function openCreate(): void {
        url = "";
        selectedEvents = [...EVENTS];
        errors = {};
        createOpen = true;
    }

    async function create(event: SubmitEvent): Promise<void> {
        event.preventDefault();
        if (creating) return;
        creating = true;
        errors = {};
        try {
            const response = await requestFirstPartyApi<Webhook & { secret: string }>(base, { method: "POST", body: JSON.stringify({ url, events: selectedEvents }) });
            createOpen = false;
            createdSecret = response.data.secret;
            copied = false;
            secretOpen = true;
            report(true, t("Webhook added."));
            await load();
        } catch (error) {
            if (error instanceof FirstPartyApiError) errors = error.errors;
            else errors = { url: [t("The webhook could not be added.")] };
        } finally { creating = false; }
    }

    async function copySecret(): Promise<void> {
        if (!createdSecret) return;
        try {
            await navigator.clipboard.writeText(createdSecret);
            copied = true;
        } catch { copied = false; }
    }

    function closeSecret(): void {
        createdSecret = null;
        secretOpen = false;
    }

    async function setEnabled(hook: Webhook, enabled: boolean): Promise<void> {
        busyId = hook.id;
        try {
            await requestFirstPartyApi(`${base}/${hook.id}`, { method: "PATCH", body: JSON.stringify({ enabled }) });
            report(true, enabled ? t("Webhook enabled.") : t("Webhook disabled."));
            await load();
        } catch { report(false, t("The webhook could not be updated.")); } finally { busyId = null; }
    }

    async function sendTest(hook: Webhook): Promise<void> {
        busyId = hook.id;
        try {
            const response = await requestFirstPartyApi<{ status_code: number }>(`${base}/${hook.id}/test`, { method: "POST" });
            report(response.data.status_code < 400, `${t("Test event sent. Endpoint answered with status")} ${response.data.status_code}.`);
        } catch (error) {
            report(false, error instanceof FirstPartyApiError && error.status === 422 && !isPublic
                ? t("Publish the status page before sending a test event.")
                : t("The test event could not be delivered."));
        } finally { busyId = null; }
    }

    async function remove(hook: Webhook): Promise<void> {
        busyId = hook.id;
        try {
            await requestFirstPartyApi(`${base}/${hook.id}`, { method: "DELETE" });
            confirmDeleteId = null;
            report(true, t("Webhook deleted."));
            await load();
        } catch { report(false, t("The webhook could not be deleted.")); } finally { busyId = null; }
    }
</script>

<div class="grid gap-4">
    {#if loading}
        <p class="m-0 text-sm text-wg-text-muted" role="status">{t("Loading webhooks…")}</p>
    {:else if loadForbidden}
        <p class="m-0 text-sm text-wg-text-muted" role="status">{t("You are not allowed to manage webhooks for this status page.")}</p>
    {:else if loadFailed}
        <Alert variant="destructive" role="alert" class="text-sm font-medium">{t("Webhooks could not be loaded.")} <Button type="button" variant="quiet" onclick={load}>{t("Try again")}</Button></Alert>
    {:else}
        {#if webhooks.length === 0}
            <p class="m-0 text-sm text-wg-text-muted">{t("No webhooks yet. Add an endpoint to receive signed incident and maintenance events.")}</p>
        {:else}
            <ul class="m-0 grid list-none gap-3 p-0">
                {#each webhooks as hook (hook.id)}
                    <li class="grid gap-3 rounded-xl border border-wg-border p-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <strong class="break-all">{hook.url_host}</strong>
                            <Badge variant={hook.enabled ? "healthy" : "danger"}>{hook.enabled ? t("Enabled") : t("Disabled")}</Badge>
                        </div>
                        <p class="m-0 text-sm text-wg-text-muted">{hook.events.join(", ")}</p>
                        <p class="m-0 text-sm text-wg-text-muted">
                            {#if !hook.enabled && hook.disabled_at}{t("Disabled after repeated delivery failures on")} {formatDateTime(hook.disabled_at, "")}. {/if}
                            {#if hook.last_delivered_at}{t("Last delivery")}: {formatDateTime(hook.last_delivered_at, "")}{#if hook.last_status_code} ({hook.last_status_code}){/if}{:else}{t("No deliveries yet.")}{/if}
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <Button class="min-h-10" type="button" variant="secondary" loading={busyId === hook.id} aria-label={`${hook.enabled ? t("Disable") : t("Enable")} ${hook.url_host}`} onclick={() => setEnabled(hook, !hook.enabled)}>{hook.enabled ? t("Disable") : t("Enable")}</Button>
                            <Button class="min-h-10" type="button" variant="secondary" loading={busyId === hook.id} disabled={!isPublic || !hook.enabled} aria-label={`${t("Send test event")} ${hook.url_host}`} onclick={() => sendTest(hook)}>{t("Send test event")}</Button>
                            {#if confirmDeleteId === hook.id}
                                <Button class="min-h-10" type="button" variant="danger" loading={busyId === hook.id} aria-label={`${t("Confirm delete")} ${hook.url_host}`} onclick={() => remove(hook)}>{t("Confirm delete")}</Button>
                                <Button class="min-h-10" type="button" variant="quiet" onclick={() => (confirmDeleteId = null)}>{t("Cancel")}</Button>
                            {:else}
                                <Button class="min-h-10" type="button" variant="danger" aria-label={`${t("Delete")} ${hook.url_host}`} onclick={() => (confirmDeleteId = hook.id)}>{t("Delete")}</Button>
                            {/if}
                        </div>
                    </li>
                {/each}
            </ul>
        {/if}
        <div>
            <Button class="min-h-10" type="button" variant="secondary" disabled={webhooks.length >= MAX_WEBHOOKS} onclick={openCreate}>{t("Add webhook")}</Button>
            {#if webhooks.length >= MAX_WEBHOOKS}<span class="ml-3 text-sm text-wg-text-muted">{t("A status page may have at most five webhooks.")}</span>{/if}
        </div>
    {/if}
    <div aria-live="polite" role="status">{#if message && !failed}<Alert variant="inline" class="text-sm font-medium text-wg-status-up-foreground text-wg-status-up-foreground">{message}</Alert>{/if}</div>
    {#if message && failed}<Alert variant="destructive" role="alert" class="text-sm font-medium">{message}</Alert>{/if}
</div>

<Dialog bind:open={createOpen} title={t("Add webhook")} description={t("Deliveries are signed with a secret that is shown once after saving.")}>
    <form class="grid gap-5" onsubmit={create} novalidate>
        <Field label={t("Endpoint URL")} hint={t("Must start with https:// and be reachable from the internet.")} error={errors.url?.[0]} required>
            <Input type="url" bind:value={url} placeholder="https://example.com/hooks/webguard" autocomplete="off" required />
        </Field>
        <fieldset class="m-0 grid gap-2 border-0 p-0">
            <legend class="mb-1 text-sm font-medium">{t("Events")}</legend>
            {#each EVENTS as eventName (eventName)}
                <Label class="flex min-h-10 items-center gap-3 text-sm"><Checkbox bind:group={selectedEvents} value={eventName} />{eventName}</Label>
            {/each}
            {#if errors.events?.[0]}<p class="m-0 text-sm text-wg-danger" role="alert">{errors.events[0]}</p>{/if}
        </fieldset>
        <Button class="min-h-10" type="submit" loading={creating} disabled={selectedEvents.length === 0}>{t("Add webhook")}</Button>
    </form>
</Dialog>

<Dialog bind:open={secretOpen} title={t("Copy your signing secret")} description={t("This secret is shown only once. Store it now to verify the X-WebGuard-Signature header.")} onclose={closeSecret}>
    <div class="grid gap-4">
        <Field label={t("Signing secret")}>
            <Input readonly value={createdSecret ?? ""} onfocus={(event) => event.currentTarget.select()} />
        </Field>
        <div class="flex flex-wrap gap-3">
            <Button type="button" variant="secondary" onclick={copySecret}>{t("Copy secret")}</Button>
            <Button type="button" onclick={closeSecret}>{t("I have stored the secret")}</Button>
        </div>
        <div aria-live="polite" role="status" class="text-sm">{#if copied}{t("Secret copied.")}{/if}</div>
    </div>
</Dialog>
