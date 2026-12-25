<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { Label } from "#lib/components/ui/label/index.ts";
    import { page } from "$app/state";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import Button from "#lib/components/Button.svelte";
    import Card from "#lib/components/Card.svelte";
    import Checkbox from "#lib/components/Checkbox.svelte";
    import { translate } from "#lib/i18n/localize.ts";

    interface ConsentRequest { client: { id: string; name: string }; scopes: { scope: string; description: string }[]; state: string | null; }
    interface Props { data: { request: ConsentRequest | null; error: string | null }; }

    let { data }: Props = $props();
    let selected = $state<string[]>([]);
    let submitting = $state(false);
    let message = $state("");
    const t = (value: string): string => translate(value, page.data.locale, page.data.messages);

    $effect(() => {
        selected = data.request?.scopes.map((scope) => scope.scope) ?? [];
    });

    async function decide(approve: boolean): Promise<void> {
        if (submitting) {
            return;
        }

        submitting = true;
        message = "";

        try {
            const params = Object.fromEntries(page.url.searchParams);
            const response = await requestFirstPartyApi<{ redirect_url: string }>("/api/oauth/authorize", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ ...params, approve, scopes: selected }),
            });
            window.location.assign(response.data.redirect_url);
        } catch (error) {
            message = error instanceof FirstPartyApiError ? error.message : "The request could not be completed. Please try again.";
            submitting = false;
        }
    }
</script>

<svelte:head><title>{t("Authorize application")} | WebGuard</title></svelte:head>

<PageContainer width="narrow" class="grid min-h-[calc(100dvh-9rem)] content-center">
    <h1 class="sr-only">{t("Authorize application")}</h1>
    <div class="mx-auto w-full max-w-[34rem]">
    {#if data.request}
        <Card title={t("Allow :application to access WebGuard?").replace(":application", data.request.client.name)} description={t("This application wants to connect to your account through MCP. You can revoke access at any time in your profile.")}>
            <p class="-mt-2 mb-4 text-sm text-wg-text-muted">{data.request.client.name}</p>
            <fieldset class="m-0 grid gap-3 border-0 p-0">
                <legend class="mb-3 text-sm font-bold text-wg-text">{t("Permissions")}</legend>
                {#each data.request.scopes as item (item.scope)}
                    <Label class="flex items-start gap-3 text-sm"><Checkbox class="mt-1" value={item.scope} bind:group={selected} /><span>{t(item.description)}</span></Label>
                {/each}
            </fieldset>
            {#if message}<Alert variant="destructive" class="mt-4 font-medium" role="alert">{message}</Alert>{/if}
            <div class="mt-6 flex flex-wrap justify-end gap-3">
                <Button type="button" variant="secondary" disabled={submitting} onclick={() => decide(false)}>{t("Deny")}</Button>
                <Button type="button" loading={submitting} disabled={selected.length === 0} onclick={() => decide(true)}>{t("Allow access")}</Button>
            </div>
        </Card>
    {:else}
        <Card title={t("Authorization request not valid")} description={data.error ?? ""}>
            <p class="m-0 text-sm text-wg-text-muted">{t("Return to the application and start the connection again.")}</p>
        </Card>
    {/if}
    </div>
</PageContainer>
