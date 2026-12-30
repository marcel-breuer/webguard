import type { ConfirmationRequest } from "./confirmation.ts";

export interface AdminUserAction { label: string; endpoint: string; confirm?: ConfirmationRequest; }

export function adminUserActions(user: Record<string, unknown>, currentUserId: string): AdminUserAction[] {
    const endpoint = `/api/admin/users/${user.id}`;
    const actions: AdminUserAction[] = user.email_verified_at ? [] : [{ label: "Verify email", endpoint: `${endpoint}/verify` }];

    if (user.suspended_at) {
        actions.push({ label: "Reactivate", endpoint: `${endpoint}/unsuspend` });
    } else if (user.id !== currentUserId && user.role !== "demo") {
        actions.push({
            label: "Suspend",
            endpoint: `${endpoint}/suspend`,
            confirm: {
                title: "Suspend user?",
                description: ":name will be signed out and cannot sign in until an administrator reactivates the account. Monitorings and alerts keep running.",
                confirmLabel: "Suspend",
                replacements: { name: String(user.email) },
            },
        });
    }

    return actions;
}
