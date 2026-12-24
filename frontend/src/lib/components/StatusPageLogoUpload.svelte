<script lang="ts">
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import Button from "#lib/components/Button.svelte";
    import Field from "#lib/components/Field.svelte";
    import Input from "#lib/components/Input.svelte";
    import { page } from "$app/state";
    import { translate } from "#lib/i18n/localize.ts";

    interface Props {
        statusPageId: string;
        logoUrl: string | null;
        logoAlt: string | null;
        onChange: (logo: { logo_url: string | null; logo_alt: string | null }) => void;
    }

    let { statusPageId, logoUrl, logoAlt, onChange }: Props = $props();
    const t = (value: string): string => translate(value, page.data.locale, page.data.messages);
    let files = $state<FileList | null>(null);
    let alt = $state("");
    let busy = $state(false);
    let message = $state("");
    let failed = $state(false);
    let errors = $state<Record<string, string[]>>({});
    const uploaded = $derived(logoAlt !== null);

    $effect(() => {
        alt = logoAlt ?? "";
    });

    async function upload(): Promise<void> {
        const file = files?.item(0);
        busy = true; message = ""; failed = false; errors = {};

        try {
            const body = new FormData();
            if (file) body.set("logo", file);
            body.set("logo_alt", alt);
            const response = await requestFirstPartyApi<{ logo_url: string; logo_alt: string }>(`/api/status-pages/${statusPageId}/logo`, { method: "POST", body });
            onChange(response.data);
            message = t("Logo saved.");
            files = null;
        } catch (error) {
            failed = true;
            if (error instanceof FirstPartyApiError) { errors = error.errors; message = error.message; } else { message = t("The logo could not be saved."); }
        } finally { busy = false; }
    }

    async function remove(): Promise<void> {
        busy = true; message = ""; failed = false; errors = {};

        try {
            await requestFirstPartyApi(`/api/status-pages/${statusPageId}/logo`, { method: "DELETE" });
            onChange({ logo_url: null, logo_alt: null });
            message = t("Logo removed.");
        } catch {
            failed = true;
            message = t("The logo could not be removed.");
        } finally { busy = false; }
    }
</script>

<div class="grid gap-4" aria-busy={busy}>
    {#if uploaded && logoUrl}
        <img src={logoUrl} alt={logoAlt ?? ""} class="max-h-16 w-auto max-w-48 rounded-md border border-wg-border bg-wg-surface-muted object-contain p-2" />
    {/if}
    <Field label={t("Upload logo")} hint={t("PNG, JPEG or WebP, up to 512 KB and 1024 × 1024 pixels.")} error={errors.logo?.[0]}>
        <Input type="file" accept="image/png,image/jpeg,image/webp" onchange={(event) => (files = event.currentTarget.files)} />
    </Field>
    <Field label={t("Logo description")} hint={t("Read aloud by screen readers instead of the image.")} error={errors.logo_alt?.[0]}>
        <Input bind:value={alt} maxlength={160} autocomplete="off" />
    </Field>
    <div class="flex flex-wrap gap-3">
        <Button type="button" variant="secondary" loading={busy} disabled={files === null || files.length === 0 || alt.trim() === ""} onclick={upload}>{t("Upload logo")}</Button>
        {#if uploaded}<Button type="button" variant="danger" loading={busy} onclick={remove}>{t("Remove logo")}</Button>{/if}
    </div>
    {#if message}<Alert variant={failed ? "destructive" : "default"} role={failed ? "alert" : "status"} aria-live={failed ? "assertive" : "polite"} class="text-sm font-medium">{message}</Alert>{/if}
</div>
