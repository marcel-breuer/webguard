<script lang="ts">
    import { onMount } from "svelte";
    import ConfirmDialog from "#lib/components/ConfirmDialog.svelte";
    import { translate } from "#lib/i18n/localize.ts";
    import { page } from "$app/state";

    interface PendingRequest {
        title: string;
        description: string;
        confirmLabel?: string;
        replacements?: Record<string, string>;
        resolve: (confirmed: boolean) => void;
    }

    let request = $state<PendingRequest | null>(null);
    let open = $state(false);

    $effect(() => {
        if (request && !open) {
            request.resolve(false);
        }
    });

    onMount(() => {
        const handleRequest = (event: Event): void => {
            const next = (event as CustomEvent<PendingRequest>).detail;
            request?.resolve(false);
            request = next;
            open = true;
        };

        window.addEventListener("webguard:confirm", handleRequest);
        return () => window.removeEventListener("webguard:confirm", handleRequest);
    });

    function accept(): Promise<boolean> {
        request?.resolve(true);
        open = false;
        return Promise.resolve(true);
    }

    function message(key: string): string {
        let value = translate(key, page.data.locale, page.data.messages);
        for (const [name, replacement] of Object.entries(request?.replacements ?? {})) {
            value = value.replaceAll(`:${name}`, replacement);
        }
        return value;
    }
</script>

<ConfirmDialog bind:open={open} title={message(request?.title ?? "Confirm action")} description={message(request?.description ?? "")} confirmLabel={message(request?.confirmLabel ?? "Confirm")} cancelLabel={translate("Cancel", page.data.locale, page.data.messages)} onConfirm={accept} />
