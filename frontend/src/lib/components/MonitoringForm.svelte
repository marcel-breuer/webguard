<script lang="ts">
    import ChevronDownIcon from "@lucide/svelte/icons/chevron-down";
    import { page } from "$app/state";
    import { Separator } from "#lib/components/ui/separator/index.ts";
    import { Button as LinkButton } from "#lib/components/ui/button/index.ts";
    import { Card } from "#lib/components/ui/card/index.ts";
    import { FieldLabel } from "#lib/components/ui/field/index.ts";
    import { Switch } from "#lib/components/ui/switch/index.ts";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import * as Collapsible from "#lib/components/ui/collapsible/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { goto } from "$app/navigation";
    import { requestFirstPartyApi, FirstPartyApiError } from "#lib/api/client.ts";
    import type { MonitoringFormOptions, MonitoringMutationResult, MonitoringType } from "#lib/api/monitoring.ts";
    import type { MonitoringTag } from "#lib/api/monitoring.ts";
    import Button from "#lib/components/Button.svelte";
    import Checkbox from "#lib/components/Checkbox.svelte";
    import Field from "#lib/components/Field.svelte";
    import Input from "#lib/components/Input.svelte";
    import Select, { type SelectOption } from "#lib/components/Select.svelte";
    import Textarea from "#lib/components/Textarea.svelte";
    import { localized, translate } from "#lib/i18n/localize.ts";

    interface Props {
        options: MonitoringFormOptions;
        action: string;
        method: "POST" | "PATCH";
        presentation?: "default" | "edit-modal" | "first-website" | "guided-create";
        template?: string;
        onSuccess?: (monitoring: MonitoringMutationResult) => void | Promise<void>;
        onCancel?: () => void;
    }

    let { options, action, method, presentation = "default", template = "", onSuccess, onCancel }: Props = $props();
    const text = (value: string): string => translate(value, page.data.locale, page.data.messages);
    const initial = initialState();
    const monitoring = initial.monitoring;
    const templateDefaults = $derived(template === "heartbeat"
        ? { type: "heartbeat" as MonitoringType, name: text("Cron job heartbeat"), target: "", keyword: "" }
        : template === "api-keyword"
            ? { type: "keyword" as MonitoringType, name: "API health check", target: "https://api.example.com/health", keyword: "ok" }
            : template === "website"
                ? { type: "http" as MonitoringType, name: text("Website availability"), target: "https://example.com", keyword: "" }
                : null);
    let type = $state<MonitoringType>(templateDefaults?.type ?? initial.type);
    let checkIntervalMinutes = $state(String(monitoring?.check_interval_minutes ?? 15));
    let selectedLocations = $state<string[]>(initial.locations);
    let selectedGroups = $state<string[]>(initial.groups);
    let availableTags = $state<MonitoringTag[]>([]);
    let selectedTags = $state<string[]>([]);
    let newTagName = $state("");
    let tagError = $state("");
    let selectedTeamId = $state(initial.monitoring?.ownership.team_id ?? "");
    let publicLabelEnabled = $state(initial.monitoring?.public_label_enabled ?? false);
    let submitting = $state(false);
    let message = $state("");
    let errors = $state<Record<string, string[]>>({});
    let firstTarget = $state("");
    let createName = $state(templateDefaults?.name ?? monitoring?.name ?? "");
    let createTarget = $state(templateDefaults?.target ?? monitoring?.target ?? "");
    let advancedOpen = $state(false);
    let createStep = $state(1);
    let stepHeading = $state<HTMLHeadingElement>();

    const httpTypes = $derived(type === "http" || type === "keyword");
    const generatedTarget = $derived(type === "heartbeat" || type === "server_health");
    const locationOptions = $derived<SelectOption[]>(options.location_options.map((location) => ({ value: location.code, label: location.name })));
    const groupOptions = $derived<SelectOption[]>(options.groups.map((group) => ({ value: group.id, label: group.name })));
    const tagOptions = $derived<SelectOption[]>(availableTags.map((tag) => ({ value: tag.id, label: tag.name })));
    const policyOptions = $derived(options.teams.find((team) => team.id === selectedTeamId)?.escalation_policies ?? []);
    const websiteIntervalOptions = [1, 5, 10, 15, 30, 60];

    $effect(() => {
        void requestFirstPartyApi<MonitoringTag[]>("/api/monitoring-tags").then((response) => {
            availableTags = response.data;
            selectedTags = options.monitoring?.tags?.map((tag) => tag.id) ?? [];
        }).catch(() => { tagError = text("Tags could not be loaded."); });
    });

    async function createTag(): Promise<void> {
        const name = newTagName.trim();
        if (!name) return;
        tagError = "";
        try {
            const result = await requestFirstPartyApi<MonitoringTag>("/api/monitoring-tags", { method: "POST", body: JSON.stringify({ name, team_id: selectedTeamId || null }) });
            availableTags = [...availableTags, result.data].sort((a, b) => a.name.localeCompare(b.name));
            selectedTags = [...selectedTags, result.data.id];
            newTagName = "";
        } catch (error) { tagError = error instanceof FirstPartyApiError ? error.message : text("Tag could not be created."); }
    }

    function initialState(): { monitoring: MonitoringFormOptions["monitoring"]; type: MonitoringType; locations: string[]; groups: string[] } {
        const configuredMonitoring = options.monitoring;

        return {
            monitoring: configuredMonitoring,
            type: configuredMonitoring?.type ?? "http",
            locations: configuredMonitoring?.preferred_locations ?? options.locations.slice(0, 1),
            groups: configuredMonitoring?.group_ids ?? [],
        };
    }

    function errorFor(name: string): string | undefined {
        return errors[name]?.[0];
    }

    function moveToStep(step: number): void {
        createStep = step;
        requestAnimationFrame(() => stepHeading?.focus());
    }

    function defaultWebsiteName(target: string): string {
        try {
            return new URL(target.includes("://") ? target : `https://${target}`).hostname.replace(/^www\./, "") || target;
        } catch {
            return target;
        }
    }

    async function submit(event: SubmitEvent): Promise<void> {
        event.preventDefault();

        if (submitting) {
            return;
        }

        submitting = true;
        message = "";
        errors = {};

        try {
            const form = event.currentTarget as HTMLFormElement;
            const body = new FormData(form);
            body.delete("tag_ids[]");
            selectedTags.forEach((tagId) => body.append("tag_ids[]", tagId));

            if (presentation === "first-website" && !String(body.get("name") ?? "").trim()) {
                body.set("name", defaultWebsiteName(String(body.get("target") ?? "")) || `${type.replaceAll("_", " ")} check`);
            }

            const response = await requestFirstPartyApi<MonitoringMutationResult>(action, {
                body,
                method,
            });

            if (onSuccess) {
                await onSuccess(response.data);
            } else {
                await goto(`/monitorings/${response.data.id}`);
            }
        } catch (error) {
            if (error instanceof FirstPartyApiError) {
                errors = error.errors;
                message = error.message;
                requestAnimationFrame(() => {
                    document.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
                });
                if (presentation === "first-website" && Object.keys(error.errors).some((field) => field !== "target" && field !== "name")) {
                    advancedOpen = true;
                }
            } else {
                message = "The monitoring could not be saved. Please try again.";
            }
        } finally {
            submitting = false;
        }
    }
