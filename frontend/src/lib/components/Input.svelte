<script lang="ts">
    import { Input as InputPrimitive } from "#lib/components/ui/input/index.ts";
    import { formatLocale } from "#lib/i18n/format.ts";
    import type { HTMLInputAttributes } from "svelte/elements";
    import { useFieldContext } from "#lib/components/field-context.svelte.ts";

    interface Props extends Omit<HTMLInputAttributes, "value"> {
        value?: string | number | readonly string[];
    }

    let { value = $bindable(), class: className = "", type, lang, ...attributes }: Props = $props();
    const localizedInputTypes = new Set(["date", "datetime-local", "month", "number", "time", "week"]);
    const inputLocale = $derived(lang ?? (localizedInputTypes.has(type ?? "") ? formatLocale() : undefined));
    const fieldContext = useFieldContext();
    const inputId = $derived(attributes.id ?? fieldContext?.id);
    const describedBy = $derived([attributes["aria-describedby"], fieldContext?.describedBy].filter(Boolean).join(" ") || undefined);
</script>

<InputPrimitive {...attributes} id={inputId} aria-describedby={describedBy} aria-invalid={fieldContext?.invalid ? "true" : attributes["aria-invalid"]} {type} lang={inputLocale} bind:value class={className} />
