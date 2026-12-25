<script lang="ts">
    import CheckIcon from "@lucide/svelte/icons/check";
    import ChevronDownIcon from "@lucide/svelte/icons/chevron-down";
    import XIcon from "@lucide/svelte/icons/x";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import { Button } from "#lib/components/ui/button/index.ts";
    import { Command as CommandPrimitive } from "bits-ui";
    import * as Command from "#lib/components/ui/command/index.ts";
    import { Input } from "#lib/components/ui/input/index.ts";
    import { NativeSelect } from "#lib/components/ui/native-select/index.ts";
    import * as Popover from "#lib/components/ui/popover/index.ts";
    import type { Snippet } from "svelte";
    import type { HTMLSelectAttributes } from "svelte/elements";
    import { useFieldContext } from "#lib/components/field-context.svelte.ts";
    import { tick } from "svelte";

    export interface SelectOption {
        value: string;
        label: string;
        disabled?: boolean;
    }

    interface Props extends Omit<HTMLSelectAttributes, "value" | "multiple"> {
        value?: string | string[];
        options?: SelectOption[];
        children?: Snippet;
        width?: "full" | "compact";
        density?: "default" | "compact";
        multiple?: boolean;
        searchable?: boolean;
        placeholder?: string;
        searchPlaceholder?: string;
        noOptionsLabel?: string;
        noResultsLabel?: string;
        selectAllLabel?: string;
        clearLabel?: string;
        onValueChange?: (value: string | string[]) => void;
    }

    let {
        value = $bindable<string | string[]>(""),
        options,
        children,
        width = "full",
        density = "default",
        multiple = false,
        searchable,
        placeholder = "Select an option",
        searchPlaceholder = "Search options",
        noOptionsLabel = "No options available.",
        noResultsLabel = "No matching options found.",
        selectAllLabel = "Select all",
        clearLabel = "Clear selection",
        onValueChange,
        onchange,
        name,
        disabled = false,
        required = false,
        id,
        form,
        title,
        class: className = "",
        ...attributes
    }: Props = $props();

    let open = $state(false);
    let query = $state("");
    let searchInput = $state<HTMLInputElement | null>(null);
    let sourceSelect = $state<HTMLSelectElement | null>(null);
    let content = $state<HTMLElement | null>(null);
    let slotOptions = $state<SelectOption[]>([]);
    const uid = $props.id();
    const fieldContext = useFieldContext();
    const controlId = $derived(id ?? fieldContext?.id);
    const describedBy = $derived([attributes["aria-describedby"], fieldContext?.describedBy].filter(Boolean).join(" ") || undefined);

    const selectedValues = $derived(Array.isArray(value) ? value : multiple && value === "" ? [] : [value]);
    const availableOptions = $derived(options ?? slotOptions);
    const selectedOptions = $derived(availableOptions.filter((option) => selectedValues.includes(option.value)));
    const showSearch = $derived(searchable ?? availableOptions.length > 8);
    const filteredOptions = $derived(availableOptions.filter((option) => option.label.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase())));
    const selectableOptions = $derived(filteredOptions.filter((option) => !option.disabled));
    const allFilteredSelected = $derived(selectableOptions.length > 0 && selectableOptions.every((option) => selectedValues.includes(option.value)));
    const hasSelection = $derived(multiple ? selectedValues.length > 0 : selectedValues[0] !== "");
    const canClear = $derived(hasSelection && (multiple || (options !== undefined && !required)));
    const widthClass = $derived(width === "full" ? "w-full" : "w-32");
    const densityClass = $derived(density === "default" ? "min-h-9 px-3 py-1.5 text-sm" : "min-h-9 px-2.5 py-1.5 text-sm");
    const controlClass = $derived(`border border-wg-control-border text-wg-text transition-colors hover:border-wg-text-muted focus:border-wg-accent focus:ring-2 focus:ring-wg-focus/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus disabled:cursor-not-allowed disabled:bg-wg-surface-muted disabled:text-wg-text-muted ${densityClass} ${className}`);

    function select(option: SelectOption): void {
        if (option.disabled) return;

        if (multiple) {
            value = selectedValues.includes(option.value)
                ? selectedValues.filter((selected) => selected !== option.value)
                : [...selectedValues, option.value];
        } else {
            value = option.value;
            open = false;
            query = "";
        }
        void notifyChange();
    }

    function toggleAll(): void {
        const available = new Set(selectableOptions.map((option) => option.value));
        value = allFilteredSelected
            ? selectedValues.filter((selected) => !available.has(selected))
            : [...new Set([...selectedValues, ...available])];
        void notifyChange();
    }

    async function notifyChange(): Promise<void> {
        onValueChange?.(value);
        await tick();
        sourceSelect?.dispatchEvent(new Event("change", { bubbles: true }));
    }

    function handleSearchKeydown(event: KeyboardEvent): void {
        if (event.key === "Backspace" && query === "" && multiple) {
            const lastOption = selectedOptions.at(-1);
            if (lastOption && !lastOption.disabled) select(lastOption);
        }
    }

    $effect(() => {
        if (options !== undefined || !sourceSelect) return;

        const syncOptions = (): void => {
            slotOptions = Array.from(sourceSelect?.options ?? []).map((option) => ({
                value: option.value,
                label: option.textContent?.trim() ?? "",
                disabled: option.disabled,
            }));
        };

        syncOptions();
        const observer = new MutationObserver(syncOptions);
        observer.observe(sourceSelect, { childList: true, subtree: true, characterData: true, attributes: true });
        return () => observer.disconnect();
    });