</script>

{#snippet websiteIntervalField()}
    {#if httpTypes}
        <Field label="Check interval (minutes)" error={errorFor("check_interval_minutes")} required>
            <Select name="check_interval_minutes" bind:value={checkIntervalMinutes}>
                {#each websiteIntervalOptions as interval}<option value={String(interval)}>{interval} {interval === 1 ? "minute" : "minutes"}</option>{/each}
            </Select>
        </Field>
    {/if}
{/snippet}

{#snippet basicFields()}
    <div class="grid gap-4 sm:grid-cols-2">
        <Field label="Monitoring type" error={errorFor("type")} required>
            {#if monitoring}
                <Input value={type} readonly />
                <Input name="type" type="hidden" value={type} />
            {:else}
                <Select name="type" bind:value={type}>
                    {#each options.types as option}<option value={option}>{option.replaceAll("_", " ")}</option>{/each}
                </Select>
            {/if}
        </Field>
        <Field label="Lifecycle" error={errorFor("status")} required>
            <Select name="status" value={monitoring?.status ?? "active"}>
                <option value="active">Active</option><option value="paused">Paused</option>
            </Select>
        </Field>
    </div>
    <Field label="Name" error={errorFor("name")} required><Input name="name" value={monitoring?.name ?? ""} required /></Field>
    {#if generatedTarget}
        <Alert role="note" class="rounded-xl border-dashed border-wg-border bg-wg-surface-muted p-3 text-wg-text-muted">The endpoint is generated securely after this monitoring is saved.</Alert>
    {:else}
        <Field label="Target" error={errorFor("target")} required><Input name="target" value={monitoring?.target ?? ""} required /></Field>
    {/if}
    {@render websiteIntervalField()}
{/snippet}

{#snippet ownershipFields()}
    {#if monitoring}
        <Field label="Ownership"><Input value={monitoring.ownership.type === "team" ? localized("Team: :name", { name: monitoring.ownership.team_name ?? text("Unknown") }, page.data.locale, page.data.messages) : "Private"} readonly /></Field>
    {:else if options.teams.length > 0}
        <Field label="Owner"><Select name="team_id" bind:value={selectedTeamId}><option value="">Private monitoring</option>{#each options.teams as team}<option value={team.id}>{localized("Team: :name", { name: team.name }, page.data.locale, page.data.messages)}</option>{/each}</Select></Field>
    {/if}
    <Field label="Monitoring locations" error={errorFor("preferred_locations")}><Select options={locationOptions} name="preferred_locations[]" multiple searchable placeholder="Select monitoring locations" searchPlaceholder="Search monitoring locations" bind:value={selectedLocations} /></Field>
    {#if !monitoring || monitoring.can_assign_groups}
        <Field label="Groups"><Select options={groupOptions} name="group_ids[]" multiple searchable placeholder="Select groups" searchPlaceholder="Search groups" bind:value={selectedGroups} /></Field>
    {/if}
    <Field label={text("Tags")} error={errorFor("tag_ids")}>
        <Select options={tagOptions} multiple searchable placeholder={text("Select tags")} searchPlaceholder={text("Search tags")} bind:value={selectedTags} />
    </Field>
    <div class="flex flex-wrap items-end gap-2"><Field label={text("Create tag")}><Input bind:value={newTagName} maxlength={64} aria-describedby={tagError ? "monitoring-tag-error" : undefined} /></Field><Button type="button" variant="secondary" onclick={createTag}>{text("Add tag")}</Button></div>
    {#if tagError}<p id="monitoring-tag-error" class="text-sm text-wg-status-down-foreground" role="alert">{tagError}</p>{/if}
    {#if selectedTeamId}
        <Field label={text("Escalation policy")} error={errorFor("escalation_policy_id")}>
            <Select name="escalation_policy_id" value={monitoring?.escalation_policy_id ?? ""}>
                <option value="">{text("No escalation policy")}</option>
                {#each policyOptions as policy}<option value={policy.id}>{policy.name}</option>{/each}
            </Select>
        </Field>
    {/if}
{/snippet}

{#snippet publicStatusField()}
    <div class="flex items-center justify-between gap-4 rounded-lg border border-wg-border p-4">
        <div class="grid gap-1">
            <FieldLabel for="public-label-enabled" class="text-sm font-bold">{options.public_status_label}</FieldLabel>
            <p class="m-0 text-sm text-wg-text-muted">{options.public_status_enabled_label}</p>
        </div>
        <input type="hidden" name="public_label_enabled" value={publicLabelEnabled ? "1" : "0"} />
        <Switch id="public-label-enabled" bind:checked={publicLabelEnabled} aria-label={options.public_status_label} />
    </div>
{/snippet}

{#snippet checkFields()}
    {#if type === "port"}
        <Field label="Port" error={errorFor("port")} required><Input name="port" type="number" min="1" max="65535" value={monitoring?.port ?? ""} required /></Field>
    {:else if type === "dns_record"}
        <div class="grid gap-4 sm:grid-cols-2"><Field label="DNS record type" error={errorFor("dns_record_type")} required><Select name="dns_record_type" value={monitoring?.dns_record_type ?? "A"}>{#each ["A", "AAAA", "CNAME", "MX", "TXT", "NS", "SOA", "CAA"] as recordType}<option value={recordType}>{recordType}</option>{/each}</Select></Field><Field label="Expected values" error={errorFor("dns_expected_values")} required><Textarea class="min-h-28" name="dns_expected_values" value={monitoring?.dns_expected_values?.join("\n") ?? ""} required /></Field></div>
    {:else if type === "heartbeat"}
        <div class="grid gap-4 sm:grid-cols-2"><Field label="Expected interval (minutes)" error={errorFor("heartbeat_interval_minutes")} required><Input name="heartbeat_interval_minutes" type="number" min="1" value={monitoring?.heartbeat_interval_minutes ?? 5} required /></Field><Field label="Grace period (minutes)" error={errorFor("heartbeat_grace_minutes")} required><Input name="heartbeat_grace_minutes" type="number" min="0" value={monitoring?.heartbeat_grace_minutes ?? 5} required /></Field></div>
    {:else if type === "server_health"}
        <div class="grid gap-4 sm:grid-cols-2"><Field label="CPU threshold (%)" error={errorFor("server_health_cpu_threshold_percent")} required><Input name="server_health_cpu_threshold_percent" type="number" min="1" max="100" value={monitoring?.server_health_cpu_threshold_percent ?? 90} required /></Field><Field label="RAM threshold (%)" error={errorFor("server_health_ram_threshold_percent")} required><Input name="server_health_ram_threshold_percent" type="number" min="1" max="100" value={monitoring?.server_health_ram_threshold_percent ?? 90} required /></Field><Field label="Storage threshold (%)" error={errorFor("server_health_storage_threshold_percent")} required><Input name="server_health_storage_threshold_percent" type="number" min="1" max="100" value={monitoring?.server_health_storage_threshold_percent ?? 90} required /></Field><Field label="Report interval (minutes)" error={errorFor("server_health_report_interval_minutes")} required><Input name="server_health_report_interval_minutes" type="number" min="1" value={monitoring?.server_health_report_interval_minutes ?? 1} required /></Field><Field label="Grace period (minutes)" error={errorFor("server_health_grace_minutes")} required><Input name="server_health_grace_minutes" type="number" min="0" value={monitoring?.server_health_grace_minutes ?? 5} required /></Field></div>
    {/if}
    {#if httpTypes}
        <div class="grid gap-4 sm:grid-cols-2">
            <Field label="HTTP method" error={errorFor("http_method")}><Select name="http_method" value={monitoring?.http_method ?? "get"}>{#each ["get", "post", "put", "patch", "delete"] as httpMethod}<option value={httpMethod}>{httpMethod.toUpperCase()}</option>{/each}</Select></Field>
            <Field label="Timeout (seconds)" error={errorFor("timeout")} required><Input name="timeout" type="number" min="1" max="60" value={monitoring?.timeout ?? 5} required /></Field>
            <Field label="Expected HTTP statuses" error={errorFor("expected_http_statuses")}><Input name="expected_http_statuses" value={monitoring?.expected_http_statuses ?? "200-299"} /></Field>
            <div>
                <Field label="Response-time increase tolerance (%)" error={errorFor("response_time_degradation_percent")}><Input name="response_time_degradation_percent" type="number" min="1" max="1000" value={monitoring?.response_time_degradation_percent ?? ""} placeholder="e.g. 50" /></Field>
                <p class="mt-1 text-sm text-wg-text-muted">Choose how far response time may rise above its recent baseline before an alert is sent. The baseline uses successful checks from the previous 7 days and needs at least 20 historical checks; alerts trigger after two consecutive slow checks.</p>
            </div>
            {#if type === "keyword"}<Field label="Required keyword" error={errorFor("keyword")} required><Input name="keyword" value={templateDefaults?.keyword || monitoring?.keyword || ""} required /></Field>{/if}
        </div>
        {#if monitoring}<FieldLabel class="flex-row text-sm font-normal text-wg-text-muted"><Checkbox name="clear_auth_password" /> Remove stored HTTP basic-auth password</FieldLabel>{/if}
    {/if}
{/snippet}

{#snippet notificationFields()}
    <div class="grid gap-4 sm:grid-cols-2"><Field label="Failure confirmation attempts" error={errorFor("failure_confirmation_threshold")} required><Input name="failure_confirmation_threshold" type="number" min="1" max="10" value={monitoring?.failure_confirmation_threshold ?? 2} required /></Field><Field label="SSL warning days" error={errorFor("ssl_expiry_warning_days")} required><Input name="ssl_expiry_warning_days" type="number" min="1" max="365" value={monitoring?.ssl_expiry_warning_days ?? 7} required /></Field></div>
    <Field label={text("Repeat unacknowledged incident alerts (minutes)")} hint={text("Set to 0 to disable repeat notifications.")} error={errorFor("incident_repeat_interval_minutes")}><Input name="incident_repeat_interval_minutes" type="number" min="0" max="10080" value={monitoring?.incident_repeat_interval_minutes ?? 0} /></Field>
    <FieldLabel class="flex-row text-sm font-bold"><Checkbox name="notification_on_failure" checked={monitoring?.notification_on_failure ?? true} /> Notify on failure</FieldLabel>
{/snippet}

<form class={presentation === "edit-modal" ? "grid gap-0" : "grid gap-6"} onsubmit={submit} aria-busy={submitting} novalidate>
    {#if presentation === "guided-create"}
        <input type="hidden" name="type" value={type} />
        <div class="flex items-center gap-2" aria-label={text("Creation progress")}>
            {#each [1, 2, 3, 4] as step}<span class={`h-2 flex-1 rounded-full ${step <= createStep ? "bg-wg-accent" : "bg-wg-surface-muted"}`} aria-hidden="true"></span>{/each}
        </div>
        <p class="sr-only" role="status" aria-live="polite">{text("Step :step of 4").replace(":step", String(createStep))}</p>
        <section class="grid gap-4" hidden={createStep !== 1}>
            <h2 bind:this={stepHeading} tabindex="-1" class="text-xl font-bold">{text("Choose a monitoring type")}</h2>
            <p class="text-sm text-wg-text-muted">{text("Select what WebGuard should check. You can adjust settings later.")}</p>
            <Field label={text("Monitoring type")} error={errorFor("type")} required>
                <Select bind:value={type}>{#each options.types as option}<option value={option}>{text(option.replaceAll("_", " "))}</option>{/each}</Select>
            </Field>
            <p class="text-sm text-wg-text-muted">{type === "http" ? text("Checks whether a website responds over HTTP or HTTPS.") : text("Checks the selected service using its required details.")}</p>
        </section>
        <section class="grid gap-4" hidden={createStep !== 2}>
            <h2 bind:this={stepHeading} tabindex="-1" class="text-xl font-bold">{text("Essential details")}</h2>
            <input type="hidden" name="status" value="active" />
            <Field label={text("Name")} error={errorFor("name")} required><Input name="name" bind:value={createName} required /></Field>
            {#if generatedTarget}<Alert role="note">{text("The endpoint is generated securely after this monitoring is saved.")}</Alert>{:else}<Field label={type === "http" ? text("URL") : text("Target")} error={errorFor("target")} required><Input name="target" type={httpTypes ? "url" : "text"} bind:value={createTarget} placeholder={type === "http" ? "https://example.com" : undefined} required /></Field>{/if}
        </section>
        <section class="grid gap-4" hidden={createStep !== 3}>
            <h2 bind:this={stepHeading} tabindex="-1" class="text-xl font-bold">{text("Optional settings")}</h2>
            <p class="text-sm text-wg-text-muted">{text("Defaults are ready. Expand a section to customize locations, notifications, sharing, tags, or request settings.")}</p>
            {@render websiteIntervalField()}
            {@render ownershipFields()}
            {@render checkFields()}
            {@render notificationFields()}
            {@render publicStatusField()}
        </section>
        <section class="grid gap-4" hidden={createStep !== 4}>
            <h2 bind:this={stepHeading} tabindex="-1" class="text-xl font-bold">{text("Review monitoring")}</h2>
            <p><strong>{text("Type")}:</strong> {type.replaceAll("_", " ")}</p>
            <p><strong>{text("Name")}:</strong> {createName || text("Entered in the previous step")}</p>
            {#if createTarget}<p><strong>{text("Target")}:</strong> {createTarget}</p>{/if}
            <p><strong>{text("First result")}:</strong> {text("The first check runs on the next poll; results may take a few minutes.")}</p>
        </section>
        {#if Object.keys(errors).length > 0}<div role="alert" class="rounded-lg border border-wg-border p-3"><p class="font-bold">{text("Please correct these fields")}</p><ul class="list-inside list-disc">{#each Object.entries(errors) as [field, messages]}<li><a class="underline" href={`#${field}`}>{messages[0]}</a></li>{/each}</ul></div>{/if}
        <div class="flex justify-between gap-3">
            <Button type="button" variant="secondary" onclick={() => createStep > 1 ? moveToStep(createStep - 1) : onCancel?.()}>{createStep === 1 ? text("Cancel") : text("Back")}</Button>
            {#if createStep < 4}<Button type="button" onclick={() => moveToStep(createStep + 1)}>{text("Continue")}</Button>{:else}<Button type="submit" loading={submitting}>{text("Create monitoring")}</Button>{/if}
        </div>
    {:else if presentation === "first-website"}
        <section class="grid gap-4 pb-6">
            {#if generatedTarget}
                <Alert role="note" class="rounded-xl border-dashed border-wg-border bg-wg-surface-muted p-3 text-wg-text-muted">The endpoint is generated securely after this monitoring is saved.</Alert>
            {:else}
                <Field label={type === "http" ? "Website URL" : "Target"} error={errorFor("target")} required>
                    <Input name="target" type={type === "http" || type === "keyword" ? "url" : "text"} bind:value={firstTarget} placeholder={type === "http" ? "https://example.com" : "example.com"} required />
                </Field>
            {/if}
            <p class="-mt-2 text-sm text-wg-text-muted">{type === "http" ? "WebGuard will use the standard HTTP availability check. Your first results appear on the website details page." : "WebGuard will use the selected monitoring type. Your first results appear on the monitoring details page."}</p>
            {@render websiteIntervalField()}
            {#if httpTypes}<p class="-mt-2 text-sm text-wg-text-muted">Your first check runs on the next poll. Later checks follow this interval.</p>{/if}
        </section>
        <Collapsible.Root class="group" bind:open={advancedOpen}>
            <Separator class="bg-wg-border" />
            <Collapsible.Trigger class="flex w-full min-h-12 cursor-pointer items-center justify-between gap-4 py-4 text-base font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>Advanced options</span><ChevronDownIcon class="size-4 shrink-0 text-wg-text-muted transition-transform group-data-[state=open]:rotate-180" aria-hidden="true" /></Collapsible.Trigger>
            <Collapsible.Content forceMount class="data-[state=closed]:hidden">
                <div class="grid gap-5 pb-6">
                    <section class="grid gap-4">
                        <h3 class="text-lg font-bold">Website details</h3>
                        <Field label="Name" error={errorFor("name")}><Input name="name" placeholder={defaultWebsiteName(firstTarget)} /></Field>
                        <Field label="Monitoring type" error={errorFor("type")}>
                            <Select name="type" bind:value={type}>{#each options.types as option}<option value={option}>{option.replaceAll("_", " ")}</option>{/each}</Select>
                        </Field>
                        <Field label="Lifecycle" error={errorFor("status")}><Select name="status" value="active"><option value="active">Active</option><option value="paused">Paused</option></Select></Field>
                        {@render publicStatusField()}
                    </section>
                    <section class="relative grid gap-4 pt-5">
                        <Separator class="absolute inset-x-0 top-0 bg-wg-border" />
                        <h3 class="text-lg font-bold">Check settings</h3>
                        {@render checkFields()}
                    </section>
                    <section class="relative grid gap-4 pt-5">
                        <Separator class="absolute inset-x-0 top-0 bg-wg-border" />
                        <h3 class="text-lg font-bold">Assignment and alerts</h3>
                        {@render ownershipFields()}
                        {@render notificationFields()}
                    </section>
                </div>
            </Collapsible.Content>
        </Collapsible.Root>
    {:else if presentation === "edit-modal"}
        <section class="grid gap-4 border-b border-wg-border pb-6">
            {#if monitoring}<p class="text-sm font-bold text-wg-text-muted">Ownership <Badge variant="outline" class="ml-2 rounded-full bg-wg-surface-muted px-2.5 py-1 text-xs font-extrabold text-wg-text">{monitoring.ownership.type === "team" ? "Team" : "Private"}</Badge></p>{/if}
            <h3 class="text-xl font-bold">Basics</h3>
            {@render basicFields()}
        </section>

        <Collapsible.Root class="group border-b border-wg-border">
            <Collapsible.Trigger class="flex min-h-12 w-full cursor-pointer items-center justify-between gap-4 py-3 text-xl font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>Ownership and groups</span><ChevronDownIcon class="size-4 shrink-0 text-wg-text-muted transition-transform group-data-[state=open]:rotate-180" aria-hidden="true" /></Collapsible.Trigger>
            <Collapsible.Content forceMount class="data-[state=closed]:hidden">
                <div class="grid gap-4 pb-6">{@render ownershipFields()}</div>
            </Collapsible.Content>
        </Collapsible.Root>
        <Collapsible.Root class="group border-b border-wg-border">
            <Collapsible.Trigger class="flex min-h-12 w-full cursor-pointer items-center justify-between gap-4 py-3 text-xl font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>Check configuration</span><ChevronDownIcon class="size-4 shrink-0 text-wg-text-muted transition-transform group-data-[state=open]:rotate-180" aria-hidden="true" /></Collapsible.Trigger>
            <Collapsible.Content forceMount class="data-[state=closed]:hidden">
                <div class="grid gap-4 pb-6">{@render checkFields()}</div>
            </Collapsible.Content>
        </Collapsible.Root>
        <Collapsible.Root class="group border-b border-wg-border">
            <Collapsible.Trigger class="flex min-h-12 w-full cursor-pointer items-center justify-between gap-4 py-3 text-xl font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>Public display</span><ChevronDownIcon class="size-4 shrink-0 text-wg-text-muted transition-transform group-data-[state=open]:rotate-180" aria-hidden="true" /></Collapsible.Trigger>
            <Collapsible.Content forceMount class="data-[state=closed]:hidden">
                <div class="grid gap-4 pb-6">
                    {@render publicStatusField()}
                    <div class="text-sm leading-6 text-wg-text-muted">Publish this monitoring on a status page from <a class="font-bold text-wg-text underline underline-offset-2" href="/status-pages">Status pages</a>.</div>
                </div>
            </Collapsible.Content>
        </Collapsible.Root>
        <Collapsible.Root class="group border-b border-wg-border">
            <Collapsible.Trigger class="flex min-h-12 w-full cursor-pointer items-center justify-between gap-4 py-3 text-xl font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>Notifications</span><ChevronDownIcon class="size-4 shrink-0 text-wg-text-muted transition-transform group-data-[state=open]:rotate-180" aria-hidden="true" /></Collapsible.Trigger>
            <Collapsible.Content forceMount class="data-[state=closed]:hidden">
                <div class="grid gap-4 pb-6">{@render notificationFields()}</div>
            </Collapsible.Content>
        </Collapsible.Root>
        <Collapsible.Root class="group border-b border-wg-border">
            <Collapsible.Trigger class="flex min-h-12 w-full cursor-pointer items-center justify-between gap-4 py-3 text-xl font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>Operations</span><ChevronDownIcon class="size-4 shrink-0 text-wg-text-muted transition-transform group-data-[state=open]:rotate-180" aria-hidden="true" /></Collapsible.Trigger>
            <Collapsible.Content forceMount class="data-[state=closed]:hidden">
                <div class="pb-6 text-sm leading-6 text-wg-text-muted">Operational actions such as pausing or deleting this monitoring remain available from the monitoring details.</div>
            </Collapsible.Content>
        </Collapsible.Root>
    {:else}
        <section class="grid gap-4">
            <h2 class="text-lg font-bold">Basic configuration</h2>
            {@render basicFields()}
        </section>
        <section class="relative grid gap-4 pt-6">
            <Separator class="absolute inset-x-0 top-0 bg-wg-border" />
            <h2 class="text-lg font-bold">Check settings</h2>
            {@render checkFields()}
        </section>
        <section class="relative grid gap-4 pt-6">
            <Separator class="absolute inset-x-0 top-0 bg-wg-border" />
            <h2 class="text-lg font-bold">Assignment and alerts</h2>
            {@render ownershipFields()}
            {@render notificationFields()}
            {@render publicStatusField()}
        </section>
    {/if}

    {#if message}<Alert variant="destructive" class="text-sm font-bold">{message}</Alert>{/if}
    {#snippet actions()}
        <div class="flex flex-wrap justify-end gap-3">
            {#if onCancel}
                <Button variant="secondary" type="button" onclick={onCancel}>Cancel</Button>
            {:else}
                <LinkButton variant="ghost" class="border-wg-border bg-wg-surface no-underline" href={monitoring ? `/monitorings/${monitoring.id}` : "/monitorings"}>Cancel</LinkButton>
            {/if}
            <Button type="submit" loading={submitting}>{monitoring ? (presentation === "edit-modal" ? "Update" : "Save monitoring") : presentation === "first-website" ? "Add website" : "Create monitoring"}</Button>
        </div>
    {/snippet}

    {#if presentation === "edit-modal"}
        <Card variant="sticky-footer" class="sticky bottom-0 z-10 -mx-4 -mb-4 border-t border-wg-border px-4 py-4 sm:-mx-6 sm:-mb-6 sm:px-6">
            {@render actions()}
        </Card>
    {:else}
        {@render actions()}
    {/if}
</form>
