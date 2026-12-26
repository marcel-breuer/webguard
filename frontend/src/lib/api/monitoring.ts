export interface PaginationMeta {
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface DashboardService {
    id: string;
    name: string;
    target: string;
    type: string | null;
    group: string;
    status: string;
    open_incident: boolean;
    is_flapping: boolean;
    flapping_stable_since: string | null;
    last_checked_at: string | null;
    response_time_ms: number | null;
}

export interface DashboardResponse {
    data: {
        overall_state: string;
        summary: Record<"total" | "healthy" | "down" | "unknown" | "paused" | "maintenance", number>;
        services: DashboardService[];
        attention: Array<{
            type: string;
            count: number | null;
            monitoring_id: string | null;
            monitoring_name: string | null;
            monitoring_target: string | null;
        }>;
        attention_details: Array<{
            type: "incident" | "down" | "unknown" | "stale" | "certificate" | "domain" | "performance";
            monitoring_id: string;
            monitoring_name: string;
            monitoring_target: string;
            reason: string;
            since: string | null;
            days_left: number | null;
            incident_id: string | null;
        }>;
        maintenance: Array<{
            monitoring_id: string;
            monitoring_name: string;
            monitoring_target: string;
            status: "active" | "upcoming";
            starts_at: string | null;
            ends_at: string | null;
        }>;
        recent_incidents: Array<{
            id: string;
            monitoring_id: string | null;
            monitoring_name: string | null;
            monitoring_target: string | null;
            down_at: string | null;
            up_at: string | null;
            resolved: boolean;
        }>;
        on_call: {
            on_call_now: Array<{ team_id: string; team_name: string; schedule_id: string; schedule_name: string; user_id: string; user_name: string }>;
            my_next_shift: { team_id: string; team_name: string; schedule_id: string; schedule_name: string; starts_at: string; ends_at: string } | null;
        };
        trend: Array<{
            date: string;
            label: string;
            uptime_percentage: number | null;
            has_data: boolean;
        }>;
        failed_delivery_count: number;
        recommended_action: string;
        capabilities: {
            can_create_monitoring: boolean;
            can_manage_maintenance: boolean;
        };
    };
    meta: {
        as_of: string;
        service_pagination: PaginationMeta;
    };
}

export interface MonitoringSummary {
    id: string;
    name: string;
    target: string;
    type: string | null;
    lifecycle_status: "active" | "paused";
    groups: Array<{ id: string; name: string }>;
    tags: MonitoringTag[];
    latest_check: {
        status: "up" | "down" | "unknown";
        checked_at: string | null;
        response_time_ms: number | null;
    } | null;
    open_incident: boolean;
    can_manage?: boolean;
    check_locations?: Array<{ code: string; name: string }>;
    initial_results_wait_minutes?: number | null;
    maintenance: {
        starts_at: string | null;
        ends_at: string | null;
        has_recurring_window: boolean;
    };
}

export interface MonitoringTag {
    id: string;
    name: string;
    color: string | null;
    team_id?: string | null;
}

export interface MonitoringListResponse {
    data: MonitoringSummary[];
    links: Record<string, string | null>;
    meta: PaginationMeta & {
        as_of: string;
        counts?: { all: number; attention: number; paused: number; maintenance: number };
        timeline?: Array<{ date: string; uptime: number; downtime: number; unknown: number }>;
        groups?: Array<{ id: string; name: string }>;
    };
}

export interface MonitoringHeatmapPoint {
    uptime: number;
    downtime: number;
}

export interface MonitoringCardPayload {
    status: "up" | "down" | "unknown" | null;
    since: string | null;
    heatmap: MonitoringHeatmapPoint[];
}

export interface MonitoringCardsResponse {
    data: Record<string, MonitoringCardPayload>;
    summary: {
        attention: number;
        healthy: number;
        paused: number;
        maintenance: number;
    };
}

export interface MonitoringFormConfiguration {
    id: string;
    name: string;
    type: MonitoringType;
    target: string;
    status: "active" | "paused";
    public_label_enabled: boolean;
    port: number | null;
    keyword: string | null;
    dns_record_type: string | null;
    dns_expected_values: string[] | null;
    timeout: number | null;
    check_interval_minutes: number | null;
    http_method: "get" | "post" | "put" | "patch" | "delete" | null;
    expected_http_statuses: string | null;
    response_time_degradation_percent: number | null;
    preferred_locations: string[];
    group_ids: string[];
    tags?: MonitoringTag[];
    can_assign_groups: boolean;
    ownership: {
        type: "private" | "team";
        team_id: string | null;
        team_name: string | null;
    };
    notification_on_failure: boolean;
    notification_channels: string[] | null;
    incident_repeat_interval_minutes: number | null;
    escalation_policy_id: string | null;
    failure_confirmation_threshold: number | null;
    ssl_expiry_warning_days: number | null;
    heartbeat_interval_minutes: number | null;
    heartbeat_grace_minutes: number | null;
    server_health_cpu_threshold_percent: number | null;
    server_health_ram_threshold_percent: number | null;
    server_health_storage_threshold_percent: number | null;
    server_health_report_interval_minutes: number | null;
    server_health_grace_minutes: number | null;
}

export type MonitoringType = "http" | "ping" | "keyword" | "port" | "heartbeat" | "server_health" | "domain_expiration" | "dns_record";

export interface MonitoringFormOptions {
    public_status_label: string;
    public_status_enabled_label: string;
    types: MonitoringType[];
    locations: string[];
    location_options: Array<{ code: string; name: string }>;
    groups: Array<{ id: string; name: string }>;
    teams: Array<{ id: string; name: string; escalation_policies: Array<{ id: string; name: string }> }>;
    notification_channels: string[];
    monitoring: MonitoringFormConfiguration | null;
}

export interface MonitoringMutationResult {
    id: string;
    name: string;
    type: MonitoringType;
    lifecycle_status: "active" | "paused";
    check_interval_minutes?: number | null;
    response_time_degradation_percent?: number | null;
}

export interface MonitoringDetailData {
    type_results: {
        type: string;
        dns_record_type: string | null;
        expected_values: string[];
        expected_http_statuses: string | null;
        keyword: string | null;
        port: number | null;
        heartbeat_interval_minutes: number | null;
        heartbeat_grace_minutes: number | null;
        heartbeat_last_signal_at: string | null;
        heartbeat_next_deadline_at: string | null;
        domain_expires_at: string | null;
        domain_days_left: number | null;
        domain_registrar: string | null;
        domain_checked_at: string | null;
        ssl_days_left: number | null;
        ssl_expiry_warning_days: number;
        locations: Array<{
            code: string;
            checked_at: string | null;
            status: "up" | "down" | "unknown" | null;
            http_status_code: number | null;
            transport_succeeded: boolean | null;
            observed_values: string[] | null;
            keyword_matched: boolean | null;
            connection_succeeded: boolean | null;
        }>;
    };
    summary: {
        id: string;
        name: string;
        target: string;
        type: string;
        lifecycle_status: "active" | "paused";
        check_interval_minutes?: number | null;
        public_status_enabled: boolean;
        sla_badge_script_url: string;
        ownership: { type: "private" | "team"; can_manage: boolean; name: string | null };
        groups: Array<{ id: string; name: string }>;
        check_regions: string[];
        notification_channels: string[];
        status_pages: Array<{ id: string; name: string }>;
        open_incident: boolean;
    };
    current_check: {
        status: "up" | "down" | "unknown";
        checked_at: string | null;
        interval: number | null;
        status_code: number | null;
        regional_consensus?: RegionalConsensusSnapshot;
    };
    heatmap: MonitoringHeatmapPoint[];
    availability: {
        has_data: boolean;
        uptime: { percentage: number | null };
        downtime: { percentage: number | null; incidents_count: number };
        unknown: { percentage: number | null };
    };
    availability_periods: Record<string, {
        has_data: boolean;
        uptime: { percentage: number | null };
        downtime: { percentage: number | null; incidents_count: number };
        unknown: { percentage: number | null };
    }>;
    response_times: {
        data: Array<{ date: string; avg: number | null; min: number | null; max: number | null }>;
        aggregated: { avg: number | null; min: number | null; max: number | null };
    };
    incidents: Array<{
        id: string;
        down_at: string;
        up_at: string | null;
        consensus_snapshot: RegionalConsensusSnapshot | null;
        diagnosis: IncidentDiagnosis | null;
        acknowledgement: { acknowledged_at: string | null; acknowledged_by: string | null; can_acknowledge: boolean };
        escalation: { step: number; step_count: number; iteration: number; next_at: string | null };
    }>;
    maintenance: {
        active: boolean;
        starts_at: string | null;
        ends_at: string | null;
        has_recurring_window: boolean;
    };
    uptime_calendar: Record<string, {
        days: Array<{ date: string; uptime_percentage: number | null }>;
        monthly_average_uptime: number | null;
    }>;
    recent_checks: Array<{
        id: string;
        checked_at: string;
        status: "up" | "down" | "unknown";
        http_status_code: number | null;
        response_time: number | null;
        source: "live" | "archived";
    }>;
    ssl: {
        valid: boolean | null;
        expiration: string | null;
        issuer: string | null;
        issue_date: string | null;
    } | null;
    domain: {
        valid: boolean;
        expires_at: string | null;
        registrar: string | null;
        checked_at: string | null;
    } | null;
    server_health_telemetry: {
        data: Array<{
            checked_at: string;
            cpu_usage_percent: number | null;
            ram_usage_percent: number | null;
            storage_usage_percent: number | null;
            normalized_load: number | null;
        }>;
        thresholds: {
            cpu_usage_percent: number;
            ram_usage_percent: number;
            storage_usage_percent: number;
            load_per_cpu: number | null;
        };
    } | null;
}

export interface MonitoringDetailMeta {
    incidents: {
        limit: number;
        offset: number;
        has_more: boolean;
        next_offset: number | null;
    };
    recent_checks: {
        limit: number;
        has_more: boolean;
        next_offset: number | null;
    };
    response_times: {
        days: 1 | 7 | 30;
    };
    uptime_calendar: {
        oldest_available_month: string | null;
    };
}

export interface RegionalConsensusSnapshot {
    status: "healthy" | "localized" | "regional" | "global" | "unknown";
    total_locations?: number;
    reporting_locations?: number;
    required_failures?: number;
    affected_locations?: string[];
    locations?: Array<{
        code: string;
        status: "up" | "down" | "unknown";
        checked_at: string | null;
        availability: "reporting" | "stale" | "missing";
    }>;
}

export interface IncidentDiagnosisHypothesis {
    rank: number;
    category: string;
    label: string;
    confidence: number;
    confidence_level: "high" | "medium" | "low";
    confidence_label: string;
    summary: string;
    evidence: Array<{ type: string; message: string; data: Record<string, unknown> }>;
}

export interface IncidentDiagnosis {
    version: number;
    generated_at: string | null;
    reference_at: string | null;
    trigger: string | null;
    persisted: boolean;
    primary: IncidentDiagnosisHypothesis | null;
    hypotheses: IncidentDiagnosisHypothesis[];
}

export interface IncidentDiagnosisPayload {
    incident: { id: string; monitoring_id: string; monitoring_name: string | null; status: "open" | "resolved"; down_at: string; up_at: string | null };
    diagnosis: IncidentDiagnosis | null;
}
