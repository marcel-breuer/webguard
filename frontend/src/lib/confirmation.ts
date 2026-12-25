export interface ConfirmationRequest {
    title: string;
    description: string;
    confirmLabel?: string;
    replacements?: Record<string, string>;
}

export function requestConfirmation(request: ConfirmationRequest): Promise<boolean> {
    return new Promise((resolve) => {
        window.dispatchEvent(new CustomEvent("webguard:confirm", { detail: { ...request, resolve } }));
    });
}
