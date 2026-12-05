import { error } from "@sveltejs/kit";

export async function load({ fetch, params }) {
    const [response, schedulesResponse, policiesResponse] = await Promise.all([
        fetch(`/api/teams/${params.id}`, {
            headers: { Accept: "application/json" },
        }),
        fetch(`/api/teams/${params.id}/on-call-schedules`, {
            headers: { Accept: "application/json" },
        }),
        fetch(`/api/teams/${params.id}/escalation-policies`, {
            headers: { Accept: "application/json" },
        }),
    ]);

    if (!response.ok)
        error(response.status, "Team workspace could not be loaded.");
    if (!schedulesResponse.ok)
        error(schedulesResponse.status, "On-call schedules could not be loaded.");

    return {
        data: (await response.json() as { data: TeamWorkspace }).data,
        schedules: (await schedulesResponse.json() as { data: OnCallSchedule[] }).data,
        policies: policiesResponse.ok ? (await policiesResponse.json() as { data: EscalationPolicy[] }).data : [],
        policiesError: policiesResponse.ok ? null : "Policy options are unavailable. Reload to try again; existing selections remain unchanged.",
    };
}

export interface OnCallSchedule {
    id: string;
    name: string;
    timezone: string;
    needs_review: boolean;
    can_manage: boolean;
    coverage_warning: boolean;
    coverage_gaps: Array<{ starts_at: string; ends_at: string }>;
    layers: OnCallLayer[];
}

export interface OnCallLayer {
    id: string;
    name: string;
    position: number;
    rotation_type: "daily" | "weekly" | "custom";
    rotation_days: number | null;
    handoff_time: string;
    start_date: string;
    weekdays: number[] | null;
    starts_at: string | null;
    ends_at: string | null;
    participants: Array<{ id: string; name: string }>;
}

export interface OnCallShift {
    user_id: string;
    user_name: string;
    starts_at: string;
    ends_at: string;
}

export interface EscalationPolicyStep {
    id?: string;
    position?: number;
    delay_minutes: number;
    target_type: "on_call" | "user" | "team_admins" | "team_channel";
    target_user: { id: string; name: string } | null;
    target_schedule: { id: string; name: string } | null;
    channel: string | null;
}

export interface EscalationPolicy {
    id: string;
    name: string;
    repeat_count: number;
    steps: EscalationPolicyStep[];
}

export interface EscalationPreview {
    minute: number;
    pages: Array<{
        minute: number;
        step: number;
        target_type: EscalationPolicyStep["target_type"];
        channel: string | null;
        users: Array<{ id: string; name: string }>;
        fallback: boolean;
    }>;
}

export interface TeamWorkspace {
    id: string;
    name: string;
    description: string | null;
    monitoring_count: number;
    can_manage: boolean;
    members: {
        id: string;
        user_id: string;
        name: string;
        email: string;
        role: "admin" | "member";
    }[];
    invitations: {
        id: string;
        email: string;
        role: "admin" | "member";
        expires_at: string | null;
    }[];
}
