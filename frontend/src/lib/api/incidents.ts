import type { PaginationMeta } from "#lib/api/monitoring.ts";

export interface IncidentAnalyticsResponse {
    data: {
        overview: {
            overall_state: "healthy" | "degraded" | "attention" | "new";
            summary: Record<"total" | "healthy" | "down" | "unknown" | "paused" | "maintenance", number>;
        };
        groups: Array<OperationalSummary & { id: string; name: string; monitoring_count: number }>;
        status_pages: Array<OperationalSummary & { id: string; name: string; is_public: boolean; component_count: number }>;
        filters: IncidentAnalyticsFilters;
        filter_options: {
            incident_types: AnalyticsOption[];
            severities: AnalyticsOption[];
            customer_impacts: AnalyticsOption[];
        };
        metrics: { total: number; resolved: number; open: number; mttr_minutes: number | null };
        trend: { points: IncidentTrendPoint[]; max: number };
        repeat_services: Array<{ service: string; count: number }>;
        distributions: {
            by_type: AnalyticsDistribution[];
            by_severity: AnalyticsDistribution[];
            by_impact: AnalyticsDistribution[];
        };
        open_incidents: IncidentAnalyticsItem[];
        incidents: IncidentAnalyticsItem[];
    };
    meta: { as_of: string; incident_pagination: PaginationMeta };
}

export interface IncidentAnalyticsFilters {
    days: 30 | 90 | 365;
    incident_type: string | null;
    severity: string | null;
    customer_impact: string | null;
    affected_service: string | null;
    sort: "status" | "affected_service" | "down_at" | "up_at";
    direction: "asc" | "desc";
}

export interface AnalyticsOption { value: string; label: string; }
export interface AnalyticsDistribution { key: string; label: string; count: number; }
export interface IncidentTrendPoint { label: string; date: string; count: number; x: number; y: number; }
export interface OperationalSummary { total: number; healthy: number; down: number; attention: number; state: "healthy" | "degraded" | "attention" | "new"; }

export interface IncidentAnalyticsItem {
    id: string;
    monitoring_id: string;
    monitoring_name: string;
    affected_service: string;
    status: "open" | "resolved";
    incident_type: string;
    severity: string;
    customer_impact: string;
    problem_description: string | null;
    down_at: string;
    up_at: string | null;
    duration_minutes: number | null;
}

export interface IncidentWorkspace {
    id: string;
    acknowledgement: { acknowledged_at: string | null; acknowledged_by: string | null; can_acknowledge: boolean };
    escalation: { policy_id: string | null; step: number; step_count: number; iteration: number; next_at: string | null; stopped_at: string | null };
    monitoring: { id: string; name: string; target: string };
    lifecycle: { state: "open" | "resolved"; opened_at: string | null; resolved_at: string | null };
    metadata: {
        incident_type: string | null;
        severity: string | null;
        affected_service: string | null;
        customer_impact: string | null;
        contributing_category: string | null;
        problem_description: string | null;
        resolution_description: string | null;
    };
    updates: Array<{
        id: string;
        status: string;
        message: string;
        is_automatic: boolean;
        published_at: string | null;
    }>;
    follow_ups: Array<{
        id: string;
        title: string;
        description: string | null;
        status: string;
        assigned_user: { id: string; name: string } | null;
        due_at: string | null;
        completed_at: string | null;
        external_url: string | null;
        updated_at: string | null;
    }>;
    timeline: Array<{
        id: string | null;
        title: string;
        description: string | null;
        occurred_at: string;
        source_type: string;
        can_edit: boolean;
    }>;
}

export interface IncidentWorkspaceResponse { data: IncidentWorkspace; }
