<script lang="ts">
    import { localized } from "#lib/i18n/localize.ts";
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { Label } from "#lib/components/ui/label/index.ts";
    import * as Alert from "#lib/components/ui/alert/index.ts";
    import { invalidateAll } from "$app/navigation";
    import { page } from "$app/state";
    import { requestFirstPartyApi, FirstPartyApiError } from "#lib/api/client.ts";
    import { translate } from "#lib/i18n/localize.ts";
    import Button from "#lib/components/Button.svelte";
    import SettingsSection from "#lib/components/SettingsSection.svelte";
    import Checkbox from "#lib/components/Checkbox.svelte";
    import Field from "#lib/components/Field.svelte";
    import Input from "#lib/components/Input.svelte";
    import MutationForm from "#lib/components/MutationForm.svelte";
    import Select from "#lib/components/Select.svelte";
    import { notificationChannelLabel } from "#lib/notification-channels.ts";
    import { appRoutes } from "#lib/routes.ts";
    import type { NotificationSettings } from "./+page.server";

    interface Props { data: { settings: NotificationSettings }; }
    interface TestResult { channel: string; tested: boolean; }

    const frequencyOptions = ["daily", "weekly", "monthly"] as const;
    const quietHourChannels = ["email", "slack", "telegram", "discord", "teams", "webhook", "mobile_push"];
    const t = (value: string): string => translate(value, page.data.locale, page.data.messages);
    let { data }: Props = $props();
    let testingChannel = $state<string | null>(null);
    let testMessage = $state("");
    let testError = $state("");

    function refreshSettings(): void { window.location.reload(); }
    function configured(channel: string): boolean {
        const settings = data.settings.notification_channels[channel];
        if (!settings) return false;
        return channel === "email" ? settings.verified === true : Boolean(settings.webhook_url || settings.bot_token || settings.url || settings.chat_id);
    }

    async function testChannel(channel: string): Promise<void> {
        testingChannel = channel;
        testMessage = "";
        testError = "";

        try {
            const result = await requestFirstPartyApi<TestResult>(`/api/profile/notification-settings/${channel}/test`, { method: "POST" });
            testMessage = localized(":channel test notification sent.", { channel: notificationChannelLabel(result.data.channel) }, page.data.locale, page.data.messages);
            await invalidateAll();
        } catch (error) {
            testError = error instanceof FirstPartyApiError ? error.message : "The test notification could not be sent.";
        } finally {
            testingChannel = null;
        }
    }

    const emailChannel = $derived(data.settings.notification_channels.email ?? { enabled: false, verified: false });
</script>

<svelte:head><title>Notification settings | WebGuard</title></svelte:head>

