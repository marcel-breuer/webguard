<script lang="ts">
    import { page } from "$app/state";
    import { formatDateTime, formatNumber } from "#lib/i18n/format.ts";
    import { translate } from "#lib/i18n/localize.ts";
    import type { MonitoringDetailData } from "#lib/api/monitoring.ts";

    type LocationResult = MonitoringDetailData["type_results"]["locations"][number];
    interface Props { detail: MonitoringDetailData; locationLabels: Array<{ code: string; name: string }>; }
    let { detail, locationLabels }: Props = $props();
    const result = $derived(detail.type_results);
    const type = $derived(result.type);
    const heartbeatOverdue = $derived(result.heartbeat_next_deadline_at !== null && new Date(result.heartbeat_next_deadline_at).getTime() < Date.now());

    function text(value: string): string {
        return translate(value, page.data.locale, page.data.messages);
    }

    function timestamp(value: string | null): string {
        return formatDateTime(value, text("Not checked yet"), {
            month: "short", day: "numeric", year: "numeric", hour: "numeric", minute: "2-digit",
        });
    }

    function expectedStatusLabel(): string {
        return result.expected_http_statuses ?? text("Not checked yet");
    }

    function httpStatusExpected(code: number): boolean {
        return (result.expected_http_statuses ?? "200-399").split(",").some((range) => {
            const [startValue, endValue] = range.trim().split("-");
            const start = Number(startValue);
            const end = endValue === undefined ? start : Number(endValue);
            return Number.isInteger(start) && Number.isInteger(end) && code >= start && code <= end;
        });
    }

    function outcome(location: LocationResult): { label: string; failed: boolean | null } {
        if (location.checked_at === null) return { label: text("Not checked yet"), failed: null };
        if (type === "dns_record") {
            return location.status === "down" ? { label: text("DNS lookup failed"), failed: true } : { label: text("Not reported yet"), failed: null };
        }
        if (type === "port") {
            const connected = location.connection_succeeded ?? (location.status === "up" ? true : location.status === "down" ? false : null);
            if (connected === null) return { label: text("Not reported yet"), failed: null };
            return { label: text(connected ? "Connected" : "Connection failed"), failed: !connected };
        }
        if (location.transport_succeeded === false || (location.http_status_code === null && location.status === "down")) {
            return { label: text("Connection failed"), failed: true };
        }
        if (type === "keyword") {
            if (location.keyword_matched === null) return { label: text("Not reported yet"), failed: null };
            return { label: text(location.keyword_matched ? "Found" : "Not found"), failed: !location.keyword_matched };
        }
        return { label: "", failed: null };
    }

    function outcomeTone(failed: boolean | null): string {
        return failed === null ? "text-wg-text-muted" : failed ? "text-wg-status-down-foreground" : "text-wg-status-up-foreground";
    }

    // Mirrors the normalisation the scanning node applies before it compares the values.
    function normalizeDnsValue(value: string): string {
        const trimmed = value.trim();
        if (result.dns_record_type === "TXT" || result.dns_record_type === "CAA") return trimmed.replaceAll('"', "");
        return trimmed.toLowerCase().split(/\s+/).map((part) => part.replace(/\.$/, "")).join(" ");
    }

    function expectedValueFound(expected: string, location: LocationResult): boolean {
        return location.status === "up" || (location.observed_values ?? []).some((value) => normalizeDnsValue(value) === normalizeDnsValue(expected));
    }

    // A check only passes when the record has exactly the expected values.
    function unexpectedValues(location: LocationResult): string[] {
        if (location.status === "up") return [];
        const expected = result.expected_values.map(normalizeDnsValue);
        return (location.observed_values ?? []).filter((value) => !expected.includes(normalizeDnsValue(value)));
    }

    function daysTone(days: number | null): string {
        if (days === null) return "text-wg-text";
        if (days < 0) return "text-wg-status-down-foreground";
        if (days <= result.ssl_expiry_warning_days) return "text-wg-status-degraded-foreground";
        return "text-wg-text";
    }
</script>