</script>

<div class={`relative ${widthClass}`}>
    <!-- Carries required validation and the change event. Selections are made in the popover. -->
    <NativeSelect bind:ref={sourceSelect} bind:value={() => (multiple ? selectedValues : value), () => {}} multiple={multiple} {required} {form} {onchange} wrapperClass="sr-only absolute" tabindex={-1} aria-hidden="true">
        {#if options !== undefined}
            {#each options as option (option.value)}<option value={option.value} disabled={option.disabled}>{option.label}</option>{/each}
        {:else}
            {@render children?.()}
        {/if}
    </NativeSelect>
    {#if name}
        {#if multiple}
            {#each selectedValues as selected}<input {name} {form} {disabled} type="hidden" value={selected} />{/each}
        {:else}
            <input {name} {form} {disabled} type="hidden" value={Array.isArray(value) ? value[0] ?? "" : value} />
        {/if}
    {/if}
        <Popover.Root bind:open onOpenChange={(nextOpen) => { if (!nextOpen) query = ""; }}>
            <Popover.Trigger variant="control" id={controlId} title={title ?? undefined} {disabled} aria-label={attributes["aria-label"]} aria-labelledby={attributes["aria-labelledby"]} aria-describedby={describedBy} aria-invalid={fieldContext?.invalid ? "true" : attributes["aria-invalid"]}
                class={`flex w-full items-center gap-2 pr-16 text-left outline-none ${controlClass}`}
                onkeydown={(event) => {
                    if (!open && (event.key === "ArrowDown" || event.key === "ArrowUp")) {
                        event.preventDefault();
                        open = true;
                    }
                }}
            >
                <span class="flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
                    {#if multiple && selectedOptions.length > 0}
                        {#each selectedOptions as option (option.value)}
                            <Badge variant="neutral" class="block max-w-full truncate px-2 py-0.5 leading-normal text-wg-text">{option.label}</Badge>
                        {/each}
                    {:else if selectedOptions[0]}
                        <span class="truncate">{selectedOptions[0].label}</span>
                    {:else if options === undefined && availableOptions.length === 0}
                        <span class="text-wg-text-muted"> </span>
                    {:else}
                        <span class="text-wg-text-muted">{placeholder}</span>
                    {/if}
                </span>
                <ChevronDownIcon class={`size-4 shrink-0 text-wg-text transition-transform ${open ? "rotate-180" : ""}`} />
            </Popover.Trigger>
            <Popover.Content bind:ref={content} variant="default" portalProps={{ disabled: true }} class="w-(--bits-popover-anchor-width) p-1"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    if (showSearch) searchInput?.focus();
                    else content?.querySelector<HTMLElement>("[data-command-root]")?.focus();
                }}
            >
                <Command.Root shouldFilter={false} loop value={selectedOptions[0] ? `option:${selectedOptions[0].value}` : undefined} class="bg-transparent outline-none">
                    {#if showSearch}<div class="p-1">
                        <CommandPrimitive.Input value={query}>
                            {#snippet child({ props })}
                                <Input {...props} bind:ref={searchInput} bind:value={query} aria-label={searchPlaceholder} placeholder={searchPlaceholder} class="min-h-9" onkeydown={handleSearchKeydown} />
                            {/snippet}
                        </CommandPrimitive.Input>
                    </div>{/if}
                    <Command.List id={`${uid}-options`} aria-label={placeholder} aria-multiselectable={multiple || undefined} class="max-h-64">
                        <CommandPrimitive.Viewport onpointerdown={(event) => event.preventDefault()} onclick={(event) => event.preventDefault()}>
                            <Command.Group>
                                {#if multiple && selectableOptions.length > 0}
                                    <Command.Item value="select-all" class="min-h-10 font-semibold" onSelect={toggleAll}>
                                        <CheckIcon class={allFilteredSelected ? "text-wg-text" : "invisible"} />
                                        {selectAllLabel}
                                    </Command.Item>
                                {/if}
                                {#each filteredOptions as option (option.value)}
                                    <Command.Item value={`option:${option.value}`} disabled={option.disabled} aria-checked={multiple ? selectedValues.includes(option.value) : undefined} class="min-h-10" onSelect={() => select(option)}>
                                        <CheckIcon class={selectedValues.includes(option.value) ? "text-wg-text" : "invisible"} />
                                        <span class="min-w-0 truncate">{option.label}</span>
                                    </Command.Item>
                                {/each}
                            </Command.Group>
                            {#if filteredOptions.length === 0}
                                <Command.Empty>{availableOptions.length === 0 ? noOptionsLabel : noResultsLabel}</Command.Empty>
                            {/if}
                        </CommandPrimitive.Viewport>
                    </Command.List>
                </Command.Root>
            </Popover.Content>
        </Popover.Root>
        {#if canClear}
            <Button variant="ghost" size="icon-lg" {disabled} class="absolute top-1/2 right-8 size-10 min-h-10 -translate-y-1/2 border-0 p-0 active:-translate-y-1/2" aria-label={clearLabel}
                onclick={() => { value = multiple ? [] : ""; query = ""; void notifyChange(); }}
            >
                <XIcon class="size-3.5" />
            </Button>
        {/if}
    </div>
