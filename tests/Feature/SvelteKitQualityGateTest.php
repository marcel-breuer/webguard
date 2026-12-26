<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SvelteKitQualityGateTest extends TestCase
{
    public function test_incident_workspace_exposes_mobile_and_command_palette_actions(): void
    {
        $incident = file_get_contents(base_path('frontend/src/routes/(app)/incidents/[id]/+page.svelte'));
        $palette = file_get_contents(base_path('frontend/src/lib/components/MonitoringSearch.svelte'));

        $this->assertIsString($incident);
        $this->assertIsString($palette);
        $this->assertStringContainsString('aria-label={text("Incident response actions")}', $incident);
        $this->assertStringContainsString('env(safe-area-inset-bottom)', $incident);
        $this->assertStringContainsString('md:hidden', $incident);
        $this->assertStringContainsString('Post update', $incident);
        $this->assertStringContainsString('Open monitoring', $incident);
        $this->assertStringContainsString('runContextAction("pause")', $palette);
        $this->assertStringContainsString('runContextAction("resume")', $palette);
        $this->assertStringContainsString('runContextAction("acknowledge")', $palette);
        $this->assertStringContainsString('confirmContextAction', $palette);
        $this->assertStringNotContainsString('globalThis.confirm', $palette);
    }

    public function test_dashboard_and_incident_overview_keep_their_actions_while_prioritizing_incidents(): void
    {
        $dashboard = file_get_contents(base_path('frontend/src/routes/(app)/dashboard/+page.svelte'));
        $incidents = file_get_contents(base_path('frontend/src/routes/(app)/incidents/analytics/+page.svelte'));

        $this->assertIsString($dashboard);
        $this->assertIsString($incidents);
        $this->assertStringContainsString('attentionRows.length === 0', $dashboard);
        $this->assertStringContainsString('dashboard.attention_details.map', $dashboard);
        $this->assertStringContainsString('.slice(0, 8)', $dashboard);
        $this->assertStringContainsString('dashboard.trend as point', $dashboard);
        $this->assertStringContainsString('dashboard.recent_incidents as incident', $dashboard);
        $this->assertStringNotContainsString('dashboard-website-search', $dashboard);
        $this->assertStringNotContainsString('Your websites', $dashboard);
        $this->assertStringContainsString('dashboard?.capabilities.can_create_monitoring', $dashboard);
        $this->assertStringContainsString('dashboard?.capabilities.can_manage_maintenance', $dashboard);
        $this->assertStringContainsString('href={appRoutes.statusPages}', $dashboard);
        $this->assertStringContainsString('href={appRoutes.incidents}', $dashboard);
        $this->assertStringContainsString('href={appRoutes.profile}', $dashboard);
        $this->assertStringContainsString('statusHref("attention")', $dashboard);
        $this->assertStringContainsString('statusHref("maintenance")', $dashboard);
        $this->assertStringContainsString('statusHref("paused")', $dashboard);
        $this->assertStringContainsString('const openIncidents = $derived(analytics.open_incidents);', $incidents);
        $this->assertStringContainsString('<PageHeader title={text("Incidents")}', $incidents);
        $this->assertStringContainsString('function sortHref(', $incidents);
        $this->assertStringContainsString('name="incident_type"', $incidents);
        $this->assertStringContainsString('name="severity"', $incidents);
        $this->assertStringContainsString('name="customer_impact"', $incidents);
        $this->assertStringContainsString('name="affected_service"', $incidents);
        $this->assertStringContainsString('preserveAspectRatio="none"', $incidents);
        $this->assertStringContainsString('DistributionColumn("By type"', $incidents);
        $this->assertStringNotContainsString('Monitoring groups', $incidents);
        $this->assertStringNotContainsString('Status pages</Card.Title>', $incidents);
    }

    public function test_monitoring_import_gateway_endpoints_require_authentication(): void
    {
        $this->postJson('/api/monitoring-imports/preview')->assertUnauthorized();
        $this->postJson('/api/monitoring-imports/confirm')->assertUnauthorized();
    }

    public function test_shared_checkbox_supports_multiple_values_in_a_bound_group(): void
    {
        $checkbox = file_get_contents(base_path('frontend/src/lib/components/Checkbox.svelte'));
        $checkboxPrimitive = file_get_contents(base_path('frontend/src/lib/components/ui/checkbox/checkbox.svelte'));

        $this->assertIsString($checkbox);
        $this->assertIsString($checkboxPrimitive);
        $this->assertStringContainsString('function toggleGroup', $checkbox);
        $this->assertStringContainsString('group = input.checked', $checkbox);
        $this->assertStringContainsString('rounded-[5px]', $checkboxPrimitive);
        $this->assertStringNotContainsString('bind:group', $checkbox);
    }

    public function test_availability_ribbon_uses_accessible_solid_status_tokens(): void
    {
        $ribbon = file_get_contents(base_path('frontend/src/lib/components/AvailabilityRibbon.svelte'));

        $this->assertIsString($ribbon);
        $this->assertStringContainsString('type="button"', $ribbon);
        $this->assertStringContainsString('aria-label={ariaLabel}', $ribbon);
        $this->assertStringContainsString('aria-keyshortcuts="ArrowLeft ArrowRight ArrowUp ArrowDown Home End"', $ribbon);
        $this->assertStringContainsString('bg-wg-status-up-solid', $ribbon);
        $this->assertStringContainsString('bg-wg-status-down-solid', $ribbon);
        $this->assertStringContainsString('bg-wg-status-degraded-solid', $ribbon);
        $this->assertStringContainsString('bg-wg-status-no-data-solid', $ribbon);
    }

    public function test_auth_and_public_status_redesign_preserves_safe_screen_order_and_controls(): void
    {
        $auth = file_get_contents(base_path('frontend/src/lib/components/AuthWorkspace.svelte'));
        $authLayout = file_get_contents(base_path('frontend/src/lib/components/GuestAuthLayout.svelte'));
        $authVisual = file_get_contents(base_path('frontend/src/lib/components/AuthSignalMap.svelte'));
        $appCss = file_get_contents(base_path('frontend/src/app.css'));
        $status = file_get_contents(base_path('frontend/src/routes/status/[id]/+page.svelte'));

        $this->assertIsString($auth);
        $this->assertIsString($authLayout);
        $this->assertIsString($authVisual);
        $this->assertIsString($appCss);
        $this->assertIsString($status);
        $this->assertStringContainsString('class="mb-6 grid grid-cols-2', $auth);
        $this->assertStringContainsString('role="group" class="mb-6 grid grid-cols-2 gap-1 overflow-visible p-1"', $auth);
        $this->assertStringContainsString('bg-wg-surface text-wg-text shadow-sm dark:bg-wg-surface-selected', $auth);
        $this->assertStringNotContainsString('variant={mode === "login" ? "primary" : "quiet"}', $auth);
        $this->assertStringNotContainsString('grid-cols-3', $auth);
        $this->assertStringContainsString('class="pr-12" name="password"', $auth);
        $this->assertStringContainsString('onclick={loginDemo}', $auth);
        $this->assertStringContainsString('lg:grid-cols-[minmax(0,400px)_minmax(0,1fr)]', $authLayout);
        $this->assertStringContainsString('<AuthSignalMap />', $authLayout);
        $this->assertStringContainsString('aria-hidden="true"', $authVisual);
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $appCss);
        $this->assertStringContainsString('auth-globe-land-mask.svg', $appCss);
        $this->assertStringContainsString('stroke-dashoffset', $appCss);
        $this->assertStringContainsString('publicStatusHeadlineKey(data.status, data.kind, statusPageServices)', $status);
        $this->assertStringContainsString('status === "down" ? "Down" : "Unknown"', $status);
        $translations = app(\App\Services\FrontendTranslationCatalog::class)->payload('de')['messages'];
        $this->assertSame('Demo ausprobieren', $translations['Try the demo']);
        $this->assertSame('Status nicht verfügbar', $translations['Status unavailable']);
        $this->assertSame('Ein Ziel, geprüft von vier Standorten', $translations['One target, checked from four locations']);
        $this->assertGreaterThan(
            mb_strpos($status, 'aria-labelledby="incidents-heading"'),
            mb_strpos($status, 'aria-label={text("Service components")}'),
        );
        $this->assertGreaterThan(
            mb_strpos($status, 'aria-label={text("Service components")}'),
            mb_strpos($status, 'text("Scheduled maintenance")'),
        );
        $this->assertGreaterThan(
            mb_strpos($status, 'text("Scheduled maintenance")'),
            mb_strpos($status, 'text("Subscribe to updates")'),
        );
        $this->assertStringContainsString('component.monitorings.length !== 1 || component.monitorings[0]?.status !== component.status', $status);
        $this->assertStringContainsString('AvailabilityRibbon', $status);
    }

    public function test_monitoring_creation_uses_dialogs_instead_of_a_standalone_page(): void
    {
        $dashboard = file_get_contents(base_path('frontend/src/routes/(app)/dashboard/+page.svelte'));
        $monitorings = file_get_contents(base_path('frontend/src/routes/(app)/monitorings/+page.svelte'));

        $this->assertIsString($dashboard);
        $this->assertIsString($monitorings);
        $this->assertFileDoesNotExist(base_path('frontend/src/routes/(app)/monitorings/create/+page.svelte'));
        $this->assertFileDoesNotExist(base_path('frontend/src/routes/(app)/monitorings/create/+page.server.ts'));

        foreach ([$dashboard, $monitorings] as $page) {
            $this->assertStringContainsString('Dialog', $page);
            $this->assertStringContainsString('MonitoringForm', $page);
            $this->assertStringContainsString('requestFirstPartyApi<MonitoringFormOptions>("/api/monitorings/form-options")', $page);
            $this->assertStringNotContainsString('/monitorings/create', $page);
        }

        $this->assertStringContainsString('presentation="first-website"', $dashboard);
        $this->assertStringContainsString('presentation="guided-create"', $monitorings);
    }

    public function test_website_check_interval_is_visible_and_prefilled_in_create_and_edit_forms(): void
    {
        $monitoringForm = file_get_contents(base_path('frontend/src/lib/components/MonitoringForm.svelte'));

        $this->assertIsString($monitoringForm);
        $this->assertStringContainsString('let checkIntervalMinutes = $state(String(monitoring?.check_interval_minutes ?? 15));', $monitoringForm);
        $this->assertStringContainsString('<Select name="check_interval_minutes" bind:value={checkIntervalMinutes}>', $monitoringForm);
        $this->assertStringContainsString('Your first check runs on the next poll. Later checks follow this interval.', $monitoringForm);
        $this->assertStringContainsString('<option value={String(interval)}>', $monitoringForm);
        $this->assertSame(3, mb_substr_count($monitoringForm, '{@render websiteIntervalField()}'));
        $this->assertSame(2, mb_substr_count($monitoringForm, '{@render basicFields()}'));

        $quickCreate = mb_strpos($monitoringForm, '{:else if presentation === "first-website"');
        $quickCreateDisclosure = mb_strpos($monitoringForm, '<Collapsible.Root class="group"', $quickCreate);
        $visibleIntervalField = mb_strpos($monitoringForm, '{@render websiteIntervalField()}', $quickCreate);

        $this->assertIsInt($quickCreate);
        $this->assertIsInt($quickCreateDisclosure);
        $this->assertIsInt($visibleIntervalField);
        $this->assertLessThan($quickCreateDisclosure, $visibleIntervalField);
    }

    public function test_sveltekit_components_use_tailwind_without_scoped_or_inline_styles(): void
    {
        foreach (File::allFiles(base_path('frontend/src')) as $file) {
            // Vendored shadcn components in ui/ set runtime CSS variables through style props.
            if ($file->getExtension() !== 'svelte' || str_contains($file->getPathname(), '/components/ui/')) {
                continue;
            }

            $contents = $file->getContents();

            $this->assertStringNotContainsString('<style', $contents, $file->getPathname());
            $this->assertDoesNotMatchRegularExpression('/\\sstyle\\s*=/i', $contents, $file->getPathname());
        }
    }

    public function test_shared_sveltekit_controls_provide_keyboard_and_focus_accessibility(): void
    {
        $appStyles = file_get_contents(base_path('frontend/src/app.css'));
        $appShell = file_get_contents(base_path('frontend/src/lib/components/AppShell.svelte'));
        $dialog = file_get_contents(base_path('frontend/src/lib/components/Dialog.svelte'));
        $select = file_get_contents(base_path('frontend/src/lib/components/Select.svelte'));

        $this->assertIsString($appStyles);
        $this->assertIsString($appShell);
        $this->assertIsString($dialog);
        $this->assertIsString($select);
        $this->assertStringContainsString(':focus-visible', $appStyles);
        $this->assertStringContainsString('html[data-dialog-open]', $appStyles);
        $this->assertStringContainsString('Skip to main content', file_get_contents(base_path('frontend/src/routes/+layout.svelte')));
        $this->assertStringContainsString('id="main-content"', $appShell);
        $this->assertStringContainsString('aria-current={isActive', $appShell);
        $this->assertStringContainsString('compact ? "justify-center px-0" : "gap-3 px-3"', $appShell);
        $this->assertStringContainsString('<span class={compact ? "sr-only" : ""}>{item.label}</span>', $appShell);
        $this->assertStringContainsString('tooltipContent={compact ? label : undefined}', $appShell);
        $this->assertStringContainsString('lockBackgroundScroll', $dialog);
        $this->assertStringContainsString('ui/dialog/index.ts', $dialog);
        $this->assertStringContainsString('onOpenAutoFocus={focusPanel}', $dialog);
        $this->assertStringContainsString('<Popover.Trigger', $select);
        $this->assertStringContainsString('<Command.Item', $select);
        $this->assertStringContainsString('aria-label={searchPlaceholder}', $select);
    }

    public function test_custom_select_dispatches_native_form_changes_and_adapts_short_lists(): void
    {
        $select = file_get_contents(base_path('frontend/src/lib/components/Select.svelte'));
        $monitorings = file_get_contents(base_path('frontend/src/routes/(app)/monitorings/+page.svelte'));
        $confirmDialog = file_get_contents(base_path('frontend/src/lib/components/ConfirmDialog.svelte'));
        $button = file_get_contents(base_path('frontend/src/lib/components/ui/button/button.svelte'));
        $contrast = file_get_contents(base_path('frontend/scripts/check-contrast.ts'));

        $this->assertIsString($select);
        $this->assertIsString($monitorings);
        $this->assertIsString($confirmDialog);
        $this->assertIsString($button);
        $this->assertIsString($contrast);
        $this->assertStringContainsString('<NativeSelect bind:ref={sourceSelect} bind:value={() => (multiple ? selectedValues : value), () => {}}', $select);
        $this->assertStringContainsString('{form} {onchange}', $select);
        $this->assertStringContainsString('sourceSelect?.dispatchEvent(new Event("change", { bubbles: true }))', $select);
        $this->assertStringContainsString('searchable ?? availableOptions.length > 8', $select);
        $this->assertStringContainsString('else content?.querySelector<HTMLElement>("[data-command-root]")?.focus()', $select);
        $this->assertStringContainsString('multiple || (options !== undefined && !required)', $select);
        $this->assertStringContainsString('role="checkbox" aria-checked={bulkTagIds.includes(tag.id)}', $monitorings);
        $this->assertStringContainsString('role="radio" aria-checked={bulkGroupId === group.id}', $monitorings);
        $this->assertStringContainsString('await runBulk(action, [monitoring.id]);', $monitorings);
        $this->assertStringContainsString('{#each monitoringSections as section (section.id)}', $monitorings);
        $this->assertStringContainsString('if (inMaintenance(monitoring)) return "maintenance";', $monitorings);
        $this->assertStringContainsString('variant="danger-confirm"', $confirmDialog);
        $this->assertStringContainsString('"danger-confirm": "border-wg-status-down-solid bg-wg-status-down-solid', $button);
        $this->assertStringContainsString('["Destructive confirm / button", "--wg-status-down-solid-foreground", "--wg-status-down-solid", 4.5]', $contrast);
    }

    public function test_shared_sveltekit_components_preserve_mobile_navigation_and_content_space(): void
    {
        $appShell = file_get_contents(base_path('frontend/src/lib/components/AppShell.svelte'));
        $dialog = file_get_contents(base_path('frontend/src/lib/components/Dialog.svelte'));
        $dialogContent = file_get_contents(base_path('frontend/src/lib/components/ui/dialog/dialog-content.svelte'));
        $dataTable = file_get_contents(base_path('frontend/src/lib/components/DataTable.svelte'));
        $monitoringAnalytics = file_get_contents(base_path('frontend/src/lib/components/MonitoringAnalytics.svelte'));
        $monitoringForm = file_get_contents(base_path('frontend/src/lib/components/MonitoringForm.svelte'));

        $this->assertIsString($appShell);
        $this->assertIsString($dialog);
        $this->assertIsString($dialogContent);
        $this->assertIsString($dataTable);
        $this->assertIsString($monitoringAnalytics);
        $this->assertIsString($monitoringForm);
        $this->assertStringContainsString('matchMedia("(max-width: 54rem)")', $appShell);
        $this->assertStringContainsString('mobileNavigationOpen', $appShell);
        $this->assertStringContainsString('inert={isMobileViewport && !mobileOpen}', $appShell);
        $this->assertStringContainsString('aria-controls="app-navigation"', $appShell);
        $this->assertStringContainsString('w-[calc(100%-1rem)]', $dialogContent);
        $this->assertStringContainsString('sm:w-[calc(100%-2rem)]', $dialogContent);
        $this->assertStringContainsString('p-4 sm:p-6', $dialog);
        $this->assertStringContainsString('overscroll-x-contain', $dataTable);
        $this->assertStringContainsString('[&_table]:min-w-[42rem]', $dataTable);
        $this->assertStringContainsString('h-64 sm:h-72', $monitoringAnalytics);
        $this->assertStringContainsString('<table class="w-full table-fixed text-left text-sm">', $monitoringAnalytics);
        $this->assertStringContainsString('hidden border-b border-wg-border bg-wg-surface-muted text-xs text-wg-text-muted sm:table-header-group', $monitoringAnalytics);
        $this->assertStringContainsString('grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-2', $monitoringAnalytics);
        $this->assertStringContainsString('rounded-full px-2.5 py-1 text-xs font-medium', $monitoringAnalytics);
        $this->assertStringContainsString('sm:-mx-6 sm:-mb-6 sm:px-6', $monitoringForm);
    }

    public function test_shared_button_variants_define_a_clear_action_hierarchy(): void
    {
        $button = file_get_contents(base_path('frontend/src/lib/components/ui/button/button.svelte'));
        $adminCrudTable = file_get_contents(base_path('frontend/src/lib/components/AdminCrudTable.svelte'));
        $adminApiPage = file_get_contents(base_path('frontend/src/routes/(app)/admin/api/+page.svelte'));

        $this->assertIsString($button);
        $this->assertIsString($adminCrudTable);
        $this->assertIsString($adminApiPage);
        $this->assertStringContainsString('default: "border-wg-accent bg-wg-accent', $button);
        $this->assertStringContainsString('outline: "border-wg-border bg-wg-surface text-wg-text', $button);
        $this->assertStringContainsString('destructive: "border-wg-border bg-wg-surface text-wg-text', $button);
        $this->assertStringContainsString('focus-visible:outline-wg-focus', $button);
        $this->assertStringContainsString('<Button type="submit">Apply</Button>', $adminCrudTable);
        $this->assertStringContainsString('<Button type="submit">Apply</Button>', $adminApiPage);
    }

    public function test_notification_inbox_updates_read_state_from_successful_mutation_responses(): void
    {
        $notificationInbox = file_get_contents(base_path('frontend/src/routes/(app)/notifications/+page.svelte'));

        $this->assertIsString($notificationInbox);
        $this->assertStringContainsString('read_notification_ids', $notificationInbox);
        $this->assertStringContainsString('entries.filter', $notificationInbox);
        $this->assertStringContainsString('entries.map((entry) => ({ ...entry, read: true }))', $notificationInbox);
        $this->assertStringContainsString('const unreadCount = payload.meta?.unread_count ?? meta.unread_count;', $notificationInbox);
        $this->assertStringContainsString('ssl_expiring: "SSL Expiring"', $notificationInbox);
        $this->assertStringContainsString('function hasTechnicalMessage', $notificationInbox);
        $this->assertStringContainsString('{hasTechnicalMessage(entry) ? entry.monitoring.name : entry.message}', $notificationInbox);
        $this->assertStringContainsString('const byDay = new Map', $notificationInbox);
        $this->assertStringContainsString('{" · "}', $notificationInbox);
        $this->assertStringContainsString('goto(`/monitorings/${entry.monitoring.id}`)', $notificationInbox);
        $this->assertStringContainsString('target="_blank" rel="noopener noreferrer"', $notificationInbox);

        $appShell = file_get_contents(base_path('frontend/src/lib/components/AppShell.svelte'));

        $this->assertIsString($appShell);
        $this->assertStringContainsString('unreadNotificationCount = $state(0)', $appShell);
        $this->assertStringContainsString('/api/notifications?limit=1&show_read=0', $appShell);
        $this->assertStringContainsString('ml-auto h-5 min-w-5 justify-center rounded px-1 font-mono', $appShell);
        $this->assertStringContainsString('size-1.5 rounded-full bg-wg-accent', $appShell);
        $this->assertStringContainsString('webguard:notifications-count', $appShell);
        $this->assertStringContainsString('publishUnreadNotificationCount', $notificationInbox);
        $this->assertStringContainsString('function groups()', $notificationInbox);
        $this->assertStringContainsString('DropdownMenu.Item disabled={markingRead === entry.id}', $notificationInbox);
        $this->assertStringContainsString('/^[A-Z][A-Z0-9_]*$/', $notificationInbox);

        $adminCrudTable = file_get_contents(base_path('frontend/src/lib/components/AdminCrudTable.svelte'));
        $this->assertIsString($adminCrudTable);
        $this->assertStringContainsString('<DropdownMenu.Content', $adminCrudTable);
        $this->assertStringContainsString('text-right font-mono tabular-nums', $adminCrudTable);

        $serverInstances = file_get_contents(base_path('frontend/src/routes/(app)/admin/server-instances/+page.svelte'));
        $this->assertIsString($serverInstances);
        $this->assertStringContainsString('healthLabels', $serverInstances);
        $this->assertStringContainsString('translate(label, page.data.locale, page.data.messages)', $serverInstances);
    }

    public function test_settings_and_admin_redesign_keeps_localized_values_and_mobile_actions(): void
    {
        $settingsSection = file_get_contents(base_path('frontend/src/lib/components/SettingsSection.svelte'));
        $profile = file_get_contents(base_path('frontend/src/routes/(app)/profile/+page.svelte'));
        $users = file_get_contents(base_path('frontend/src/routes/(app)/admin/users/+page.svelte'));
        $adminCrudTable = file_get_contents(base_path('frontend/src/lib/components/AdminCrudTable.svelte'));

        $this->assertIsString($settingsSection);
        $this->assertIsString($profile);
        $this->assertIsString($users);
        $this->assertIsString($adminCrudTable);
        $this->assertStringContainsString('scroll-mt-28', $settingsSection);
        $this->assertStringContainsString('[hyphens:auto]', $settingsSection);
        $this->assertStringContainsString('apiKey.abilities.map(abilityLabel)', $profile);
        $this->assertStringContainsString('roleLabel(String(value ?? ""))', $users);
        $this->assertStringContainsString('sm:hidden', $adminCrudTable);
        $this->assertStringContainsString('MoreHorizontalIcon', $adminCrudTable);
    }

    public function test_shared_accessibility_components_expose_error_target_and_chart_alternatives(): void
    {
        $field = file_get_contents(base_path('frontend/src/lib/components/Field.svelte'));
        $input = file_get_contents(base_path('frontend/src/lib/components/Input.svelte'));
        $select = file_get_contents(base_path('frontend/src/lib/components/Select.svelte'));
        $textarea = file_get_contents(base_path('frontend/src/lib/components/Textarea.svelte'));
        $monitoringForm = file_get_contents(base_path('frontend/src/lib/components/MonitoringForm.svelte'));
        $analytics = file_get_contents(base_path('frontend/src/lib/components/MonitoringAnalytics.svelte'));
        $health = file_get_contents(base_path('frontend/src/lib/components/ServerHealthOverview.svelte'));

        $this->assertIsString($field);
        $this->assertIsString($input);
        $this->assertIsString($select);
        $this->assertIsString($textarea);
        $this->assertIsString($monitoringForm);
        $this->assertIsString($analytics);
        $this->assertIsString($health);
        $this->assertStringNotContainsString('aria-describedby={error || hint ? messageId : undefined}', $field);
        $this->assertStringContainsString('provideFieldContext', $field);
        $this->assertStringContainsString('aria-describedby={describedBy}', $input);
        $this->assertStringContainsString('aria-invalid={fieldContext?.invalid ? "true"', $input);
        $this->assertStringContainsString('aria-describedby={describedBy}', $select);
        $this->assertStringContainsString('aria-invalid={fieldContext?.invalid ? "true"', $select);
        $this->assertStringContainsString('aria-describedby={describedBy}', $textarea);
        $this->assertStringContainsString('aria-invalid={fieldContext?.invalid ? "true"', $textarea);
        $this->assertStringContainsString("document.querySelector<HTMLElement>('[aria-invalid=\"true\"]')?.focus()", $monitoringForm);
        $this->assertStringContainsString('aria-hidden="true"><canvas bind:this={responseTimeCanvas}', $analytics);
        $this->assertStringContainsString('role="img" aria-label={text("Server health history, :count readings over :days days"', $health);
        $this->assertStringContainsString('Show chart data', $analytics);
        $this->assertStringContainsString('function metricSummary', $health);
    }

    public function test_ci_retains_the_sveltekit_container_topology_smoke_test(): void
    {
        $workflow = file_get_contents(base_path('.github/workflows/ci.yml'));

        $this->assertIsString($workflow);
        $this->assertStringContainsString('Run SvelteKit container topology smoke test', $workflow);
        $this->assertStringContainsString('.github/scripts/smoke-sveltekit-topology.sh', $workflow);
    }

    public function test_topology_smoke_test_isolated_runtime_services_and_checks_all_health_boundaries(): void
    {
        $script = file_get_contents(base_path('.github/scripts/smoke-sveltekit-topology.sh'));
        $compose = file_get_contents(base_path('docker-compose.yml'));

        $this->assertIsString($script);
        $this->assertIsString($compose);
        $this->assertStringNotContainsString('--profile internal-services', $script);
        $this->assertStringContainsString('image: mariadb:13.1.2', $compose);
        $this->assertStringNotContainsString('required: false', $compose);
        $this->assertStringNotContainsString('profiles:', $compose);
        $this->assertStringContainsString('docker network create', $script);
        $this->assertStringContainsString('build php frontend gateway queue-default', $script);
        $this->assertStringContainsString('up --no-build --detach --wait', $script);
        $this->assertStringContainsString('php frontend gateway schedule queue-default mysql redis', $script);
        $this->assertStringContainsString('assert_service_healthy gateway', $script);
        $this->assertStringContainsString('assert_service_healthy frontend', $script);
        $this->assertStringContainsString('assert_service_healthy schedule', $script);
        $this->assertStringContainsString("healthcheck:\n      test: [\"CMD\", \"bun\"", $compose);
        $this->assertStringContainsString("healthcheck:\n      test: [\"CMD-SHELL\", \"wget -q -T 1 -t 1", $compose);
        $this->assertStringContainsString('test: ["CMD", "php", "artisan", "schedule:list"', $compose);
        $this->assertStringContainsString('/_health/gateway', $script);
        $this->assertStringContainsString('/_health/frontend', $script);
        $this->assertStringContainsString('/_health/laravel', $script);
        $this->assertStringContainsString('healthcheck-queue', $script);
        $this->assertStringContainsString('php artisan schedule:list', $script);
        $this->assertStringNotContainsString('playwright', $script);
        $this->assertStringContainsString('down --volumes --remove-orphans', $script);
    }

    public function test_brand_logo_is_small_and_cacheable(): void
    {
        $gatewayConfiguration = file_get_contents(base_path('docker/gateway/nginx.conf'));

        $this->assertIsString($gatewayConfiguration);
        $this->assertStringContainsString('location ^~ /brand/', $gatewayConfiguration);
        $this->assertStringContainsString("add_header Cache-Control 'public, max-age=86400, stale-while-revalidate=604800';", $gatewayConfiguration);
        $this->assertLessThan(20_000, filesize(base_path('frontend/static/brand/webguard-logo-128.webp')));
    }

    public function test_gateway_and_sveltekit_preserve_safe_request_correlation(): void
    {
        $gatewayConfiguration = file_get_contents(base_path('docker/gateway/nginx.conf'));
        $proxyHeaders = file_get_contents(base_path('docker/gateway/proxy-headers.conf'));
        $svelteHooks = file_get_contents(base_path('frontend/src/hooks.server.ts'));
        $applicationBootstrap = file_get_contents(base_path('bootstrap/app.php'));

        $this->assertIsString($gatewayConfiguration);
        $this->assertIsString($proxyHeaders);
        $this->assertIsString($svelteHooks);
        $this->assertIsString($applicationBootstrap);
        $this->assertStringContainsString('request_id=$request_id', $gatewayConfiguration);
        $this->assertStringContainsString('X-Request-Id $request_id', $proxyHeaders);
        $this->assertStringContainsString('request.headers.set("X-Request-Id", requestId)', $svelteHooks);
        $this->assertStringContainsString('event.request.headers.get("x-forwarded-for")', $svelteHooks);
        $this->assertStringContainsString('request.headers.set("X-Forwarded-For", forwardedFor)', $svelteHooks);
        $this->assertStringContainsString('$middleware->trustProxies', $applicationBootstrap);
        $this->assertStringContainsString("'172.16.0.0/12'", $applicationBootstrap);
    }

    public function test_gateway_preserves_the_https_scheme_from_coolify(): void
    {
        $gatewayConfiguration = file_get_contents(base_path('docker/gateway/nginx.conf'));
        $proxyHeaders = file_get_contents(base_path('docker/gateway/proxy-headers.conf'));
        $dockerCompose = file_get_contents(base_path('docker-compose.yml'));

        $this->assertIsString($gatewayConfiguration);
        $this->assertIsString($proxyHeaders);
        $this->assertIsString($dockerCompose);
        $this->assertStringContainsString('map $http_x_forwarded_proto $forwarded_proto', $gatewayConfiguration);
        $this->assertStringContainsString('https https;', $gatewayConfiguration);
        $this->assertStringContainsString('X-Forwarded-Proto $forwarded_proto;', $proxyHeaders);
        $this->assertStringContainsString('X-Forwarded-Host $http_host;', $proxyHeaders);
        $this->assertStringNotContainsString('X-Forwarded-Proto $scheme;', $proxyHeaders);
        $this->assertStringContainsString('HOST_HEADER: "X-Forwarded-Host"', $dockerCompose);
        $this->assertStringContainsString('PROTOCOL_HEADER: "X-Forwarded-Proto"', $dockerCompose);
    }

    public function test_gateway_serves_canonical_unsubscribe_pages_from_sveltekit(): void
    {
        $gatewayConfiguration = file_get_contents(base_path('docker/gateway/nginx.conf'));
        $unsubscribePage = base_path('frontend/src/routes/status/[id]/subscribers/unsubscribe/[token]/+page.svelte');
        $unsubscribeAction = base_path('frontend/src/routes/status/[id]/subscribers/unsubscribe/[token]/+page.server.ts');

        $this->assertIsString($gatewayConfiguration);
        $this->assertStringContainsString('location ~* "^/status/[0-9a-hjkmnp-tv-z]{26}/subscribers/unsubscribe/', $gatewayConfiguration);
        $this->assertStringContainsString('^/status/[0-9a-hjkmnp-tv-z]{26}/subscribers/unsubscribe/', $gatewayConfiguration);
        $this->assertStringContainsString('proxy_pass http://sveltekit', $gatewayConfiguration);
        $this->assertFileExists($unsubscribePage);
        $this->assertFileExists($unsubscribeAction);
        $this->assertStringContainsString('subscribers/unsubscribe', (string) file_get_contents($unsubscribeAction));
    }

    public function test_gateway_serves_canonical_subscription_confirmations_from_sveltekit(): void
    {
        $gatewayConfiguration = file_get_contents(base_path('docker/gateway/nginx.conf'));
        $confirmationPage = base_path('frontend/src/routes/status/[id]/subscribers/confirm/[token]/+page.svelte');
        $confirmationAction = base_path('frontend/src/routes/status/[id]/subscribers/confirm/[token]/+page.server.ts');

        $this->assertIsString($gatewayConfiguration);
        $this->assertStringContainsString('location ~* "^/status/[0-9a-hjkmnp-tv-z]{26}/subscribers/confirm/', $gatewayConfiguration);
        $this->assertStringContainsString('if ($request_method !~ "^GET$")', $gatewayConfiguration);
        $this->assertStringContainsString('proxy_pass http://sveltekit', $gatewayConfiguration);
        $this->assertFileExists($confirmationPage);
        $this->assertFileExists($confirmationAction);
        $this->assertStringContainsString('subscribers/confirm', (string) file_get_contents($confirmationAction));
        $this->assertStringContainsString('subscription=confirmed', (string) file_get_contents($confirmationAction));
    }

    public function test_gateway_forwards_canonical_status_page_subscription_posts_to_sveltekit(): void
    {
        $gatewayConfiguration = file_get_contents(base_path('docker/gateway/nginx.conf'));
        $statusPageAction = base_path('frontend/src/routes/status/[id]/+page.server.ts');

        $this->assertIsString($gatewayConfiguration);
        $this->assertStringContainsString('$public_status_cache_control', $gatewayConfiguration);
        $this->assertStringContainsString('^GET$|^HEAD$|^POST$', $gatewayConfiguration);
        $this->assertStringContainsString('proxy_pass http://sveltekit', $gatewayConfiguration);
        $this->assertFileExists($statusPageAction);
        $this->assertStringContainsString('export const actions', (string) file_get_contents($statusPageAction));
        $this->assertStringContainsString('/api/public/status/', (string) file_get_contents($statusPageAction));
        $this->assertStringContainsString('redirect(301', (string) file_get_contents($statusPageAction));
        $this->assertStringContainsString('redirect(307', (string) file_get_contents($statusPageAction));
    }

    public function test_topology_smoke_uses_the_log_mailer_without_changing_the_default_transport(): void
    {
        $smokeScript = file_get_contents(base_path('.github/scripts/smoke-sveltekit-topology.sh'));
        $composeConfiguration = file_get_contents(base_path('docker-compose.yml'));
        $installationGuide = file_get_contents(base_path('docs/installation.md'));

        $this->assertIsString($smokeScript);
        $this->assertIsString($composeConfiguration);
        $this->assertIsString($installationGuide);
        $this->assertStringContainsString('export MAIL_MAILER="${MAIL_MAILER:-log}"', $smokeScript);
        $this->assertStringContainsString('MAIL_MAILER: "${MAIL_MAILER:-smtp}"', $composeConfiguration);
        $this->assertStringContainsString('export APP_URL="${APP_URL:-http://gateway:8080}"', $smokeScript);
        $this->assertStringContainsString('APP_URL: "${APP_URL:?APP_URL must be set to the canonical application URL}"', $composeConfiguration);
        $this->assertStringContainsString('HOST_HEADER: "X-Forwarded-Host"', $composeConfiguration);
        $this->assertStringContainsString('PROTOCOL_HEADER: "X-Forwarded-Proto"', $composeConfiguration);
        $this->assertStringNotContainsString('SERVICE_URL_GATEWAY', $composeConfiguration);
        $this->assertStringNotContainsString('SERVICE_FQDN_GATEWAY', $composeConfiguration);
        $this->assertStringNotContainsString('SERVICE_URL_PHP', $composeConfiguration);
        $this->assertStringContainsString('Do not set a `SERVICE_FQDN_GATEWAY*` variable to `${APP_URL}`.', $installationGuide);
        $this->assertStringContainsString('set **only** the gateway domain to `https://app.webguard.dev:8080`', $installationGuide);
    }

    public function test_only_the_gateway_declares_a_publicly_routable_compose_port(): void
    {
        $composeConfiguration = file_get_contents(base_path('docker-compose.yml'));

        $this->assertIsString($composeConfiguration);

        preg_match('/^  php:\R(?<service>.*?)(?=^  frontend:)/ms', $composeConfiguration, $phpMatches);
        preg_match('/^  frontend:\R(?<service>.*?)(?=^  gateway:)/ms', $composeConfiguration, $frontendMatches);

        $this->assertArrayHasKey('service', $phpMatches);
        $this->assertArrayHasKey('service', $frontendMatches);

        $this->assertStringNotContainsString("\n    expose:", $phpMatches['service']);
        $this->assertStringNotContainsString("\n    expose:", $frontendMatches['service']);
        $this->assertStringContainsString("\n    expose:\n      - \"8080\"", $composeConfiguration);
    }

    public function test_monitoring_detail_keeps_actions_and_leads_with_a_gap_aware_response_chart(): void
    {
        $detail = file_get_contents(base_path('frontend/src/routes/(app)/monitorings/[id]/+page.svelte'));
        $analytics = file_get_contents(base_path('frontend/src/lib/components/MonitoringAnalytics.svelte'));

        $this->assertIsString($detail);
        $this->assertIsString($analytics);
        $this->assertLessThan(mb_strpos($detail, '<MonitoringAnalytics detail='), mb_strpos($detail, '<ServerHealthOverview detail='));
        $this->assertStringContainsString('#if data.monitoring.can_manage', $detail);
        $this->assertStringContainsString('action: data.monitoring.lifecycle_status === "paused" ? "resume" : "pause"', $detail);
        $this->assertStringContainsString('data-webguard-sla-badge data-monitoring=', $detail);
        $this->assertStringContainsString('availabilityPoints={availabilityRibbonPoints}', $detail);
        $this->assertStringContainsString('const points = $derived(responseTimes.data);', $analytics);
        $this->assertStringContainsString('spanGaps: false', $analytics);
        $this->assertStringContainsString('point.avg === null ? "—"', $analytics);
        $this->assertStringContainsString('{#if responseTimeDays === 1}', $analytics);
        $this->assertStringContainsString('grid-cols-2 gap-x-3 gap-y-4 xl:grid-cols-4', $analytics);
        $this->assertStringContainsString('grid max-w-40 grid-cols-7 gap-0.5', $analytics);
        $this->assertStringContainsString('<table class="w-full table-fixed text-left text-sm">', $analytics);
        $this->assertStringNotContainsString('Raw status', $analytics);
        $this->assertStringContainsString('No current location results are available.', $analytics);
        $this->assertStringContainsString('aria-valuenow={Math.min(threshold ?? 100, value ?? 0)}', file_get_contents(base_path('frontend/src/lib/components/ServerHealthOverview.svelte')));
        $this->assertStringNotContainsString('<MonitoringTypeDiagnostics', $detail);
        $this->assertStringNotContainsString('<MonitoringLocationList', $detail);
    }
}
