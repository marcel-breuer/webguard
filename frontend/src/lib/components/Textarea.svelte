<script lang="ts">
    import { Textarea as TextareaPrimitive } from "#lib/components/ui/textarea/index.ts";
    import type { HTMLTextareaAttributes } from "svelte/elements";
    import { useFieldContext } from "#lib/components/field-context.svelte.ts";

    interface Props extends Omit<HTMLTextareaAttributes, "value"> {
        value?: string;
    }

    let { value = $bindable(), class: className = "", ...attributes }: Props = $props();
    const fieldContext = useFieldContext();
    const textareaId = $derived(attributes.id ?? fieldContext?.id);
    const describedBy = $derived([attributes["aria-describedby"], fieldContext?.describedBy].filter(Boolean).join(" ") || undefined);
</script>

<TextareaPrimitive {...attributes} id={textareaId} aria-describedby={describedBy} aria-invalid={fieldContext?.invalid ? "true" : attributes["aria-invalid"]} bind:value class={className} />
