<script lang="ts">
    import { Card as Surface } from "#lib/components/ui/card/index.ts";
    import { Label } from "#lib/components/ui/label/index.ts";
    import * as Alert from "#lib/components/ui/alert/index.ts";
    import { invalidateAll } from "$app/navigation";
    import { page } from "$app/state";
    import { requestFirstPartyApi, FirstPartyApiError } from "#lib/api/client.ts";
    import { translate } from "#lib/i18n/localize.ts";
    import Button from "#lib/components/Button.svelte";
    import Card from "#lib/components/Card.svelte";
    import Checkbox from "#lib/components/Checkbox.svelte";
    import Field from "#lib/components/Field.svelte";
    import Input from "#lib/components/Input.svelte";
    import MutationForm from "#lib/components/MutationForm.svelte";
    import Select from "#lib/components/Select.svelte";
    import { notificationChannelLabel } from "#lib/notification-channels.ts";
    import { appRoutes } from "#lib/routes.ts";
    import type { NotificationSettings } from "./+page.server";

    interface Props { data: { settings: NotificationSettings; phone: { verified: boolean; last_four: string | null } }; }
    interface TestResult { channel: string; tested: boolean; }

    const frequencyOptions = ["daily", "weekly", "monthly"] as const;
    const quietHourChannels = ["email", "slack", "telegram", "discord", "teams", "webhook", "mobile_push", "sms", "voice"];
    const t = (value: string): string => translate(value, page.data.locale, page.data.messages);
    let { data }: Props = $props();
    let testingChannel = $state<string | null>(null);
    let testMessage = $state("");
    let testError = $state("");
    let phoneNumber = $state("");
    let verificationCode = $state("");
    let phoneMessage = $state("");
    let phoneError = $state("");
    let phoneBusy = $state(false);

    async function phoneAction(action: "send" | "confirm" | "remove"): Promise<void> {
        phoneBusy = true; phoneError = ""; phoneMessage = "";
        try {
            const response = await requestFirstPartyApi<{ verified?: boolean; sent?: boolean }>(`/api/profile/phone-number${action === "confirm" ? "/confirm" : ""}`, {
                method: action === "remove" ? "DELETE" : "POST",
                body: action === "send" ? JSON.stringify({ phone: phoneNumber }) : action === "confirm" ? JSON.stringify({ code: verificationCode }) : undefined,
            });
            phoneMessage = action === "send" ? t("Verification code sent.") : action === "confirm" ? t("Phone number verified.") : t("Phone number removed.");
            await invalidateAll();
        } catch (error) { phoneError = error instanceof FirstPartyApiError ? error.message : t("Phone number could not be updated."); }
        finally { phoneBusy = false; }
    }

    function refreshSettings(): void { window.location.reload(); }

    async function testChannel(channel: string): Promise<void> {
        testingChannel = channel;
        testMessage = "";
        testError = "";

        try {
            const result = await requestFirstPartyApi<TestResult>(`/api/profile/notification-settings/${channel}/test`, { method: "POST" });
            testMessage = `${notificationChannelLabel(result.data.channel)} test notification sent.`;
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

<main class="mx-auto w-[min(58rem,calc(100%_-_2rem))] py-6 sm:py-12">
    <header class="mb-8">
        <a class="text-sm font-bold text-wg-accent no-underline hover:underline" href={appRoutes.profile}>← Profile settings</a>
        <p class="mt-5 mb-0 text-sm font-semibold text-wg-text-muted">Notifications</p>
        <h1 class="mt-2 text-[clamp(2rem,6vw,3rem)] leading-[1.1] font-bold">Notification settings</h1>
        <p class="mt-3 max-w-2xl leading-6 text-wg-text-muted">Choose where WebGuard should send alerts. Monitor-specific channel selection remains available on each monitoring.</p>
    </header>

    <MutationForm action="/api/profile/notification-settings" method="PATCH" submitLabel="Save notification settings" successMessage="Notification settings saved. Refreshing…" onSuccess={refreshSettings}>
        <div class="grid gap-6">
            <Card title={t("Quiet hours")} description={t("Defer non-critical alerts and receive them after quiet hours end.")}>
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
            </Card>
            <Card title={t("Phone notifications")} description={t("Verify a phone number before enabling SMS or voice alerts.")}>
                {#if data.phone.verified}
                    <p class="text-sm">{t("Verified number ending in")} <span>{data.phone.last_four}</span></p>
                    <Button type="button" variant="secondary" loading={phoneBusy} onclick={() => phoneAction("remove")}>{t("Remove number")}</Button>
                {:else}
                    <div class="grid gap-4 sm:grid-cols-[1fr_auto] sm:items-end"><Field label={t("Phone number")}><Input bind:value={phoneNumber} type="tel" autocomplete="tel" placeholder="+14155552671" /></Field><Button type="button" variant="secondary" loading={phoneBusy} onclick={() => phoneAction("send")}>{t("Send code")}</Button></div>
                    <div class="mt-4 grid gap-4 sm:grid-cols-[1fr_auto] sm:items-end"><Field label={t("Verification code")}><Input bind:value={verificationCode} inputmode="numeric" autocomplete="one-time-code" maxlength="6" /></Field><Button type="button" loading={phoneBusy} onclick={() => phoneAction("confirm")}>{t("Verify number")}</Button></div>
                {/if}
                {#if phoneMessage}<p role="status" class="mt-3 text-sm">{phoneMessage}</p>{/if}{#if phoneError}<p role="alert" class="mt-3 text-sm text-destructive">{phoneError}</p>{/if}
            </Card>
            <Card title="Alert channels" description="Enable a channel and add its delivery details. You can send a test without enabling it.">
                <div class="grid gap-4">
                    <Surface as="section" variant="inset" class="overflow-visible rounded-xl border-wg-border bg-wg-surface-muted p-4 shadow-none">
                        <input type="hidden" name="notification_channels[email][enabled]" value="0" />
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="text-base font-bold">Email</h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">Send alerts to your verified account email address.</p></div><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name="notification_channels[email][enabled]" value="1" checked={emailChannel.enabled} disabled={!emailChannel.verified} /> Enabled</Label></div>
                        <div class="mt-4 grid gap-4 sm:grid-cols-[1fr_auto] sm:items-end">
                            <div>
                                <p class="text-sm font-bold">Recipient</p>
                                <p class="mt-1 text-sm break-all">{emailChannel.address ?? ""}</p>
                                {#if !emailChannel.verified}<p class="mt-2 text-sm text-wg-text-muted">Verify your account email address before enabling email alerts. <a class="font-bold text-wg-accent" href={appRoutes.profile}>Profile settings</a></p>{/if}
                            </div>
                            <Button type="button" variant="secondary" loading={testingChannel === "email"} disabled={!emailChannel.verified} onclick={() => testChannel("email")}>Send test</Button>
                        </div>
                    </Surface>

                    {#each ["sms", "voice"] as channel}
                        <Surface as="section" variant="inset" class="overflow-visible rounded-xl border-wg-border bg-wg-surface-muted p-4 shadow-none">
                            <input type="hidden" name={`notification_channels[${channel}][enabled]`} value="0" />
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="text-base font-bold">{channel === "sms" ? "SMS" : t("Voice call")}</h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">{channel === "sms" ? t("Send incident alerts by text message.") : t("Receive a call and acknowledge an incident by pressing 1.")}</p></div><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name={`notification_channels[${channel}][enabled]`} value="1" checked={data.settings.notification_channels[channel]?.enabled ?? false} disabled={!data.phone.verified} /> Enabled</Label></div>
                            {#if !data.phone.verified}<p class="mt-2 text-sm text-wg-text-muted">{t("Verify a phone number above before enabling this channel.")}</p>{:else}<div class="mt-3"><Button type="button" variant="secondary" loading={testingChannel === channel} onclick={() => testChannel(channel)}>Send test</Button></div>{/if}
                        </Surface>
                    {/each}

                    <Surface as="section" variant="inset" class="overflow-visible rounded-xl border-wg-border bg-wg-surface-muted p-4 shadow-none">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="text-base font-bold">Slack</h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">Use a Slack Incoming Webhook URL.</p></div><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name="notification_channels[slack][enabled]" value="1" checked={data.settings.notification_channels.slack.enabled} /> Enabled</Label></div>
                        <div class="mt-4 grid gap-4 sm:grid-cols-[1fr_auto]"><Field label="Webhook URL"><Input name="notification_channels[slack][webhook_url]" type="url" value={data.settings.notification_channels.slack.webhook_url ?? ""} placeholder="https://hooks.slack.com/services/..." /></Field><Button type="button" variant="secondary" loading={testingChannel === "slack"} onclick={() => testChannel("slack")}>Send test</Button></div>
                    </Surface>

                    <Surface as="section" variant="inset" class="overflow-visible rounded-xl border-wg-border bg-wg-surface-muted p-4 shadow-none">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="text-base font-bold">Telegram</h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">Provide a bot token and the target chat ID.</p></div><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name="notification_channels[telegram][enabled]" value="1" checked={data.settings.notification_channels.telegram.enabled} /> Enabled</Label></div>
                        <div class="mt-4 grid gap-4 sm:grid-cols-2"><Field label="Bot token"><Input name="notification_channels[telegram][bot_token]" type="password" value={data.settings.notification_channels.telegram.bot_token ?? ""} autocomplete="off" /></Field><Field label="Chat ID"><Input name="notification_channels[telegram][chat_id]" value={data.settings.notification_channels.telegram.chat_id ?? ""} /></Field></div>
                        <div class="mt-4"><Button type="button" variant="secondary" loading={testingChannel === "telegram"} onclick={() => testChannel("telegram")}>Send test</Button></div>
                    </Surface>

                    <Surface as="section" variant="inset" class="overflow-visible rounded-xl border-wg-border bg-wg-surface-muted p-4 shadow-none">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="text-base font-bold">Discord</h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">Use a Discord webhook URL.</p></div><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name="notification_channels[discord][enabled]" value="1" checked={data.settings.notification_channels.discord.enabled} /> Enabled</Label></div>
                        <div class="mt-4 grid gap-4 sm:grid-cols-[1fr_auto]"><Field label="Webhook URL"><Input name="notification_channels[discord][webhook_url]" type="url" value={data.settings.notification_channels.discord.webhook_url ?? ""} placeholder="https://discord.com/api/webhooks/..." /></Field><Button type="button" variant="secondary" loading={testingChannel === "discord"} onclick={() => testChannel("discord")}>Send test</Button></div>
                    </Surface>

                    <Surface as="section" variant="inset" class="overflow-visible rounded-xl border-wg-border bg-wg-surface-muted p-4 shadow-none">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="text-base font-bold">Microsoft Teams</h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">Use a Microsoft Teams incoming webhook URL.</p></div><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name="notification_channels[teams][enabled]" value="1" checked={data.settings.notification_channels.teams.enabled} /> Enabled</Label></div>
                        <div class="mt-4 grid gap-4 sm:grid-cols-[1fr_auto]"><Field label="Webhook URL"><Input name="notification_channels[teams][webhook_url]" type="url" value={data.settings.notification_channels.teams.webhook_url ?? ""} placeholder="https://..." /></Field><Button type="button" variant="secondary" loading={testingChannel === "teams"} onclick={() => testChannel("teams")}>Send test</Button></div>
                    </Surface>

                    <Surface as="section" variant="inset" class="overflow-visible rounded-xl border-wg-border bg-wg-surface-muted p-4 shadow-none">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="text-base font-bold">Webhook</h2><p class="mt-1 text-sm leading-5 text-wg-text-muted">Send the notification payload to a custom HTTP endpoint.</p></div><Label class="flex items-center gap-2 text-sm font-bold"><Checkbox name="notification_channels[webhook][enabled]" value="1" checked={data.settings.notification_channels.webhook.enabled} /> Enabled</Label></div>
                        <div class="mt-4 grid gap-4 sm:grid-cols-[1fr_auto]"><Field label="Webhook URL"><Input name="notification_channels[webhook][url]" type="url" value={data.settings.notification_channels.webhook.url ?? ""} placeholder="https://example.com/webhook" /></Field><Button type="button" variant="secondary" loading={testingChannel === "webhook"} onclick={() => testChannel("webhook")}>Send test</Button></div>
                    </Surface>
                </div>
                {#if testMessage}<Alert.Root class="mt-4" role="status"><Alert.Description>{testMessage}</Alert.Description></Alert.Root>{/if}
                {#if testError}<Alert.Root variant="destructive" class="mt-4"><Alert.Description>{testError}</Alert.Description></Alert.Root>{/if}
            </Card>

            <Card title="Email summaries" description="Choose the cadence for digest and unread-message reminder emails.">
                <div class="grid gap-6 sm:grid-cols-2">
                    <section class="grid content-start gap-4"><Label class="flex items-start gap-3 text-sm font-bold"><Checkbox class="mt-1" name="monitoring_digest_enabled" value="1" checked={data.settings.monitoring_digest_enabled} /><span>Enable monitoring digest by email</span></Label><Field label="Time window"><Select name="monitoring_digest_frequency" value={data.settings.monitoring_digest_frequency}>{#each frequencyOptions as frequency}<option value={frequency}>{frequency[0].toUpperCase() + frequency.slice(1)}</option>{/each}</Select></Field></section>
                    <section class="grid content-start gap-4"><Label class="flex items-start gap-3 text-sm font-bold"><Checkbox class="mt-1" name="unread_notifications_reminder_enabled" value="1" checked={data.settings.unread_notifications_reminder_enabled} /><span>Enable email reminders for unread messages</span></Label><Field label="Interval"><Select name="unread_notifications_reminder_frequency" value={data.settings.unread_notifications_reminder_frequency}>{#each frequencyOptions as frequency}<option value={frequency}>{frequency === "weekly" ? "Every 7 days" : frequency[0].toUpperCase() + frequency.slice(1)}</option>{/each}</Select></Field></section>
                </div>
            </Card>
        </div>
    </MutationForm>
</main>
