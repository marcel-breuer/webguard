import { describe, expect, it } from "bun:test";
import { adminUserActions } from "../../src/lib/admin-users.ts";

const user = { id: "user-1", email: "user@example.com", role: "regular", email_verified_at: "2026-01-01T00:00:00Z", suspended_at: null };
const labels = (overrides: Record<string, unknown> = {}, currentUserId = "admin-1"): string[] => adminUserActions({ ...user, ...overrides }, currentUserId).map((action) => action.label);

describe("adminUserActions", () => {
    it("asks for confirmation before suspending an active user", () => {
        const [suspend] = adminUserActions(user, "admin-1");

        expect(suspend.endpoint).toBe("/api/admin/users/user-1/suspend");
        expect(suspend.confirm?.title).toBe("Suspend user?");
        expect(suspend.confirm?.replacements).toEqual({ name: "user@example.com" });
    });

    it("reactivates a suspended user without confirmation", () => {
        expect(adminUserActions({ ...user, suspended_at: "2026-01-02T00:00:00Z" }, "admin-1")).toEqual([
            { label: "Reactivate", endpoint: "/api/admin/users/user-1/unsuspend" },
        ]);
    });

    it("does not offer suspension for the signed-in admin or demo accounts", () => {
        expect(labels({ role: "admin" }, "user-1")).toEqual([]);
        expect(labels({ role: "demo" })).toEqual([]);
        expect(labels({ role: "admin" })).toEqual(["Suspend"]);
    });

    it("keeps email verification next to the suspension actions", () => {
        expect(labels({ email_verified_at: null })).toEqual(["Verify email", "Suspend"]);
        expect(labels({ email_verified_at: null, suspended_at: "2026-01-02T00:00:00Z" })).toEqual(["Verify email", "Reactivate"]);
    });
});
