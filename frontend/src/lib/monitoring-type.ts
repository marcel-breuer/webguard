const labels: Record<string, string> = {
    http: "HTTP",
    ping: "Ping",
    keyword: "Keyword",
    port: "Port",
    heartbeat: "Heartbeat",
    server_health: "Server health",
    domain_expiration: "Domain expiration",
    dns_record: "DNS record",
};

/** Returns the untranslated display name of a monitoring type. */
export function monitoringTypeName(type: string | null | undefined): string {
    return labels[type ?? ""] ?? "Monitoring";
}
