<script lang="ts">
    import Field from "#lib/components/Field.svelte";
    import GuestAuthLayout from "#lib/components/GuestAuthLayout.svelte";
    import Input from "#lib/components/Input.svelte";
    import MutationForm from "#lib/components/MutationForm.svelte";
    import Button from "#lib/components/Button.svelte";
    import EyeIcon from "@lucide/svelte/icons/eye";
    import EyeOffIcon from "@lucide/svelte/icons/eye-off";

    interface Props { data: { email: string; token: string }; }

    let { data }: Props = $props();
    let passwordVisible = $state(false);
    let confirmationVisible = $state(false);
</script>

<svelte:head><title>Choose a new password | WebGuard</title></svelte:head>
<GuestAuthLayout title="Choose a new password" description="Use a unique password that you do not use on any other service.">
    <MutationForm action="/api/auth/reset-password" submitLabel="Reset password" successMessage="Password updated. Redirecting to sign in…" onSuccess={() => window.location.assign("/login?reset=1")}>
        <Input name="token" type="hidden" value={data.token} />
        <Field label="Email" required><Input id="email" name="email" type="email" autocomplete="username" value={data.email} required /></Field>
        <div class="grid gap-1">
            <Field label="New password" required><Input id="password" name="password" type={passwordVisible ? "text" : "password"} autocomplete="new-password" required /></Field>
            <Button type="button" variant="quiet" class="min-h-10 justify-start self-start px-2" aria-label={passwordVisible ? "Hide password" : "Show password"} aria-pressed={passwordVisible} onclick={() => (passwordVisible = !passwordVisible)}>
                {#if passwordVisible}<EyeOffIcon class="size-4" aria-hidden="true" />{:else}<EyeIcon class="size-4" aria-hidden="true" />{/if}
                {passwordVisible ? "Hide password" : "Show password"}
            </Button>
        </div>
        <div class="grid gap-1">
            <Field label="Confirm new password" required><Input id="password_confirmation" name="password_confirmation" type={confirmationVisible ? "text" : "password"} autocomplete="new-password" required /></Field>
            <Button type="button" variant="quiet" class="min-h-10 justify-start self-start px-2" aria-label={confirmationVisible ? "Hide password" : "Show password"} aria-pressed={confirmationVisible} onclick={() => (confirmationVisible = !confirmationVisible)}>
                {#if confirmationVisible}<EyeOffIcon class="size-4" aria-hidden="true" />{:else}<EyeIcon class="size-4" aria-hidden="true" />{/if}
                {confirmationVisible ? "Hide password" : "Show password"}
            </Button>
        </div>
    </MutationForm>
</GuestAuthLayout>