{#snippet dnsValue(value: string, label: string, failed: boolean)}
    <li class="min-w-0 break-all font-mono"><span class={outcomeTone(failed)}>{value}</span><span class="ml-2 font-sans text-xs text-wg-text-muted">{text(label)}</span></li>
{/snippet}

{#if type !== "ping" && type !== "server_health"}
    <section class="mt-4 border-y border-wg-border py-4" aria-labelledby="type-results-heading">
        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <h2 id="type-results-heading" class="text-base font-medium">{text("Check results")}</h2>
            {#if result.locations.length > 1}<p class="text-xs text-wg-text-muted">{text("Latest result for each location")}</p>{/if}
        </div>
        <dl class="mt-3 grid min-w-0 grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            {#if type === "dns_record"}
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Record type")}</dt><dd class="mt-1 break-words font-mono">{result.dns_record_type ?? text("Not checked yet")}</dd></div>
                <div class="min-w-0 sm:col-span-3"><dt class="text-xs text-wg-text-muted">{text("Expected values")}</dt>
                    {#if result.expected_values.length}<ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1">{#each result.expected_values as value}<li class="min-w-0 break-all font-mono">{value}</li>{/each}</ul>{:else}<dd class="mt-1 text-wg-text-muted">{text("Not checked yet")}</dd>{/if}
                </div>
            {:else if type === "domain_expiration"}
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Days left")}</dt><dd class={`mt-1 break-words font-mono text-lg tabular-nums ${daysTone(result.domain_days_left)}`}>{result.domain_days_left === null ? text("Not checked yet") : result.domain_days_left < 0 ? text("Expired by :days days").replace(":days", formatNumber(Math.abs(result.domain_days_left))) : text(":days days").replace(":days", formatNumber(result.domain_days_left))}</dd></div>
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Expiry date")}</dt><dd class="mt-1 break-words font-mono tabular-nums">{timestamp(result.domain_expires_at)}</dd></div>
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Registrar")}</dt><dd class="mt-1 break-words">{result.domain_registrar ?? text("Not checked yet")}</dd></div>
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Last checked")}</dt><dd class="mt-1 break-words font-mono tabular-nums">{timestamp(result.domain_checked_at)}</dd></div>
            {:else if type === "keyword"}
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Keyword")}</dt><dd class="mt-1 break-all font-mono">{result.keyword ?? text("Not checked yet")}</dd></div>
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Expected HTTP status codes")}</dt><dd class="mt-1 break-words font-mono">{expectedStatusLabel()}</dd></div>
            {:else if type === "heartbeat"}
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Last signal")}</dt><dd class="mt-1 break-words font-mono tabular-nums">{timestamp(result.heartbeat_last_signal_at)}</dd></div>
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Expected interval")}</dt><dd class="mt-1 break-words font-mono">{result.heartbeat_interval_minutes === null ? text("Not checked yet") : text(":minutes minutes").replace(":minutes", formatNumber(result.heartbeat_interval_minutes))}</dd></div>
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Grace time")}</dt><dd class="mt-1 break-words font-mono">{result.heartbeat_grace_minutes === null ? text("Not checked yet") : text(":minutes minutes").replace(":minutes", formatNumber(result.heartbeat_grace_minutes))}</dd></div>
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Next deadline")}</dt><dd class="mt-1 break-words font-mono tabular-nums">{timestamp(result.heartbeat_next_deadline_at)}{#if heartbeatOverdue}<span class="ml-2 font-sans text-xs text-wg-status-down-foreground">{text("Overdue")}</span>{/if}</dd></div>
            {:else if type === "port"}
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Port")}</dt><dd class="mt-1 font-mono">{result.port ?? text("Not checked yet")}</dd></div>
            {:else if type === "http"}
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Expected HTTP status codes")}</dt><dd class="mt-1 break-words font-mono">{expectedStatusLabel()}</dd></div>
                <div class="min-w-0"><dt class="text-xs text-wg-text-muted">{text("Certificate days left")}</dt><dd class={`mt-1 break-words font-mono tabular-nums ${daysTone(result.ssl_days_left)}`}>{result.ssl_days_left === null ? text("Not checked yet") : result.ssl_days_left < 0 ? text("Expired by :days days").replace(":days", formatNumber(Math.abs(result.ssl_days_left))) : text(":days days").replace(":days", formatNumber(result.ssl_days_left))}</dd></div>
            {/if}
        </dl>
        {#if type === "domain_expiration" && detail.domain && !detail.domain.valid}<p class="mt-3 text-sm text-wg-status-down-foreground">{text("Domain validation failed")}</p>{/if}
        {#if result.locations.length}
            <ul class="mt-3 divide-y divide-wg-border border-t border-wg-border">
                {#each result.locations as location (location.code)}
                    <li class="grid min-w-0 gap-2 py-3 text-sm sm:grid-cols-[minmax(7rem,1fr)_minmax(0,3fr)] sm:items-start">
                        <div class="min-w-0"><p class="break-words font-medium">{locationLabels.find((label) => label.code === location.code)?.name ?? location.code}</p><p class="mt-1 text-xs text-wg-text-muted">{timestamp(location.checked_at)}</p></div>
                        <div class="min-w-0">
                            {#if type === "dns_record" && location.observed_values !== null}
                                <ul class="flex flex-wrap gap-x-4 gap-y-1">
                                    {#each result.expected_values as expected}{@render dnsValue(expected, expectedValueFound(expected, location) ? "Found" : "Missing", !expectedValueFound(expected, location))}{/each}
                                    {#each unexpectedValues(location) as observed}{@render dnsValue(observed, "Unexpected value", true)}{/each}
                                </ul>
                            {:else}
                                {@const state = outcome(location)}
                                <p class="break-words">
                                    {#if state.label}<span class={outcomeTone(state.failed)}>{state.label}</span>{/if}
                                    {#if (type === "http" || type === "keyword") && location.http_status_code !== null}<span class={httpStatusExpected(location.http_status_code) ? "text-wg-text-muted" : "text-wg-status-down-foreground"}>{httpStatusExpected(location.http_status_code) ? `HTTP ${location.http_status_code}` : text("Unexpected HTTP status code: :code").replace(":code", String(location.http_status_code))}</span>{/if}
                                </p>
                            {/if}
                        </div>
                    </li>
                {/each}
            </ul>
        {:else if type !== "domain_expiration" && type !== "heartbeat"}
            <p class="mt-3 border-t border-wg-border pt-3 text-sm text-wg-text-muted">{text("Not checked yet")}</p>
        {/if}
    </section>
{/if}
