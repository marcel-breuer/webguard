<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use Mcp\Schema\Content\PromptMessage;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Enum\Role;
use Mcp\Server\ClientGateway;
use Mcp\Server\Handler\PromptHandlerInterface;

/**
 * Reusable instruction templates that guide a model through multi-step WebGuard workflows.
 *
 * Prompts only contain instructions. They hold no customer data and never perform an
 * action themselves; write tools stay behind their own ability and the model's
 * confirmation behaviour.
 */
final readonly class McpPromptHandler implements PromptHandlerInterface
{
    public function __construct(private string $prompt) {}

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<PromptMessage>
     */
    public function get(array $arguments, ClientGateway $gateway): array
    {
        $text = match ($this->prompt) {
            'investigate_incident' => sprintf(
                'Investigate WebGuard incident %s. Call diagnose_incident for the ranked probable causes, then get_monitoring and get_monitoring_analytics for the affected monitoring over the last 7 days. Summarise: what is affected, since when, the most likely cause with its evidence, and recommended next steps. Do not change anything.',
                $this->argument($arguments, 'incident_id'),
            ),
            'monitoring_health_review' => sprintf(
                'Review the health of my WebGuard monitorings over the last %s days. Call list_monitorings, then get_monitoring_analytics for the ones that are not healthy or have recent incidents. Report uptime, response-time trends and open incidents, ordered by importance, and propose concrete follow-ups. Do not change anything.',
                $this->argument($arguments, 'days', '30'),
            ),
            'draft_status_page_update' => sprintf(
                'Draft a customer-facing status update for incident %s on status page %s. Read the incident with get_status_page_incident, write a short neutral message that contains no internal details, hostnames, credentials or personal data, and show me the draft with the status (investigating, identified, monitoring or resolved) you propose. Only call post_incident_update after I explicitly confirm the text.',
                $this->argument($arguments, 'incident_id'),
                $this->argument($arguments, 'status_page_id'),
            ),
            'triage_incident' => sprintf(
                'Triage WebGuard incident %s. Read its diagnosis and monitoring analytics, summarize impact, timeline and likely causes, then recommend safe next steps. Ask before taking any action.',
                $this->argument($arguments, 'incident_id'),
            ),
            'weekly_review' => 'Review the past seven days of WebGuard monitoring health and open incidents. Highlight uptime changes, recurring problems and practical follow-ups. Do not change anything.',
            'onboard_website' => sprintf(
                'Help me onboard %s to WebGuard. Ask for missing requirements, inspect available monitoring options, and present a proposed configuration. Do not create the monitoring until I confirm.',
                $this->argument($arguments, 'website_url'),
            ),
            'weekly_uptime_report' => 'Write a short uptime report for the past seven days. Call list_monitorings, then get_monitoring_analytics for each monitoring and list_incidents for the period. Present uptime per monitoring, the longest outage, incident count and one sentence of context per incident. Keep it factual and free of internal hostnames or credentials. Do not change anything.',
            'plan_maintenance' => sprintf(
                'Help me plan a maintenance window for %s: %s. Find the target with list_monitorings or list_monitoring_groups, check list_one_off_maintenance and list_recurring_maintenance for overlaps, and propose start, end and timezone. Call schedule_maintenance with dry_run set to true first and show me the preview. Only schedule it for real after I explicitly confirm.',
                $this->argument($arguments, 'target'),
                $this->argument($arguments, 'timeframe'),
            ),
            'post_incident_review' => sprintf(
                'Prepare a blameless post-incident review for incident %s. Use diagnose_incident, get_monitoring_analytics and the incident timeline to describe impact, timeline, root cause with evidence, what went well, what did not, and concrete follow-ups with suggested owners. Do not change anything.',
                $this->argument($arguments, 'incident_id'),
            ),
            default => '',
        };

        return [new PromptMessage(Role::User, new TextContent($text))];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function argument(array $arguments, string $name, string $default = '(not provided)'): string
    {
        $value = $arguments[$name] ?? null;

        return is_scalar($value) && (string) $value !== '' ? mb_substr((string) $value, 0, 100) : $default;
    }
}