<PageContainer width="narrow">
    <PageHeader title="Notification settings" description="Choose where WebGuard should send alerts. Monitor-specific channel selection remains available on each monitoring." back={{ href: appRoutes.profile, label: t("Profile settings") }} />

    <nav class="wg-bar sticky top-0 z-20 -mx-4 mb-4 flex gap-2 overflow-x-auto border-b px-4 py-2 sm:mx-0 sm:rounded-md sm:px-2" aria-label={t("Notification settings sections")}>
        {#each [["settings-quiet-hours", "Quiet hours"], ["settings-channels", "Alert channels"], ["settings-summaries", "Email summaries"]] as [id, label]}
            <a class="shrink-0 rounded-md px-2.5 py-1.5 text-sm text-wg-text-muted no-underline hover:bg-wg-surface-selected hover:text-wg-text focus-visible:outline-2 focus-visible:outline-wg-focus" href={`#${id}`}>{t(label)}</a>
        {/each}
    </nav>

    <MutationForm action="/api/profile/notification-settings" method="PATCH" submitLabel="Save notification settings" submitAlign="end" successMessage="Notification settings saved. Refreshing…" onSuccess={refreshSettings}>
        <div class="grid gap-4">
            <SettingsSection id="settings-quiet-hours" title={t("Quiet hours")} description={t("Defer non-critical alerts and receive them after quiet hours end.")}>
                <div class="grid gap-4 sm:grid-cols-2">
                    <Label class="flex min-h-11 items-center gap-2 text-sm font-bold"><Checkbox name="quiet_hours[enabled]" value="1" checked={data.settings.quiet_hours.enabled} /> {t("Enable quiet hours")}</Label>
                    <Field label={t("Timezone (IANA)")}><Input name="quiet_hours[timezone]" value={data.settings.quiet_hours.timezone} placeholder="Europe/Berlin" /></Field>
                    <Field label={t("Start time")}><Input name="quiet_hours[starts_at]" type="time" value={data.settings.quiet_hours.starts_at} /></Field>
                    <Field label={t("End time")}><Input name="quiet_hours[ends_at]" type="time" value={data.settings.quiet_hours.ends_at} /></Field>
                    <fieldset class="grid gap-2 sm:col-span-2">
                        <legend class="text-sm font-bold">{t("Channels (leave all unchecked for every channel)")}</legend>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                            {#each quietHourChannels as channel}
                                <Label class="flex min-h-11 items-center gap-2 text-sm"><Checkbox name="quiet_hours[channels][]" value={channel} checked={data.settings.quiet_hours.channels.includes(channel)} /> {t(notificationChannelLabel(channel))}</Label>
                            {/each}
                        </div>
                    </fieldset>
                    <p class="text-sm leading-5 text-wg-text-muted sm:col-span-2">{t("Critical incidents and escalation alerts always bypass quiet hours. Deferred alerts are delivered after the schedule ends.")}</p>
                </div>
            </SettingsSection>
            <SettingsSection id="settings-channels" title="Alert channels" description="Enable a channel and add its delivery details. You can send a test without enabling it.">
                <div class="grid gap-4">
                    <section class="grid gap-3 border-b border-wg-border pb-4 last:border-b-0">
                        <input type="hidden" name="notification_channels[email][enabled]" value="0" />
                        <div class="flex flex-wrap items-start justify-between gap-3 sm:flex-nowrap"><div class="min-w-0"><h2 class="m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-bold">Email<span class="text-xs font-medium text-wg-text-muted">{t(emailChannel.enabled ? "Enabled" : "Disabled")} · {t(emailChannel.verified ? "Configured" : "Not configured")}</span></h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">Send alerts to your verified account email address.</p></div><div class="flex shrink-0 items-center gap-3"><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name="notification_channels[email][enabled]" value="1" checked={emailChannel.enabled} disabled={!emailChannel.verified} /> {t("Enabled")}</Label><Button type="button" variant="secondary" loading={testingChannel === "email"} disabled={!emailChannel.verified} onclick={() => testChannel("email")}>{t("Send test")}</Button></div></div>
                        <div>
                            <div>
                                <p class="text-sm font-bold">Recipient</p>
                                <p class="mt-1 text-sm break-all">{emailChannel.address ?? ""}</p>
                                {#if !emailChannel.verified}<p class="mt-2 text-sm text-wg-text-muted">Verify your account email address before enabling email alerts. <a class="font-bold text-wg-text" href={appRoutes.profile}>Profile settings</a></p>{/if}
                            </div>
                        </div>
                    </section>

                    <section class="grid gap-3 border-b border-wg-border pb-4 last:border-b-0">
                        <div class="flex flex-wrap items-start justify-between gap-3 sm:flex-nowrap"><div class="min-w-0"><h2 class="m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-bold">Slack<span class="text-xs font-medium text-wg-text-muted">{t(data.settings.notification_channels.slack.enabled ? "Enabled" : "Disabled")} · {t(configured("slack") ? "Configured" : "Not configured")}</span></h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">Use a Slack Incoming Webhook URL.</p></div><div class="flex shrink-0 items-center gap-3"><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name="notification_channels[slack][enabled]" value="1" checked={data.settings.notification_channels.slack.enabled} /> {t("Enabled")}</Label><Button type="button" variant="secondary" loading={testingChannel === "slack"} onclick={() => testChannel("slack")}>{t("Send test")}</Button></div></div>
                        <div><Field label="Webhook URL"><Input name="notification_channels[slack][webhook_url]" type="password" autocomplete="off" value={data.settings.notification_channels.slack.webhook_url ?? ""} placeholder="https://hooks.slack.com/services/..." /></Field></div>
                    </section>

                    <section class="grid gap-3 border-b border-wg-border pb-4 last:border-b-0">
                        <div class="flex flex-wrap items-start justify-between gap-3 sm:flex-nowrap"><div class="min-w-0"><h2 class="m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-bold">Telegram<span class="text-xs font-medium text-wg-text-muted">{t(data.settings.notification_channels.telegram.enabled ? "Enabled" : "Disabled")} · {t(configured("telegram") ? "Configured" : "Not configured")}</span></h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">Provide a bot token and the target chat ID.</p></div><div class="flex shrink-0 items-center gap-3"><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name="notification_channels[telegram][enabled]" value="1" checked={data.settings.notification_channels.telegram.enabled} /> {t("Enabled")}</Label><Button type="button" variant="secondary" loading={testingChannel === "telegram"} onclick={() => testChannel("telegram")}>{t("Send test")}</Button></div></div>
                        <div class="grid gap-4 sm:grid-cols-2"><Field label="Bot token"><Input name="notification_channels[telegram][bot_token]" type="password" value={data.settings.notification_channels.telegram.bot_token ?? ""} autocomplete="off" /></Field><Field label="Chat ID"><Input name="notification_channels[telegram][chat_id]" value={data.settings.notification_channels.telegram.chat_id ?? ""} /></Field></div>
                    </section>

                    <section class="grid gap-3 border-b border-wg-border pb-4 last:border-b-0">
                        <div class="flex flex-wrap items-start justify-between gap-3 sm:flex-nowrap"><div class="min-w-0"><h2 class="m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-bold">Discord<span class="text-xs font-medium text-wg-text-muted">{t(data.settings.notification_channels.discord.enabled ? "Enabled" : "Disabled")} · {t(configured("discord") ? "Configured" : "Not configured")}</span></h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">Use a Discord webhook URL.</p></div><div class="flex shrink-0 items-center gap-3"><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name="notification_channels[discord][enabled]" value="1" checked={data.settings.notification_channels.discord.enabled} /> {t("Enabled")}</Label><Button type="button" variant="secondary" loading={testingChannel === "discord"} onclick={() => testChannel("discord")}>{t("Send test")}</Button></div></div>
                        <div><Field label="Webhook URL"><Input name="notification_channels[discord][webhook_url]" type="password" autocomplete="off" value={data.settings.notification_channels.discord.webhook_url ?? ""} placeholder="https://discord.com/api/webhooks/..." /></Field></div>
                    </section>

                    <section class="grid gap-3 border-b border-wg-border pb-4 last:border-b-0">
                        <div class="flex flex-wrap items-start justify-between gap-3 sm:flex-nowrap"><div class="min-w-0"><h2 class="m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-bold">Microsoft Teams<span class="text-xs font-medium text-wg-text-muted">{t(data.settings.notification_channels.teams.enabled ? "Enabled" : "Disabled")} · {t(configured("teams") ? "Configured" : "Not configured")}</span></h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">Use a Microsoft Teams incoming webhook URL.</p></div><div class="flex shrink-0 items-center gap-3"><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name="notification_channels[teams][enabled]" value="1" checked={data.settings.notification_channels.teams.enabled} /> {t("Enabled")}</Label><Button type="button" variant="secondary" loading={testingChannel === "teams"} onclick={() => testChannel("teams")}>{t("Send test")}</Button></div></div>
                        <div><Field label="Webhook URL"><Input name="notification_channels[teams][webhook_url]" type="password" autocomplete="off" value={data.settings.notification_channels.teams.webhook_url ?? ""} placeholder="https://..." /></Field></div>
                    </section>

                    <section class="grid gap-3 border-b border-wg-border pb-4 last:border-b-0">
                        <div class="flex flex-wrap items-start justify-between gap-3 sm:flex-nowrap"><div class="min-w-0"><h2 class="m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-bold">Webhook<span class="text-xs font-medium text-wg-text-muted">{t(data.settings.notification_channels.webhook.enabled ? "Enabled" : "Disabled")} · {t(configured("webhook") ? "Configured" : "Not configured")}</span></h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">Send the notification payload to a custom HTTP endpoint.</p></div><div class="flex shrink-0 items-center gap-3"><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name="notification_channels[webhook][enabled]" value="1" checked={data.settings.notification_channels.webhook.enabled} /> {t("Enabled")}</Label><Button type="button" variant="secondary" loading={testingChannel === "webhook"} onclick={() => testChannel("webhook")}>{t("Send test")}</Button></div></div>
                        <div><Field label="Webhook URL"><Input name="notification_channels[webhook][url]" type="password" autocomplete="off" value={data.settings.notification_channels.webhook.url ?? ""} placeholder="https://example.com/webhook" /></Field></div>
                    </section>
                </div>
                {#if testMessage}<Alert.Root class="mt-4" role="status"><Alert.Description>{testMessage}</Alert.Description></Alert.Root>{/if}
                {#if testError}<Alert.Root variant="destructive" class="mt-4"><Alert.Description>{testError}</Alert.Description></Alert.Root>{/if}
            </SettingsSection>

            <SettingsSection id="settings-summaries" title="Email summaries" description="Choose the cadence for digest and unread-message reminder emails.">
                <div class="grid gap-8 sm:grid-cols-2">
                    <section class="grid min-w-0 content-between gap-4"><input type="hidden" name="monitoring_digest_enabled" value="0" /><Label class="flex items-start gap-3 text-sm font-bold"><Checkbox class="mt-1" name="monitoring_digest_enabled" value="1" checked={data.settings.monitoring_digest_enabled} /><span>Enable monitoring digest by email</span></Label><Field label="Time window"><Select name="monitoring_digest_frequency" value={data.settings.monitoring_digest_frequency}>{#each frequencyOptions as frequency}<option value={frequency}>{frequency[0].toUpperCase() + frequency.slice(1)}</option>{/each}</Select></Field></section>
                    <section class="grid min-w-0 content-between gap-4"><input type="hidden" name="unread_notifications_reminder_enabled" value="0" /><Label class="flex items-start gap-3 text-sm font-bold"><Checkbox class="mt-1" name="unread_notifications_reminder_enabled" value="1" checked={data.settings.unread_notifications_reminder_enabled} /><span>Enable email reminders for unread messages</span></Label><Field label="Interval"><Select name="unread_notifications_reminder_frequency" value={data.settings.unread_notifications_reminder_frequency}>{#each frequencyOptions as frequency}<option value={frequency}>{frequency === "weekly" ? "Every 7 days" : frequency[0].toUpperCase() + frequency.slice(1)}</option>{/each}</Select></Field></section>
                </div>
            </SettingsSection>
        </div>
    </MutationForm>
</PageContainer>
