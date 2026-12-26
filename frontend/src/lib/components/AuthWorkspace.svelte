<script lang="ts">
    import { Separator } from "#lib/components/ui/separator/index.ts";
    import { Card as Surface } from "#lib/components/ui/card/index.ts";
    import { Label } from "#lib/components/ui/label/index.ts";
    import { FieldGroup } from "#lib/components/ui/field/index.ts";
    import * as Alert from "#lib/components/ui/alert/index.ts";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import type { AuthOptions } from "#lib/server/auth.ts";
    import Button from "#lib/components/Button.svelte";
    import Checkbox from "#lib/components/Checkbox.svelte";
    import Field from "#lib/components/Field.svelte";
    import GuestAuthLayout from "#lib/components/GuestAuthLayout.svelte";
    import Input from "#lib/components/Input.svelte";
    import { tick } from "svelte";
    import EyeIcon from "@lucide/svelte/icons/eye";
    import EyeOffIcon from "@lucide/svelte/icons/eye-off";

    type AuthMode = "login" | "register" | "demo";

    interface AuthNavigation {
        next_url: string;
    }

    interface Props {
        options: AuthOptions;
        initialMode?: AuthMode;
        initialEmail?: string;
        initialLocale?: string;
        expired?: boolean;
        notice?: string;
        showPreferences?: boolean;
        showLegalLinks?: boolean;
    }

    let {
        options,
        initialMode = "login",
        initialEmail = "",
        initialLocale = "en",
        expired = false,
        notice = "",
        showPreferences = false,
        showLegalLinks = false,
    }: Props = $props();
    let mode = $state<AuthMode>("login");
    let email = $state("");
    let password = $state("");
    let submitting = $state(false);
    let loadingDemo = $state(false);
    let message = $state("");
    let errors = $state<Record<string, string[]>>({});
    let captchaNonce = $state(Date.now());
    let initialized = $state(false);
    let passwordVisible = $state(false);
    let confirmationVisible = $state(false);
    let errorSummary = $state<HTMLElement | null>(null);

    const captchaUrl = $derived(`${options.captcha_url}?${captchaNonce}`);

    $effect.pre(() => {
        if (initialized) {
            return;
        }

        mode = initialMode;
        email = initialEmail;
        message = notice || (expired ? "Your session has expired. Sign in again to continue." : "");
        initialized = true;
        if (initialMode === "demo") {
            void loginDemo();
        }
    });

    async function selectMode(nextMode: AuthMode): Promise<void> {
        mode = nextMode;
        message = "";
        errors = {};

        if (nextMode !== "demo") {
            return;
        }

        await loginDemo();
    }

    async function loginDemo(): Promise<void> {
        if (submitting || loadingDemo) {
            return;
        }

        loadingDemo = true;
        try {
            const response = await requestFirstPartyApi<AuthNavigation>("/api/auth/demo-login", { method: "POST" });
            window.location.assign(response.data.next_url);
        } catch (exception) {
            message = exception instanceof FirstPartyApiError ? exception.message : "Demo login could not be started.";
        } finally {
            loadingDemo = false;
        }
    }

    async function submit(event: SubmitEvent): Promise<void> {
        event.preventDefault();

        if (submitting) {
            return;
        }

        submitting = true;
        message = "";
        errors = {};

        try {
            const form = event.currentTarget as HTMLFormElement;
            const endpoint = mode === "register" ? "/api/auth/register" : "/api/auth/login";
            const response = await requestFirstPartyApi<AuthNavigation>(endpoint, {
                body: new FormData(form),
                method: "POST",
            });

            window.location.assign(response.data.next_url);
        } catch (exception) {
            if (exception instanceof FirstPartyApiError) {
                errors = exception.errors;
                message = exception.message;
                await tick();
                errorSummary?.focus();
            } else {
                message = "The request could not be completed. Please try again.";
                await tick();
                errorSummary?.focus();
            }
        } finally {
            submitting = false;
        }
    }

    function errorFor(field: string): string | undefined {
        return errors[field]?.[0];
    }
</script>

