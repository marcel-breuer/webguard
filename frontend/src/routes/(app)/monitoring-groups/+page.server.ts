import { error } from "@sveltejs/kit";

export async function load({ fetch }) {
    const headers = { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" };
    const [groupsResponse, assignmentsResponse] = await Promise.all([
        fetch("/api/monitoring-groups?per_page=100", { headers }),
        fetch("/api/monitoring-groups/assignment-options?per_page=100", { headers }),
    ]);

    if (!groupsResponse.ok) {
        error(groupsResponse.status, "Monitoring groups could not be loaded.");
    }

    const assignments = assignmentsResponse.ok
        ? await assignmentsResponse.json() as { data: MonitoringAssignment[]; escalation_policies: EscalationPolicy[] }
        : { data: [], escalation_policies: [] };

    const groups = await groupsResponse.json() as { data: MonitoringGroup[] };
    const groupsWithHealth = await Promise.all(groups.data.map(async (group) => {
        const response = await fetch(`/api/monitoring-groups/${group.id}`, { headers });
        if (!response.ok) return { ...group, health: { up: 0, down: 0, unknown: group.assignable_monitoring_count } };
        const detail = await response.json() as { data: MonitoringGroup };
        const counts = { up: 0, down: 0, unknown: 0 };
        for (const assignment of detail.data.assignments ?? []) counts[assignment.status ?? "unknown"]++;
        return { ...group, health: counts };
    }));

    return {
        groups: { ...groups, data: groupsWithHealth },
        assignments: { data: assignments.data },
        escalationPolicies: assignmentsResponse.ok ? assignments.escalation_policies ?? [] : null,
        escalationPoliciesError: assignmentsResponse.ok ? null : "Policy options are unavailable. Reload to try again; existing selections remain unchanged.",
    };
}

export interface MonitoringAssignment { id: string; name: string; target: string; status?: "up" | "down" | "unknown"; }
export interface EscalationPolicy { id: string; name: string; team_name: string; }
export interface MonitoringGroup {
    id: string;
    name: string;
    description: string | null;
    sla: { target_percentage: number | null; monthly_reports_enabled: boolean };
    escalation_policy: { id: string; name: string } | null;
    assignable_monitoring_count: number;
    assignments: MonitoringAssignment[];
    health?: { up: number; down: number; unknown: number };
}
