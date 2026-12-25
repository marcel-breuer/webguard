<script lang="ts">
    import Field from "#lib/components/Field.svelte";
    import GuestAuthLayout from "#lib/components/GuestAuthLayout.svelte";
    import Input from "#lib/components/Input.svelte";
    import MutationForm from "#lib/components/MutationForm.svelte";
    import Button from "#lib/components/Button.svelte";
    import EyeIcon from "@lucide/svelte/icons/eye";
    import EyeOffIcon from "@lucide/svelte/icons/eye-off";

    interface AuthNavigation { next_url: string; }
    let passwordVisible = $state(false);
</script>

<svelte:head><title>Confirm password | WebGuard</title></svelte:head>
<GuestAuthLayout title="Confirm your password" description="Confirm your password before continuing with this sensitive action.">
    <MutationForm action="/api/auth/confirm-password" submitLabel="Confirm password" successMessage="Password confirmed. Continuing…" onSuccess={(data) => window.location.assign((data as AuthNavigation).next_url)}>
        <div class="grid gap-1">
            <Field label="Password" required><div class="relative"><Input id="password" class="pr-12" name="password" type={passwordVisible ? "text" : "password"} autocomplete="current-password" required /><Button type="button" variant="quiet" class="absolute inset-y-1 right-1 min-h-0 w-10 px-0" aria-label={passwordVisible ? "Hide password" : "Show password"} aria-pressed={passwordVisible} onclick={() => (passwordVisible = !passwordVisible)}>{#if passwordVisible}<EyeOffIcon class="size-4" aria-hidden="true" />{:else}<EyeIcon class="size-4" aria-hidden="true" />{/if}</Button></div></Field>
        </div>
    </MutationForm>
</GuestAuthLayout>