<GuestAuthLayout title={mode === "register" ? "Create your account" : "Welcome to WebGuard"} description={mode === "register" ? "Start monitoring the services your team depends on." : "Sign in to manage your monitorings, status pages, and notifications."} initialLocale={initialLocale} showPreferences={showPreferences}>
    <Surface variant="inset" role="group" class="mb-6 grid grid-cols-2 gap-1 overflow-visible p-1" aria-label="Authentication mode">
        <button type="button" class={`flex min-h-11 items-center justify-center rounded-control px-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-wg-focus ${mode === "login" ? "bg-wg-surface text-wg-text shadow-sm dark:bg-wg-surface-selected" : "text-wg-text-muted hover:bg-wg-surface-muted"}`} aria-pressed={mode === "login"} onclick={() => selectMode("login")}>Sign in</button>
        <button type="button" class={`flex min-h-11 items-center justify-center rounded-control px-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-wg-focus ${mode === "register" ? "bg-wg-surface text-wg-text shadow-sm dark:bg-wg-surface-selected" : "text-wg-text-muted hover:bg-wg-surface-muted"}`} aria-pressed={mode === "register"} onclick={() => selectMode("register")}>Register</button>
    </Surface>

    {#if message}
        <Alert.Root bind:ref={errorSummary} class="mb-5" variant={Object.keys(errors).length > 0 ? "destructive" : "default"} role={Object.keys(errors).length > 0 ? "alert" : "status"} tabindex={-1} aria-live={Object.keys(errors).length > 0 ? "assertive" : "polite"}>
            <Alert.Description>{message}</Alert.Description>
            {#if Object.keys(errors).length > 0}
                <ul class="mt-2 list-inside list-disc">
                    {#each Object.entries(errors) as [field, fieldErrors] (field)}
                        <li><a class="underline underline-offset-2" href={`#${field}`} onclick={(event) => { const target = document.querySelector<HTMLElement>(`[name="${CSS.escape(field)}"]`); if (target) { event.preventDefault(); target.focus(); } }}>{fieldErrors[0]}</a></li>
                    {/each}
                </ul>
            {/if}
        </Alert.Root>
    {/if}

    <form onsubmit={submit} novalidate>
        <FieldGroup class="grid gap-4">
            {#if mode === "register"}
                <Field label="Name" required error={errorFor("name")}><Input id="name" name="name" autocomplete="name" required /></Field>
            {/if}
            <Field label="Email" required error={errorFor("email")}><Input id="email" name="email" type="email" autocomplete={mode === "register" ? "username" : "email"} bind:value={email} required /></Field>
            <div class="grid gap-1">
                <Field label="Password" required error={errorFor("password")}>
                    <div class="relative">
                        <Input id="password" class="pr-12" name="password" type={passwordVisible ? "text" : "password"} autocomplete={mode === "register" ? "new-password" : "current-password"} bind:value={password} required />
                        <Button type="button" variant="quiet" class="absolute inset-y-1 right-1 min-h-0 w-10 px-0" aria-label={passwordVisible ? "Hide password" : "Show password"} aria-pressed={passwordVisible} onclick={() => (passwordVisible = !passwordVisible)}>
                            {#if passwordVisible}<EyeOffIcon class="size-4" aria-hidden="true" />{:else}<EyeIcon class="size-4" aria-hidden="true" />{/if}
                        </Button>
                    </div>
                </Field>
            </div>
            {#if mode === "login" || mode === "demo"}
                <Label class="flex items-center gap-2 text-sm text-wg-text-muted"><Checkbox name="remember" value="1" /> Keep me signed in</Label>
                <a class="text-sm font-bold text-wg-link no-underline hover:underline" href="/forgot-password">Forgot your password?</a>
            {:else}
                <div class="grid gap-1">
                    <Field label="Confirm password" required error={errorFor("password_confirmation")}>
                        <div class="relative">
                            <Input id="password_confirmation" class="pr-12" name="password_confirmation" type={confirmationVisible ? "text" : "password"} autocomplete="new-password" required />
                            <Button type="button" variant="quiet" class="absolute inset-y-1 right-1 min-h-0 w-10 px-0" aria-label={confirmationVisible ? "Hide password" : "Show password"} aria-pressed={confirmationVisible} onclick={() => (confirmationVisible = !confirmationVisible)}>
                                {#if confirmationVisible}<EyeOffIcon class="size-4" aria-hidden="true" />{:else}<EyeIcon class="size-4" aria-hidden="true" />{/if}
                            </Button>
                        </div>
                    </Field>
                </div>
                <Label class="flex items-start gap-3 text-sm leading-6 text-wg-text-muted"><Checkbox class="mt-1" name="terms" value="1" required /><span>I agree to the <a class="font-bold text-wg-link" href={options.terms_url} target="_blank" rel="noopener">terms of use</a> and <a class="font-bold text-wg-link" href={options.privacy_url} target="_blank" rel="noopener">privacy policy</a>.</span></Label>
                <Field label="Security check" required error={errorFor("captcha")}><div class="flex flex-col gap-3 sm:flex-row sm:items-center"><img class="h-14 w-[220px] rounded-lg border border-wg-border object-cover" src={captchaUrl} alt="Security check" /><Button type="button" variant="secondary" onclick={() => (captchaNonce = Date.now())}>Reload</Button></div><Input name="captcha" autocomplete="off" inputmode="text" required /></Field>
            {/if}
            <Button type="submit" loading={submitting}>{mode === "register" ? "Create account" : "Sign in"}</Button>
        </FieldGroup>
    </form>
    <div class="mt-4 border-t border-wg-border pt-4">
        <Button type="button" variant="secondary" class="w-full" loading={loadingDemo} onclick={loginDemo}>Try the demo</Button>
    </div>
    {#if showLegalLinks}
        <nav class="relative mt-8 flex flex-wrap justify-center gap-x-5 gap-y-2 pt-5 text-sm font-bold" aria-label="Legal links">
            <Separator class="absolute inset-x-0 top-0 bg-wg-border" />
            <a class="text-wg-text-muted no-underline hover:text-wg-text hover:underline" href={options.imprint_url} target="_blank" rel="noopener">Imprint</a>
            <a class="text-wg-text-muted no-underline hover:text-wg-text hover:underline" href={options.privacy_url} target="_blank" rel="noopener">Privacy Policy</a>
        </nav>
    {/if}
</GuestAuthLayout>
