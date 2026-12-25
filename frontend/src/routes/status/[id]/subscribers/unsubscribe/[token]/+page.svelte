<script lang="ts">
    import { Field, FieldLabel } from "#lib/components/ui/field/index.ts";
    import * as Alert from "#lib/components/ui/alert/index.ts";
    import * as Card from "#lib/components/ui/card/index.ts";
    import Button from "#lib/components/Button.svelte";
    import Input from "#lib/components/Input.svelte";
    interface FormState {
        email?: string;
        error?: string;
    }

    interface Props {
        form?: FormState;
    }

    let { form }: Props = $props();
</script>

<svelte:head>
    <title>Unsubscribe from updates | WebGuard Status</title>
</svelte:head>

<main class="mx-auto flex min-h-screen w-[min(30rem,calc(100%_-_2rem))] items-center py-8 sm:py-12">
    <Card.Root as="section" class="w-full">
        <Card.Content class="p-6 sm:p-8">
            <a class="inline-flex items-center gap-3 text-wg-text no-underline" href="/" aria-label="WebGuard"><img class="size-10 rounded-xl bg-white object-contain p-0.5" src="/brand/webguard-logo-128.webp" alt="" /><span class="font-semibold">WebGuard</span></a>
            <h1 class="mt-8 text-3xl font-semibold leading-tight">Unsubscribe from updates</h1>
            <p class="mt-3 text-sm leading-6 text-wg-text-muted">Enter the email address that receives these status updates to confirm the removal.</p>

            <form method="POST" class="mt-6 grid gap-4" novalidate>
                <Field data-invalid={form?.error ? true : undefined}>
                    <FieldLabel class="text-sm font-bold text-wg-text" for="unsubscribe-email">Email address</FieldLabel>
                    <Input id="unsubscribe-email" aria-invalid={form?.error ? true : undefined} name="email" type="email" autocomplete="email" required aria-describedby={form?.error ? "unsubscribe-email-error" : undefined} value={form?.email ?? ""} />
                    {#if form?.error}
                        <Alert.Root id="unsubscribe-email-error" variant="destructive" role="alert" aria-live="assertive"><Alert.Description>{form.error}</Alert.Description></Alert.Root>
                    {/if}
                </Field>
                <Button class="min-h-11" variant="danger" type="submit">Unsubscribe</Button>
            </form>
        </Card.Content>
    </Card.Root>
</main>
