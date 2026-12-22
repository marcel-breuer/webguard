import { getContext, setContext } from "svelte";

export interface FieldContext {
	id: string;
	describedBy?: string;
	invalid: boolean;
}

const fieldContextKey = Symbol("field-context");

export function provideFieldContext(context: FieldContext): void {
	setContext(fieldContextKey, context);
}

export function useFieldContext(): FieldContext | undefined {
	return getContext<FieldContext | undefined>(fieldContextKey);
}
