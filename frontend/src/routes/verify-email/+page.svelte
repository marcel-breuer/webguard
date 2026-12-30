<script lang="ts">
    import { localized } from "#lib/i18n/localize.ts";
    import { page } from "$app/state";
    import { requestFirstPartyApi } from "#lib/api/client.ts";
    import Button from "#lib/components/Button.svelte";
    import GuestAuthLayout from "#lib/components/GuestAuthLayout.svelte";
    import MutationForm from "#lib/components/MutationForm.svelte";
    import type { FirstPartySession } from "#lib/api/models.ts";

    interface Props { data: { session: FirstPartySession }; }
    let { data }: Props = $props();

    async function signOut(): Promise<void> {
        await requestFirstPartyApi("/api/session/logout", { method: "POST" });
        window.location.assign("/login");
    }
</script>

<svelte:head><title>Verify your email | WebGuard</title></svelte:head>
<GuestAuthLayout title="Verify your email" description={localized("We sent a verification link to :email. Open it to activate your workspace.", { email: data.session.user.email }, page.data.locale, page.data.messages)}>
    <MutationForm action="/api/auth/email/verification-notification" submitLabel="Resend verification link" successMessage="A new verification link has been sent." />
    <div class="mt-4"><Button variant="quiet" onclick={signOut}>Sign out</Button></div>
</GuestAuthLayout>
