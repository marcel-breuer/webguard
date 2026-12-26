<script lang="ts">
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import Button from "#lib/components/Button.svelte";
    import Select from "#lib/components/Select.svelte";
    import { page } from "$app/state";
    import { translate } from "#lib/i18n/localize.ts";

    interface Change { key: string; action: string; reason?: string; }
    interface Preview { run_key: string; summary: Record<string, number>; changes: Change[]; unsupported: Array<{ item?: string; reason: string }> }
    interface Result { run_key: string; applied: boolean; results: Array<{ key: string; status: string }>; unsupported: Array<{ item?: string; reason: string }> }
    let provider = $state("uptimerobot");
    let file = $state<File | null>(null);
    let preview = $state<Preview | null>(null);
    let result = $state<Result | null>(null);
    let busy = $state(false);
    let error = $state("");
    const text = (value: string): string => translate(value, page.data.locale, page.data.messages);

    async function runPreview(): Promise<void> {
        if (busy || file === null) return;
        busy = true; error = ""; preview = null; result = null;
        try {
            const body = new FormData(); body.set("provider", provider); body.set("file", file);
            preview = (await requestFirstPartyApi<Preview>("/api/monitoring-imports/preview", { method: "POST", body })).data;
        } catch (exception) { error = exception instanceof FirstPartyApiError ? exception.message : text("Preview could not be loaded."); }
        finally { busy = false; }
    }
    async function confirmImport(): Promise<void> {
        if (busy || preview === null) return;
        busy = true; error = "";
        try { result = (await requestFirstPartyApi<Result>("/api/monitoring-imports/confirm", { method: "POST", body: JSON.stringify({ run_key: preview.run_key }) })).data; }
        catch (exception) { error = exception instanceof FirstPartyApiError ? exception.message : text("Import could not be completed."); }
        finally { busy = false; }
    }
</script>

<section class="space-y-4" aria-busy={busy}>
    <p>{text("Upload an UptimeRobot or Better Stack export to review changes before importing.")}</p>
    <label class="block text-sm font-medium">{text("Provider")}
        <Select class="mt-1" bind:value={provider} disabled={busy}>
            <option value="uptimerobot">UptimeRobot</option><option value="betterstack">Better Stack</option>
        </Select>
    </label>
    <label class="block text-sm font-medium">{text("Export file")}
        <input class="wg-control mt-1 block min-h-11 w-full rounded-control border border-wg-control-border px-3 py-2 text-sm file:mr-3 file:min-h-8 file:cursor-pointer file:rounded-control file:border-0 file:bg-wg-surface-muted file:px-3 file:text-sm file:font-medium" type="file" accept=".json,.csv,application/json,text/csv" disabled={busy} onchange={(event) => { file = event.currentTarget.files?.[0] ?? null; }} />
    </label>
    {#if error}<p class="text-sm text-wg-status-down-foreground" role="alert">{error}</p>{/if}
    {#if preview}
        <div aria-live="polite" class="space-y-3 rounded-lg border border-wg-border p-3">
            <h3 class="font-semibold">{text("Preview")}</h3>
            <p>{text("Create")}: {preview.summary.create ?? 0} · {text("Update")}: {preview.summary.update ?? 0} · {text("Unsupported")}: {preview.unsupported.length}</p>
            {#if preview.changes.length === 0 && preview.unsupported.length === 0}<p>{text("No changes found in this file.")}</p>{/if}
            <ul class="list-disc space-y-1 pl-5">{#each preview.changes as change}<li>{change.action}: {change.key}{change.reason ? ` — ${change.reason}` : ""}</li>{/each}</ul>
            {#if preview.unsupported.length}<h4 class="font-medium">{text("Unsupported items")}</h4><ul class="list-disc pl-5">{#each preview.unsupported as item}<li>{item.item ?? text("Unnamed item")}: {item.reason}</li>{/each}</ul>{/if}
        </div>
        <Button type="button" onclick={confirmImport} disabled={busy}>{busy ? text("Importing…") : text("Confirm import")}</Button>
    {:else if !result && busy}<p role="status">{text("Preparing preview…")}</p>{/if}
    {#if result}<div role="status" aria-live="polite"><h3 class="font-semibold">{text("Import complete")}</h3><p>{result.results.length} {text("items processed")}</p></div>{/if}
    {#if !preview && !result}<Button type="button" onclick={runPreview} disabled={busy || file === null}>{busy ? text("Preparing preview…") : text("Preview import")}</Button>{/if}
</section>
