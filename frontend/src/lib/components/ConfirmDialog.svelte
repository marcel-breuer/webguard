<script lang="ts">
    import * as AlertDialog from "#lib/components/ui/alert-dialog/index.ts";
    import { Button } from "#lib/components/ui/button/index.ts";

    interface Props {
        open: boolean;
        title: string;
        description: string;
        confirmLabel: string;
        cancelLabel: string;
        pending?: boolean;
        error?: string;
        onConfirm: () => Promise<boolean | void>;
    }

    let { open = $bindable(), title, description, confirmLabel, cancelLabel, pending = false, error = "", onConfirm }: Props = $props();
    let confirming = $state(false);
    let content = $state<HTMLElement | null>(null);

    async function handleConfirm(): Promise<void> {
        if (confirming || pending) return;
        confirming = true;
        try {
            if ((await onConfirm()) !== false) open = false;
        } finally {
            confirming = false;
        }
    }
</script>

<AlertDialog.Root bind:open>
    <AlertDialog.Content bind:ref={content} onOpenAutoFocus={(event) => { event.preventDefault(); content?.querySelector<HTMLButtonElement>("[data-slot=button]")?.focus(); }}>
        <AlertDialog.Header>
            <AlertDialog.Title>{title}</AlertDialog.Title>
            <AlertDialog.Description>{description}</AlertDialog.Description>
        </AlertDialog.Header>
        {#if error}<p class="text-sm text-wg-status-down-foreground" role="alert">{error}</p>{/if}
        <AlertDialog.Footer>
            <Button variant="outline" size="lg" type="button" disabled={confirming || pending} onclick={() => (open = false)}>{cancelLabel}</Button>
            <Button variant="danger-confirm" size="lg" type="button" disabled={confirming || pending} onclick={handleConfirm}>{#if confirming || pending}<span class="size-3.5 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true"></span>{/if}{confirmLabel}</Button>
        </AlertDialog.Footer>
    </AlertDialog.Content>
</AlertDialog.Root>
