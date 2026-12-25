<script lang="ts" generics="T">
    import { Button as ActionLink } from "#lib/components/ui/button/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import Button from "#lib/components/Button.svelte";
    import type { Snippet } from "svelte";
    import { tick } from "svelte";

    interface Props {
        action: string;
        method?: "POST" | "PATCH" | "PUT" | "DELETE";
        submitLabel: string;
        successMessage?: string;
        submitAsJson?: boolean;
        submitDisabled?: boolean;
        submitAlign?: "start" | "end" | "stretch";
        children?: Snippet;
        onSuccess?: (data: T) => void | Promise<void>;
    }

    let {
        action,
        method = "POST",
        submitLabel,
        successMessage = "Saved successfully.",
        submitAsJson = false,
        submitDisabled = false,
        submitAlign = "stretch",
        children,
        onSuccess,
    }: Props = $props();
    let submitting = $state(false);
    let message = $state("");
    let errors = $state<Record<string, string[]>>({});
    let sessionRecovery = $state(false);
    let errorSummary = $state<HTMLElement | null>(null);

    function errorTarget(form: HTMLFormElement, name: string): HTMLElement | null {
        const field = form.elements.namedItem(name);
        const control = field instanceof RadioNodeList ? field.item(0) : field;
        return control instanceof HTMLElement ? control : null;
    }

    function errorTargetId(name: string): string {
        const form = errorSummary?.closest("form");
        return form instanceof HTMLFormElement ? errorTarget(form, name)?.id ?? "" : "";
    }

    async function submit(event: SubmitEvent): Promise<void> {
        event.preventDefault();

        if (submitting) {
            return;
        }

        submitting = true;
        message = "";
        errors = {};
        sessionRecovery = false;

        try {
            const form = event.currentTarget as HTMLFormElement;
            const body = new FormData(form);
            const response = await requestFirstPartyApi<T>(action, {
                body: submitAsJson ? JSON.stringify(Object.fromEntries(body)) : body,
                method,
            });

            message = successMessage;
            await onSuccess?.(response.data);
        } catch (error) {
            if (error instanceof FirstPartyApiError) {
                errors = error.errors;
                await tick();
                errorSummary?.focus();
                sessionRecovery = error.status === 401 || error.status === 419;
                message = sessionRecovery
                    ? "Your session has expired. Sign in again, then retry without losing the values entered here."
                    : error.message;
            } else {
                message = "The request could not be completed. Please try again.";
            }
        } finally {
            submitting = false;
        }
    }
</script>

<form class="grid gap-4" onsubmit={submit} novalidate>
    {@render children?.()}

    {#if Object.keys(errors).length > 0}
        <Alert bind:ref={errorSummary} variant="destructive" class="font-medium" role="alert" tabindex={-1} aria-labelledby="form-error-heading">
            <p id="form-error-heading" class="font-bold">Please correct the following errors:</p>
            <ul class="mt-2 list-inside list-disc">
                {#each Object.entries(errors) as [name, fieldErrors] (name)}
                    <li><a class="underline underline-offset-2" href={`#${errorTargetId(name)}`} onclick={(event) => { const form = (event.currentTarget as HTMLElement).closest("form"); const target = form ? errorTarget(form, name) : null; if (target) { event.preventDefault(); target.focus(); } }}>{fieldErrors[0]}</a></li>
                {/each}
            </ul>
        </Alert>
    {/if}

    {#if message}
        <Alert
            variant={Object.keys(errors).length > 0 ? "destructive" : "default"}
            class={Object.keys(errors).length > 0 ? "font-medium" : "font-medium text-wg-status-up-foreground"}
            role={Object.keys(errors).length > 0 ? "alert" : "status"}
            aria-live={Object.keys(errors).length > 0 ? "assertive" : "polite"}
        >
            {message}
        </Alert>
        {#if sessionRecovery}<ActionLink variant="link" class="min-h-0 justify-start border-0 p-0 font-bold tracking-normal text-wg-text no-underline" href="/login?expired=1">Sign in again</ActionLink>{/if}
    {/if}

    <Button class={`min-h-11 ${submitAlign === "stretch" ? "" : submitAlign === "end" ? "sm:justify-self-end" : "sm:justify-self-start"}`} type="submit" disabled={submitDisabled} loading={submitting}>{submitLabel}</Button>
</form>
