<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { Card as Surface } from "#lib/components/ui/card/index.ts";
    import { FieldLegend, FieldSet } from "#lib/components/ui/field/index.ts";
    import { Label } from "#lib/components/ui/label/index.ts";
    import { Button as UiButton } from "#lib/components/ui/button/index.ts";
    import * as Empty from "#lib/components/ui/empty/index.ts";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import { untrack } from "svelte";
    import { page } from "$app/state";
    import { interfaceLocales, publicLocales } from "#lib/i18n/locales.ts";
    import { translate } from "#lib/i18n/localize.ts";
    import Button from "#lib/components/Button.svelte";
    import SettingsSection from "#lib/components/SettingsSection.svelte";
    import Checkbox from "#lib/components/Checkbox.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import Field from "#lib/components/Field.svelte";
    import Input from "#lib/components/Input.svelte";
    import MutationForm from "#lib/components/MutationForm.svelte";
    import Select from "#lib/components/Select.svelte";
    import { appRoutes } from "#lib/routes.ts";
    import { formatDateTime } from "#lib/i18n/format.ts";
    import type { FirstPartySession } from "#lib/api/models.ts";

    interface ApiKeySummary { id: number; name: string; abilities: string[]; last_used_at: string | null; revoked_at: string | null; }
    interface CreatedApiKey { api_key: ApiKeySummary; token: string; }
    interface ConnectedApp { id: string; client_name: string | null; scopes: string[]; last_used_at: string | null; }
    interface Props { data: { session: FirstPartySession; apiKeys: ApiKeySummary[]; connectedApps: ConnectedApp[] }; }

    let { data }: Props = $props();
    let preferredLocale = $state(untrack(() => data.session.user.locale));
    let preferredMailLocale = $state(untrack(() => data.session.user.mail_locale ?? ""));
    let preferredFormatLocale = $state(untrack(() => data.session.user.format_locale ?? ""));
    let apiKeys = $state<ApiKeySummary[]>([]);
    let createOpen = $state(false);
    let revokeTarget = $state<ApiKeySummary | null>(null);
    let connectedApps = $state<ConnectedApp[]>([]);
    let disconnectTarget = $state<ConnectedApp | null>(null);
    let deleteOpen = $state(false);
    let revealedToken = $state<string | null>(null);
    const t = (value: string): string => translate(value, page.data.locale, page.data.messages);

    $effect(() => {
        apiKeys = data.apiKeys;
        connectedApps = data.connectedApps;
    });

    function refreshProfile(): void { window.location.reload(); }
    function revealCreatedApiKey(created: CreatedApiKey): void { apiKeys = [created.api_key, ...apiKeys]; revealedToken = created.token; createOpen = false; }
    function markApiKeyRevoked(apiKey: ApiKeySummary): void { apiKeys = apiKeys.map((candidate) => candidate.id === apiKey.id ? apiKey : candidate); revokeTarget = null; }
    function removeConnectedApp(): void { connectedApps = connectedApps.filter((app) => app.id !== disconnectTarget?.id); disconnectTarget = null; }
    function finishDeletion(): void { window.location.assign("/"); }
    function dateTime(value: string | null): string { return formatDateTime(value, "Never used"); }
    function abilityLabel(value: string): string {
        const labels: Record<string, string> = { "analytics:read": "Read analytics", "management:read": "Read management data", "management:write": "Write management data", "server-health:write": "Write server health" };
        return t(labels[value] ?? value);
    }
</script>

<svelte:head><title>Profile | WebGuard</title></svelte:head>

