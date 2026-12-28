<script lang="ts">
    import { FieldError } from "#lib/components/ui/field/index.ts";
    import * as DropdownMenu from "#lib/components/ui/dropdown-menu/index.ts";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { interfaceLocales, type LocaleOption } from "#lib/i18n/locales.ts";
    import NavIcon from "#lib/components/NavIcon.svelte";
    import ChevronDownIcon from "@lucide/svelte/icons/chevron-down";

    interface Props {
        initialLocale: string;
        options?: LocaleOption[];
        endpoint?: string | null;
        menuAlign?: "left" | "right";
        menuPlacement?: "above" | "below";
        variant?: "sidebar" | "surface";
        open?: boolean;
        onOpen?: () => void;
    }

    let { initialLocale, options = interfaceLocales, endpoint = "/api/locale", menuAlign = "left", menuPlacement = "above", variant = "sidebar", open = $bindable(false), onOpen }: Props = $props();
    let locale = $state("");
    let saving = $state(false);
    let error = $state("");

    $effect(() => {
        locale = initialLocale;
    });

    async function select(nextLocale: string): Promise<void> {
        if (saving || nextLocale === locale) {
            return;
        }

        saving = true;
        error = "";

        try {
            if (endpoint === null) {
                const response = await fetch("/locale", {
                    body: JSON.stringify({ locale: nextLocale }),
                    headers: { "Content-Type": "application/json" },
                    method: "POST",
                });
                if (!response.ok) throw new Error("Language could not be saved.");
            } else {
                await requestFirstPartyApi<{ locale: string }>(endpoint, {
                    body: JSON.stringify({ locale: nextLocale }),
                    method: "PATCH",
                });
            }

            window.location.reload();
        } catch (exception) {
            error = exception instanceof FirstPartyApiError ? exception.message : "Language could not be saved.";
            saving = false;
        }
    }


    function handleOpenChange(nextOpen: boolean): void {
        if (nextOpen) onOpen?.();
    }
</script>

<DropdownMenu.Root bind:open onOpenChange={handleOpenChange}>
    <DropdownMenu.Trigger class={`wg-control flex h-11 min-h-11 w-12 cursor-pointer items-center justify-center gap-1 border px-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus ${variant === "surface" ? "border-wg-border text-wg-text" : "border-wg-border text-wg-text-muted hover:text-wg-text"}`} aria-label="Language" title="Language">
        <NavIcon name="globe" /><ChevronDownIcon class="size-3" aria-hidden="true" />
    </DropdownMenu.Trigger>
    <DropdownMenu.Content variant="default" preventScroll={false} portalProps={{ disabled: true }} align={menuAlign === "right" ? "end" : "start"} side={menuPlacement === "below" ? "bottom" : "top"} sideOffset={8} class="w-48 gap-2 p-2" aria-label="Language" aria-busy={saving}>
        <DropdownMenu.Label class="px-1 text-sm font-bold text-wg-text">Language</DropdownMenu.Label>
        <DropdownMenu.RadioGroup aria-label="Language" class="grid w-full gap-1"
            bind:value={() => locale, (value) => { if (value) void select(value); }}
        >
            {#each options as option (option.value)}
                <DropdownMenu.RadioItem value={option.value} disabled={saving} class="min-h-10 justify-between px-3 font-bold data-[state=checked]:bg-wg-accent data-[state=checked]:text-wg-accent-contrast [&_[data-slot=dropdown-menu-radio-item-indicator]]:hidden">
                    <span>{option.label}</span><span class="text-xs font-extrabold tracking-[0.08em]">{option.shortLabel}</span>
                </DropdownMenu.RadioItem>
            {/each}
        </DropdownMenu.RadioGroup>
        {#if error}<FieldError class="text-[0.8125rem] text-wg-danger">{error}</FieldError>{/if}
    </DropdownMenu.Content>
</DropdownMenu.Root>
