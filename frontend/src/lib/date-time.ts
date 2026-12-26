/** Formats an instant for a `datetime-local` input, in the time zone of the browser. */
export function toLocalInput(date: Date): string {
    return new Date(date.getTime() - date.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
}

/** Reads the value of a `datetime-local` input, which has no offset, in the time zone of the browser. */
export function fromLocalInput(value: string): string {
    return new Date(value).toISOString();
}