<PageContainer width="wide">
    <PageHeader title="Profile settings" description="Manage your account details, credentials, and security settings." />

    <nav class="wg-bar sticky top-0 z-20 -mx-4 mb-4 flex gap-2 overflow-x-auto border-b px-4 py-2 sm:mx-0 sm:rounded-md sm:px-2" aria-label={t("Profile sections")}>
        {#each [["profile-account", "Account information"], ["profile-language", "Language and regional formats"], ["profile-password", "Password"], ["profile-api-keys", "API keys"], ["profile-apps", "Connected apps"], ["profile-alerts", "Notification settings"], ["profile-delete", "Delete account"]] as [id, label]}
            <a class="shrink-0 rounded-md px-2.5 py-1.5 text-sm text-wg-text-muted no-underline hover:bg-wg-surface-selected hover:text-wg-text focus-visible:outline-2 focus-visible:outline-wg-focus" href={`#${id}`}>{t(label)}</a>
        {/each}
    </nav>

    <div class="grid gap-4">
        <SettingsSection id="profile-account" title="Account information" description="Changing your email requires verification again.">
            <MutationForm action="/api/profile" method="PATCH" submitLabel="Save changes" submitAlign="end" successMessage="Profile saved. Refreshing your session…" onSuccess={refreshProfile}>
                <div class="grid max-w-[36rem] gap-4">
                <Field label="Name" required><Input name="name" autocomplete="name" value={data.session.user.name} /></Field>
                <Field label="Email" required><Input name="email" type="email" autocomplete="email" value={data.session.user.email} /></Field>
                </div>
            </MutationForm>
        </SettingsSection>

        <SettingsSection id="profile-language" title="Language and regional formats" description="Choose the language and regional formats used throughout WebGuard.">
            <MutationForm action="/api/profile/preferences" method="PATCH" submitLabel="Save preferences" submitAlign="end" successMessage="Preferences saved. Refreshing your session…" onSuccess={refreshProfile}>
                <div class="grid max-w-[36rem] gap-4">
                <Field label="Language" hint="Choose the language used throughout the interface.">
                    <Select name="locale" bind:value={preferredLocale} required>
                        {#each interfaceLocales as locale (locale.value)}<option value={locale.value}>{locale.label}</option>{/each}
                    </Select>
                </Field>
                <Field label="Email language" hint="Choose the language of alert, digest, and reminder emails.">
                    <Select name="mail_locale" bind:value={preferredMailLocale}>
                        <option value="">Same as interface</option>
                        {#each publicLocales as locale (locale.value)}<option value={locale.value}>{locale.label}</option>{/each}
                    </Select>
                </Field>
                <Field label="Number, date and time format" hint="Choose how numbers, currencies, dates and times are displayed. This can differ from the interface language.">
                    <Select name="format_locale" bind:value={preferredFormatLocale}>
                        <option value="">Use language default</option>
                        <option value="de-DE">German (Germany) · 1.234,56</option>
                        <option value="en-GB">English (United Kingdom) · 1,234.56</option>
                        <option value="en-US">English (United States) · 1,234.56</option>
                        <option value="fr-FR">French (France) · 1 234,56</option>
                        <option value="es-ES">Spanish (Spain) · 1.234,56</option>
                        <option value="it-IT">Italian (Italy) · 1.234,56</option>
                        <option value="pt-BR">Portuguese (Brazil) · 1.234,56</option>
                    </Select>
                </Field>
                </div>
            </MutationForm>
        </SettingsSection>

        <SettingsSection id="profile-password" title="Password" description="Use your current password to confirm this security-sensitive change.">
            <MutationForm action="/api/profile/password" method="PUT" submitLabel="Update password" submitAlign="end" successMessage="Password updated.">
                <div class="grid max-w-[36rem] gap-4">
                <Field label="Current password" required><Input name="current_password" type="password" autocomplete="current-password" /></Field>
                <Field label="New password" required><Input name="password" type="password" autocomplete="new-password" /></Field>
                <Field label="Confirm new password" required><Input name="password_confirmation" type="password" autocomplete="new-password" /></Field>
                </div>
            </MutationForm>
        </SettingsSection>

        <SettingsSection id="profile-api-keys" title="API keys" description="Create scoped credentials for supported WebGuard integrations.">
            {#snippet actions()}<Button onclick={() => (createOpen = true)}>Create API key</Button>{/snippet}
            {#if apiKeys.length === 0}<Empty.Root class="items-start border-0 p-0 text-left"><Empty.Description>No API keys have been created.</Empty.Description></Empty.Root>{:else}<Surface variant="default" class="divide-y divide-wg-border overflow-visible">{#each apiKeys as apiKey (apiKey.id)}<article class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"><div><p class="m-0 font-bold">{apiKey.name}</p><p class="mt-1 text-sm text-wg-text-muted">{apiKey.abilities.map(abilityLabel).join(", ")} · {dateTime(apiKey.last_used_at)}</p></div>{#if apiKey.revoked_at}<Badge variant="secondary">Revoked</Badge>{:else}<Button variant="danger" onclick={() => (revokeTarget = apiKey)}>Revoke</Button>{/if}</article>{/each}</Surface>{/if}
        </SettingsSection>

        <SettingsSection id="profile-apps" title="Connected apps" description="Applications you authorized to use WebGuard through MCP.">
            {#if connectedApps.length === 0}<Empty.Root class="items-start border-0 p-0 text-left"><Empty.Description>{t("No applications are connected.")}</Empty.Description></Empty.Root>{:else}<Surface variant="default" class="divide-y divide-wg-border overflow-visible">{#each connectedApps as app (app.id)}<article class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"><div><p class="m-0 font-bold">{app.client_name ?? "Unknown application"}</p><p class="mt-1 text-sm text-wg-text-muted">{app.scopes.join(", ")} · {dateTime(app.last_used_at)}</p></div><Button variant="danger" onclick={() => (disconnectTarget = app)}>Disconnect</Button></article>{/each}</Surface>{/if}
        </SettingsSection>

        <SettingsSection id="profile-alerts" title="Notification settings" description="Configure alert channels, monitoring digests, and unread-message reminders.">
            {#snippet actions()}<UiButton variant="ghost" class="border-wg-border bg-wg-surface" href={appRoutes.profileNotifications}>Configure notifications</UiButton>{/snippet}
            <p class="m-0 text-sm leading-6 text-wg-text-muted">Send a test after changing a channel to verify its delivery configuration.</p>
        </SettingsSection>

        <SettingsSection id="profile-delete" title="Delete account" description="Your login is disabled immediately and your account is removed through the existing deletion process.">
            {#snippet actions()}<Button variant="danger" onclick={() => (deleteOpen = true)}>Delete account</Button>{/snippet}
            <p class="m-0 text-sm leading-6 text-wg-text-muted">This action cannot be undone.</p>
        </SettingsSection>
    </div>
</PageContainer>

<Dialog bind:open={createOpen} title="Create API key" description="Copy the key immediately. It will only be shown once.">
    <MutationForm action="/api/profile/api-keys" submitLabel="Create API key" successMessage="API key created." onSuccess={revealCreatedApiKey}>
        <Field label="Name" required><Input name="name" maxlength={100} autocomplete="off" /></Field>
        <FieldSet class="grid gap-3"><FieldLegend variant="label" class="mb-0 text-sm font-bold text-wg-text">Permissions</FieldLegend><Label class="flex items-start gap-3 text-sm"><Checkbox class="mt-1" name="abilities[]" value="analytics:read" /><span><strong>Read analytics</strong><br /><span class="text-wg-text-muted">Read monitoring analytics and availability data.</span></span></Label><Label class="flex items-start gap-3 text-sm"><Checkbox class="mt-1" name="abilities[]" value="management:read" /><span><strong>Read management data</strong><br /><span class="text-wg-text-muted">Read monitorings, status pages, incidents, maintenance, teams and notification settings, including through MCP.</span></span></Label><Label class="flex items-start gap-3 text-sm"><Checkbox class="mt-1" name="abilities[]" value="management:write" /><span><strong>Write management data</strong><br /><span class="text-wg-text-muted">Create, change and delete monitorings, status pages, maintenance and teams, including through MCP. Grant only to trusted automation.</span></span></Label><Label class="flex items-start gap-3 text-sm"><Checkbox class="mt-1" name="abilities[]" value="server-health:write" /><span><strong>Write server health</strong><br /><span class="text-wg-text-muted">Submit server health reports from an approved integration.</span></span></Label></FieldSet>
    </MutationForm>
</Dialog>

<Dialog open={revokeTarget !== null} onclose={() => (revokeTarget = null)} title="Revoke API key" description="The key will stop working immediately.">{#if revokeTarget}<MutationForm action={`/api/profile/api-keys/${revokeTarget.id}`} method="DELETE" submitLabel="Revoke API key" successMessage="API key revoked." onSuccess={markApiKeyRevoked}><p class="m-0 text-sm text-wg-text-muted">Revoke <strong>{revokeTarget.name}</strong>?</p></MutationForm>{/if}</Dialog>
<Dialog open={disconnectTarget !== null} onclose={() => (disconnectTarget = null)} title="Disconnect application" description="The application loses access immediately.">{#if disconnectTarget}<MutationForm action={`/api/oauth/grants/${disconnectTarget.id}`} method="DELETE" submitLabel="Disconnect" successMessage="Application disconnected." onSuccess={removeConnectedApp}><p class="m-0 text-sm text-wg-text-muted">Disconnect <strong>{disconnectTarget.client_name ?? "this application"}</strong>?</p></MutationForm>{/if}</Dialog>
<Dialog bind:open={deleteOpen} title="Delete account" description="Confirm your password to permanently schedule the deletion of your account."><MutationForm action="/api/profile/account" method="DELETE" submitLabel="Delete account" successMessage="Account deletion scheduled." onSuccess={finishDeletion}><Field label="Current password" required><Input name="password" type="password" autocomplete="current-password" /></Field></MutationForm></Dialog>
<Dialog open={revealedToken !== null} onclose={() => (revealedToken = null)} title="Copy your API key" description="Store this value securely. It cannot be recovered after this dialog is closed.">{#if revealedToken}<Surface variant="inset" class="break-all rounded-xl border-wg-border bg-wg-surface-muted p-4 font-mono text-sm shadow-none" aria-live="polite">{revealedToken}</Surface>{/if}</Dialog>
