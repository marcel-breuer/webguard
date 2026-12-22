<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SvelteKitQualityGateTest extends TestCase
{
    public function test_charts_and_status_badges_have_non_visual_accessible_equivalents(): void
    {
        $monitoringAnalytics = file_get_contents(base_path('frontend/src/lib/components/MonitoringAnalytics.svelte'));
        $incidentAnalytics = file_get_contents(base_path('frontend/src/routes/(app)/incidents/analytics/+page.svelte'));

        $this->assertIsString($monitoringAnalytics);
        $this->assertIsString($incidentAnalytics);
        $this->assertStringContainsString('Show chart data', $monitoringAnalytics);
        $this->assertStringContainsString('Response time chart data', $monitoringAnalytics);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $monitoringAnalytics);
        $this->assertStringContainsString('Show chart data', $incidentAnalytics);
    }

    public function test_client_side_route_changes_focus_main_and_announce_the_updated_title(): void
    {
        $layout = file_get_contents(base_path('frontend/src/routes/+layout.svelte'));

        $this->assertIsString($layout);
        $this->assertStringContainsString('afterNavigate(({ from, to })', $layout);
        $this->assertStringContainsString('document.querySelector<HTMLElement>("main#main-content")', $layout);
        $this->assertStringContainsString('main?.focus({ preventScroll: true })', $layout);
        $this->assertStringContainsString('announcement = title', $layout);
    }

    public function test_monitoring_list_supports_saved_views_density_and_bulk_selection(): void
    {
        $monitorings = file_get_contents(base_path('frontend/src/routes/(app)/monitorings/+page.svelte'));

        $this->assertIsString($monitorings);
        $this->assertStringContainsString('/api/monitoring-saved-views', $monitorings);
        $this->assertStringContainsString('localStorage.setItem("monitorings-density"', $monitorings);
        $this->assertStringContainsString('selectVisible(event.currentTarget.checked)', $monitorings);
        $this->assertStringContainsString('aria-live="polite"', $monitorings);
        $this->assertStringContainsString('/api/monitorings/bulk', $monitorings);
    }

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

    public function test_monitoring_import_and_templates_are_available_from_the_monitoring_workflow(): void
    {
        $monitorings = file_get_contents(base_path('frontend/src/routes/(app)/monitorings/+page.svelte'));
        $wizard = file_get_contents(base_path('frontend/src/lib/components/MonitoringImportWizard.svelte'));
        $form = file_get_contents(base_path('frontend/src/lib/components/MonitoringForm.svelte'));

        $this->assertIsString($monitorings);
        $this->assertIsString($wizard);
        $this->assertIsString($form);
        $this->assertStringContainsString('MonitoringImportWizard', $monitorings);
        $this->assertStringContainsString('/api/monitoring-imports/preview', $wizard);
        $this->assertStringContainsString('/api/monitoring-imports/confirm', $wizard);
        $this->assertStringContainsString('aria-live="polite"', $wizard);
        $this->assertStringContainsString('template={selectedTemplate}', $monitorings);
        $this->assertStringContainsString('templateDefaults', $form);
    }

    public function test_monitoring_import_gateway_endpoints_require_authentication(): void
    {
        $this->postJson('/api/monitoring-imports/preview')->assertUnauthorized();
        $this->postJson('/api/monitoring-imports/confirm')->assertUnauthorized();
    }

    public function test_sveltekit_operational_forms_guard_duplicate_submissions(): void
    {
        $singleSubmitComponents = [
            'frontend/src/lib/components/MonitoringForm.svelte',
            'frontend/src/lib/components/MonitoringGroupForm.svelte',
            'frontend/src/lib/components/StatusPageForm.svelte',
            'frontend/src/routes/(app)/maintenance/+page.svelte',
        ];

        foreach ($singleSubmitComponents as $singleSubmitComponent) {
            $contents = file_get_contents(base_path($singleSubmitComponent));

            $this->assertIsString($contents);
            $this->assertStringContainsString('if (submitting)', $contents, $singleSubmitComponent);
        }

        $monitoringOperations = file_get_contents(base_path('frontend/src/lib/components/MonitoringOperationsPanel.svelte'));
        $monitoringGroupForm = file_get_contents(base_path('frontend/src/lib/components/MonitoringGroupForm.svelte'));

        $this->assertIsString($monitoringOperations);
        $this->assertIsString($monitoringGroupForm);
        $this->assertStringContainsString('notificationsSaving)', $monitoringOperations);
        $this->assertStringContainsString('ownershipSaving)', $monitoringOperations);
        $this->assertStringContainsString('await onSuccess()', $monitoringGroupForm);
    }

    public function test_shared_checkbox_supports_multiple_values_in_a_bound_group(): void
    {
        $checkbox = file_get_contents(base_path('frontend/src/lib/components/Checkbox.svelte'));
        $checkboxPrimitive = file_get_contents(base_path('frontend/src/lib/components/ui/checkbox/checkbox.svelte'));

        $this->assertIsString($checkbox);
        $this->assertIsString($checkboxPrimitive);
        $this->assertStringContainsString('function toggleGroup', $checkbox);
        $this->assertStringContainsString('group = input.checked', $checkbox);
        $this->assertSame(1, mb_substr_count($checkboxPrimitive, 'rounded-full'));
        $this->assertStringNotContainsString('bind:group', $checkbox);
    }

    public function test_shared_field_connects_labels_and_validation_messages_to_controls(): void
    {
        $field = file_get_contents(base_path('frontend/src/lib/components/Field.svelte'));
        $input = file_get_contents(base_path('frontend/src/lib/components/Input.svelte'));
        $mutationForm = file_get_contents(base_path('frontend/src/lib/components/MutationForm.svelte'));

        $this->assertIsString($field);
        $this->assertIsString($input);
        $this->assertIsString($mutationForm);
        $this->assertStringContainsString('provideFieldContext({ id: uid', $field);
        $this->assertStringContainsString('id={inputId}', $input);
        $this->assertStringContainsString('aria-describedby={describedBy}', $input);
        $this->assertStringContainsString('aria-invalid={fieldContext?.invalid', $input);
        $this->assertStringContainsString('errorSummary?.focus()', $mutationForm);
        $this->assertStringContainsString('errorTarget(form, name)', $mutationForm);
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

    public function test_dashboard_uses_shared_cards_and_links_attention_items_to_websites(): void
    {
        $dashboard = file_get_contents(base_path('frontend/src/routes/(app)/dashboard/+page.svelte'));
        $card = file_get_contents(base_path('frontend/src/lib/components/Card.svelte'));

        $this->assertIsString($dashboard);
        $this->assertIsString($card);
        $this->assertStringContainsString('titleId?: string;', $card);
        $this->assertStringContainsString('id={titleId}', $card);
        $this->assertStringContainsString('<Card title="Website health" titleId="health-heading"', $dashboard);
        $this->assertStringContainsString('<Card title="Needs attention" titleId="attention-heading"', $dashboard);
        $this->assertStringContainsString('href={`/monitorings/${item.monitoring_id}`}', $dashboard);
        $this->assertStringContainsString('<StatusBadge tone={attentionTone(item.type)}', $dashboard);
        $this->assertStringContainsString('Some websites are down', $dashboard);
        $this->assertStringContainsString('No websites match your search or filters.', $dashboard);
    }

    public function test_server_health_metrics_are_prominent_on_monitoring_details(): void
    {
        $monitoringDetail = file_get_contents(base_path('frontend/src/routes/(app)/monitorings/[id]/+page.svelte'));
        $serverHealthOverview = file_get_contents(base_path('frontend/src/lib/components/ServerHealthOverview.svelte'));

        $this->assertIsString($monitoringDetail);
        $this->assertIsString($serverHealthOverview);
        $this->assertStringContainsString('ServerHealthOverview', $monitoringDetail);
        $this->assertStringContainsString('<ServerHealthOverview detail={data.detail} monitoringId={data.monitoring.id} />', $monitoringDetail);

        foreach ([
            'Live server metrics',
            'Utilization history',
            'CPU',
            'RAM',
            'Storage',
            'Load per CPU',
            'aria-label="Server health metrics period"',
            'aria-label="Server health history period"',
            'aria-label="Server CPU RAM storage and load utilization history"',
            'summaryTelemetry = await requestTelemetry(requestedPeriod);',
            'historyTelemetry = await requestTelemetry(requestedPeriod);',
            'function chartPointRadius(): number',
            'pointRadius, pointHoverRadius: 4',
        ] as $expectedText) {
            $this->assertStringContainsString($expectedText, $serverHealthOverview);
        }
    }

    public function test_status_page_announcements_are_managed_and_rendered_publicly(): void
    {
        $workspace = file_get_contents(base_path('frontend/src/routes/(app)/status-pages/[id]/+page.svelte'));
        $publicStatusPage = file_get_contents(base_path('frontend/src/routes/status/[id]/+page.svelte'));

        $this->assertIsString($workspace);
        $this->assertIsString($publicStatusPage);
        $this->assertStringContainsString('Publish announcement', $workspace);
        $this->assertStringContainsString('Notify verified subscribers', $workspace);
        $this->assertStringContainsString('dismissAnnouncement', $workspace);
        $this->assertStringContainsString('status-page-announcement', $publicStatusPage);
        $this->assertStringContainsString('data.announcement.title', $publicStatusPage);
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
        $this->assertStringContainsString('Skip to main content', $appShell);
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

    public function test_sveltekit_locale_uses_the_laravel_translation_catalog_and_locale_aware_dates(): void
    {
        $localize = file_get_contents(base_path('frontend/src/lib/i18n/localize.ts'));
        $format = file_get_contents(base_path('frontend/src/lib/i18n/format.ts'));
        $formatters = file_get_contents(base_path('frontend/src/lib/i18n/formatters.ts'));
        $germanTranslations = file_get_contents(base_path('resources/lang/de/sveltekit.php'));
        $layout = file_get_contents(base_path('frontend/src/routes/+layout.server.ts'));
        $appLayout = file_get_contents(base_path('frontend/src/routes/(app)/+layout.server.ts'));
        $profile = file_get_contents(base_path('frontend/src/routes/(app)/profile/+page.svelte'));

        $this->assertIsString($localize);
        $this->assertIsString($format);
        $this->assertIsString($formatters);
        $this->assertIsString($germanTranslations);
        $this->assertIsString($layout);
        $this->assertIsString($appLayout);
        $this->assertIsString($profile);

        foreach ([
            "'Application navigation' => 'Anwendungsnavigation'",
            "'Create monitoring' => 'Überwachung erstellen'",
            "'Search by name, target, port or keyword' => 'Nach Name, Ziel, Port oder Schlüsselwort suchen'",
            "'Response-time data will appear after the monitoring collects results.' => 'Antwortzeitdaten werden angezeigt, sobald die Überwachung Ergebnisse erfasst.'",
            "'Subscribe to updates' => 'Updates abonnieren'",
            "'Users could not be loaded.' => 'Benutzer konnten nicht geladen werden.'",
            "'Your session has expired. Sign in again to continue.' => 'Ihre Sitzung ist abgelaufen. Melden Sie sich erneut an, um fortzufahren.'",
            "'Ongoing' => 'Laufend'",
            "'Resolved incident' => 'Gelöster Vorfall'",
            "'Down' => 'Ausgefallen'",
            "'Last 7 Days' => 'Letzte 7 Tage'",
            "'Successful' => 'Erfolgreich'",
            "'Up' => 'Betriebsbereit'",
            "'By type' => 'Nach Typ'",
            "'By severity' => 'Nach Schweregrad'",
            "'By customer impact' => 'Nach Kundenauswirkung'",
            "'Services with more than one incident in this period.' => 'Dienste mit mehr als einem Vorfall in diesem Zeitraum.'",
            "'Try a broader period or remove one of the filters.' => 'Versuchen Sie es mit einem längeren Zeitraum oder entfernen Sie einen der Filter.'",
            "'Language and regional formats' => 'Sprache und regionale Formate'",
            "'Number, date and time format' => 'Zahlen-, Datums- und Zeitformat'",
            "'Use language default' => 'Standard der Sprache verwenden'",
        ] as $translation) {
            $this->assertStringContainsString($translation, $germanTranslations);
        }

        $this->assertStringNotContainsString('const german:', $localize);
        $this->assertStringContainsString('/api/translations?locale=', $layout);

        $dashboard = file_get_contents(base_path('frontend/src/routes/(app)/dashboard/+page.svelte'));

        $this->assertIsString($dashboard);
        $this->assertStringNotContainsString('title="Seven-day uptime"', $dashboard);
        $this->assertStringNotContainsString('Availability across all visible monitorings.', $dashboard);

        $this->assertStringContainsString('supportedFormatLocales.has(preference)', $formatters);
        $this->assertStringContainsString('new Intl.NumberFormat(locale, options)', $formatters);
        $this->assertStringContainsString('new Intl.DateTimeFormat(locale, options)', $formatters);
        $this->assertStringContainsString('Number.isNaN(date.getTime()) ? fallback', $formatters);
        $this->assertStringContainsString('resolveFormatLocale(page.data.formatLocale, page.data.locale)', $format);
        $this->assertStringContainsString('formatLocale: session.user.format_locale', $appLayout);
        $this->assertStringContainsString('action="/api/profile/preferences"', $profile);
        $this->assertStringContainsString('name="locale"', $profile);
        $this->assertStringContainsString('name="format_locale"', $profile);

        foreach ([
            'frontend/src/lib/components/MonitoringAnalytics.svelte',
            'frontend/src/routes/(app)/admin/activity-logs/+page.svelte',
            'frontend/src/routes/(app)/admin/api/+page.svelte',
            'frontend/src/routes/(app)/dashboard/+page.svelte',
            'frontend/src/routes/(app)/incidents/analytics/+page.svelte',
            'frontend/src/routes/(app)/maintenance/+page.svelte',
            'frontend/src/routes/(app)/monitorings/+page.svelte',
            'frontend/src/routes/(app)/monitorings/[id]/+page.svelte',
            'frontend/src/routes/(app)/notifications/+page.svelte',
            'frontend/src/routes/(app)/profile/+page.svelte',
            'frontend/src/routes/(app)/status-pages/[id]/+page.svelte',
            'frontend/src/routes/status/[id]/+page.svelte',
        ] as $dateTimeView) {
            $contents = file_get_contents(base_path($dateTimeView));

            $this->assertIsString($contents);
            $this->assertStringContainsString('formatDateTime', $contents, $dateTimeView);
            $this->assertStringNotContainsString('new Intl.DateTimeFormat(undefined', $contents, $dateTimeView);
            $this->assertStringNotContainsString('new Intl.DateTimeFormat("en-US"', $contents, $dateTimeView);
        }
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
        $this->assertStringContainsString('h-64 sm:h-96', $monitoringAnalytics);
        $this->assertStringContainsString('grid-cols-[1.25rem_minmax(0,1fr)]', $monitoringAnalytics);
        $this->assertStringContainsString('row-span-3 flex justify-center pt-0.5', $monitoringAnalytics);
        $this->assertStringContainsString('col-start-2 mt-0 grid min-w-0 grid-cols-2', $monitoringAnalytics);
        $this->assertStringContainsString('rounded-lg px-2.5 py-1 text-xs font-medium', $monitoringAnalytics);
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
        $this->assertStringContainsString('outline: "border-wg-accent bg-transparent text-wg-accent', $button);
        $this->assertStringContainsString('focus-visible:outline-wg-focus', $button);
        $this->assertStringContainsString('<Button type="submit">Apply</Button>', $adminCrudTable);
        $this->assertStringContainsString('<Button type="submit">Apply</Button>', $adminApiPage);
    }

    public function test_uptime_calendar_exposes_daily_percentages_on_hover_and_keyboard_focus(): void
    {
        $monitoringAnalytics = file_get_contents(base_path('frontend/src/lib/components/MonitoringAnalytics.svelte'));

        $this->assertIsString($monitoringAnalytics);
        $this->assertStringContainsString('function uptimePercentage', $monitoringAnalytics);
        $this->assertStringContainsString('<Tooltip.Provider>', $monitoringAnalytics);
        $this->assertStringContainsString('<Tooltip.Trigger', $monitoringAnalytics);
        $this->assertStringContainsString('<Tooltip.Content', $monitoringAnalytics);
        $this->assertStringContainsString('focus-visible:outline-wg-focus', $monitoringAnalytics);
        $this->assertStringContainsString('<span>Uptime</span>', $monitoringAnalytics);
        $this->assertStringContainsString('return formatDateTime(value, "—",', $monitoringAnalytics);
        $this->assertStringNotContainsString('${value}T12:00:00', $monitoringAnalytics);
        $this->assertStringContainsString('loadPreviousCalendarMonth', $monitoringAnalytics);
        $this->assertStringContainsString('Load previous month', $monitoringAnalytics);
        $this->assertStringContainsString('oldest_available_month', $monitoringAnalytics);
    }

    public function test_preference_menus_notify_their_parent_when_opened(): void
    {
        $appearanceSelector = file_get_contents(base_path('frontend/src/lib/components/AppearanceSelector.svelte'));
        $localeSelector = file_get_contents(base_path('frontend/src/lib/components/LocaleSelector.svelte'));
        $monitoringDetail = file_get_contents(base_path('frontend/src/routes/(app)/monitorings/[id]/+page.svelte'));
        $localize = file_get_contents(base_path('frontend/src/lib/i18n/localize.ts'));

        $this->assertIsString($appearanceSelector);
        $this->assertIsString($localeSelector);
        $this->assertIsString($monitoringDetail);
        $this->assertIsString($localize);
        $this->assertStringContainsString('bind:open onOpenChange={handleOpenChange}', $appearanceSelector);
        $this->assertStringContainsString('bind:open onOpenChange={handleOpenChange}', $localeSelector);
        $this->assertStringContainsString('if (nextOpen) onOpen?.();', $appearanceSelector);
        $this->assertStringContainsString('if (nextOpen) onOpen?.();', $localeSelector);
        $this->assertStringContainsString('function translateDynamic(value: string, messages: TranslationMessages): string | undefined', $localize);
        $this->assertStringContainsString('Checked every ([\\d.,\\u00a0\\u202f]+) (minutes|seconds)', $localize);
        $this->assertStringContainsString('The first monitoring results can take up to ([\\d.,\\u00a0\\u202f]+) minutes', $localize);
        $this->assertStringContainsString('([\\d.,\\u00a0\\u202f]+) monitorings · ([\\d.,\\u00a0\\u202f]+) healthy(?: · ([\\d.,\\u00a0\\u202f]+) down)?', $localize);
        $this->assertStringContainsString('([\\d.,\\u00a0\\u202f]+) components · ([\\d.,\\u00a0\\u202f]+) monitorings', $localize);
        $this->assertStringContainsString('([\\d.,\\u00a0\\u202f]+)–([\\d.,\\u00a0\\u202f]+) of ([\\d.,\\u00a0\\u202f]+) incidents', $localize);
        $this->assertStringContainsString('function intervalLabel', $monitoringDetail);
        $this->assertStringContainsString('function periodDescription', $monitoringDetail);
    }

    public function test_public_status_page_exposes_preferences_and_uptime_tooltips(): void
    {
        $statusPage = file_get_contents(base_path('frontend/src/routes/status/[id]/+page.svelte'));
        $appearanceSelector = file_get_contents(base_path('frontend/src/lib/components/AppearanceSelector.svelte'));
        $localeSelector = file_get_contents(base_path('frontend/src/lib/components/LocaleSelector.svelte'));

        $this->assertIsString($statusPage);
        $this->assertIsString($appearanceSelector);
        $this->assertIsString($localeSelector);
        $this->assertStringContainsString('<AppearanceSelector endpoint={null} menuAlign="right" menuPlacement="below" variant="surface" />', $statusPage);
        $this->assertStringContainsString('<LocaleSelector initialLocale={data.locale} endpoint={null} menuAlign="right" menuPlacement="below" variant="surface" />', $statusPage);
        $this->assertStringContainsString('<Tooltip.Trigger type="button"', $statusPage);
        $this->assertStringContainsString('focus-visible:outline-wg-focus', $statusPage);
        $this->assertStringContainsString('<Tooltip.Content sideOffset={8}', $statusPage);
        $this->assertStringContainsString('return formatDateTime(value, "Not recorded",', $statusPage);
        $this->assertStringNotContainsString('${value}T12:00:00', $statusPage);
        $this->assertStringContainsString('document.cookie = `webguard_locale=', $localeSelector);
        $this->assertStringContainsString('if (endpoint === null)', $appearanceSelector);
        $this->assertStringContainsString('src="/brand/webguard-logo.png"', $statusPage);
        $this->assertStringContainsString('<span class="font-extrabold tracking-tight">WebGuard</span>', $statusPage);
        $this->assertStringContainsString('import { translate, type TranslationMessages } from "#lib/i18n/localize.ts";', $statusPage);
        $this->assertStringContainsString('return translate(value, data.locale, data.messages);', $statusPage);
    }

    public function test_login_page_exposes_guest_preferences_and_marketing_legal_links(): void
    {
        $loginPage = file_get_contents(base_path('frontend/src/routes/login/+page.svelte'));
        $authWorkspace = file_get_contents(base_path('frontend/src/lib/components/AuthWorkspace.svelte'));
        $guestLayout = file_get_contents(base_path('frontend/src/lib/components/GuestAuthLayout.svelte'));

        $this->assertIsString($loginPage);
        $this->assertIsString($authWorkspace);
        $this->assertIsString($guestLayout);
        $this->assertStringContainsString('showPreferences showLegalLinks', $loginPage);
        $this->assertStringContainsString('initialLocale={data.locale}', $loginPage);
        $this->assertStringContainsString('options.imprint_url', $authWorkspace);
        $this->assertStringContainsString('options.privacy_url', $authWorkspace);
        $this->assertStringContainsString('let appearanceOpen = $state(false)', $guestLayout);
        $this->assertStringContainsString('let localeOpen = $state(false)', $guestLayout);
        $this->assertStringContainsString('<AppearanceSelector endpoint={null} bind:open={appearanceOpen}', $guestLayout);
        $this->assertStringContainsString('onOpen={() => (localeOpen = false)}', $guestLayout);
        $this->assertStringContainsString('<LocaleSelector initialLocale={initialLocale} endpoint={null} bind:open={localeOpen}', $guestLayout);
        $this->assertStringContainsString('onOpen={() => (appearanceOpen = false)}', $guestLayout);
        $this->assertStringContainsString('Max-Age=${guestLocaleCookieMaxAge}', file_get_contents(base_path('frontend/src/lib/components/LocaleSelector.svelte')));
    }

    public function test_registration_page_exposes_guest_language_preferences(): void
    {
        $registrationPage = file_get_contents(base_path('frontend/src/routes/register/+page.svelte'));

        $this->assertIsString($registrationPage);
        $this->assertStringContainsString('locale: string', $registrationPage);
        $this->assertStringContainsString('initialLocale={data.locale}', $registrationPage);
        $this->assertStringContainsString('initialMode="register" showPreferences', $registrationPage);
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
        $this->assertStringContainsString('{#if !hasTechnicalMessage(entry)}', $notificationInbox);
        $this->assertStringContainsString('target="_blank" rel="noopener noreferrer"', $notificationInbox);

        $appShell = file_get_contents(base_path('frontend/src/lib/components/AppShell.svelte'));

        $this->assertIsString($appShell);
        $this->assertStringContainsString('unreadNotificationCount = $state(0)', $appShell);
        $this->assertStringContainsString('/api/notifications?limit=1&show_read=0', $appShell);
        $this->assertStringContainsString('bg-wg-status-down', $appShell);
        $this->assertStringContainsString('webguard:notifications-count', $appShell);
        $this->assertStringContainsString('publishUnreadNotificationCount', $notificationInbox);
    }

    public function test_response_time_chart_uses_the_computed_application_font_stack(): void
    {
        $monitoringAnalytics = file_get_contents(base_path('frontend/src/lib/components/MonitoringAnalytics.svelte'));

        $this->assertIsString($monitoringAnalytics);
        $this->assertStringContainsString('function chartFontFamily', $monitoringAnalytics);
        $this->assertStringContainsString('getComputedStyle(document.body).fontFamily', $monitoringAnalytics);
        $this->assertStringContainsString('const fontFamily = chartFontFamily();', $monitoringAnalytics);
        $this->assertStringContainsString('family: fontFamily', $monitoringAnalytics);
        $this->assertStringNotContainsString('family: "Sen"', $monitoringAnalytics);
    }

    public function test_shared_accessibility_components_expose_error_target_and_chart_alternatives(): void
    {
        $field = file_get_contents(base_path('frontend/src/lib/components/Field.svelte'));
        $input = file_get_contents(base_path('frontend/src/lib/components/Input.svelte'));
        $select = file_get_contents(base_path('frontend/src/lib/components/Select.svelte'));
        $textarea = file_get_contents(base_path('frontend/src/lib/components/Textarea.svelte'));
        $monitoringForm = file_get_contents(base_path('frontend/src/lib/components/MonitoringForm.svelte'));
        $button = file_get_contents(base_path('frontend/src/lib/components/ui/button/button.svelte'));
        $analytics = file_get_contents(base_path('frontend/src/lib/components/MonitoringAnalytics.svelte'));
        $health = file_get_contents(base_path('frontend/src/lib/components/ServerHealthOverview.svelte'));
        $toast = file_get_contents(base_path('frontend/src/lib/components/ToastNotification.svelte'));

        $this->assertIsString($field);
        $this->assertIsString($input);
        $this->assertIsString($select);
        $this->assertIsString($textarea);
        $this->assertIsString($monitoringForm);
        $this->assertIsString($button);
        $this->assertIsString($analytics);
        $this->assertIsString($health);
        $this->assertIsString($toast);
        $this->assertStringContainsString('data-invalid={error ? "true" : undefined}', $field);
        $this->assertStringNotContainsString('aria-describedby={error || hint ? messageId : undefined}', $field);
        $this->assertStringContainsString('provideFieldContext', $field);
        $this->assertStringContainsString('aria-describedby={describedBy}', $input);
        $this->assertStringContainsString('aria-invalid={fieldContext?.invalid ? "true"', $input);
        $this->assertStringContainsString('aria-describedby={describedBy}', $select);
        $this->assertStringContainsString('aria-invalid={fieldContext?.invalid ? "true"', $select);
        $this->assertStringContainsString('aria-describedby={describedBy}', $textarea);
        $this->assertStringContainsString('aria-invalid={fieldContext?.invalid ? "true"', $textarea);
        $this->assertStringContainsString("document.querySelector<HTMLElement>('[aria-invalid=\"true\"]')?.focus()", $monitoringForm);
        $this->assertStringContainsString('min-h-6 min-w-6', $button);
        $this->assertStringContainsString('aria-hidden="true"><canvas bind:this={responseTimeCanvas}', $analytics);
        $this->assertStringContainsString('role="img" aria-label="Server CPU RAM storage and load utilization history"', $health);
        $this->assertStringContainsString('Show chart data', $analytics);
        $this->assertStringContainsString('Response time chart data', $analytics);
        $this->assertStringContainsString('function metricSummary', $health);
        $this->assertStringContainsString('historyPeriod} days', $health);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $analytics);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $health);
        $this->assertStringContainsString('aria-live={item.tone === "error" ? "assertive" : "polite"}', $toast);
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

    public function test_sveltekit_layout_and_runtime_configuration_have_no_google_consent_integration(): void
    {
        $layout = file_get_contents(base_path('frontend/src/routes/+layout.svelte'));
        $serverLoad = file_get_contents(base_path('frontend/src/routes/+layout.server.ts'));
        $compose = file_get_contents(base_path('docker-compose.yml'));
        $environmentExample = file_get_contents(base_path('.env.example'));

        $this->assertIsString($layout);
        $this->assertIsString($serverLoad);
        $this->assertIsString($compose);
        $this->assertIsString($environmentExample);
        $this->assertStringNotContainsString('CookieConsent', $layout);
        $this->assertStringNotContainsString('analytics:', $serverLoad);
        $this->assertStringNotContainsString('GTM_CONTAINER_ID', $compose);
        $this->assertStringNotContainsString('GA4_MEASUREMENT_ID', $compose);
        $this->assertStringNotContainsString('GTM_CONTAINER_ID', $environmentExample);
        $this->assertStringNotContainsString('GA4_MEASUREMENT_ID', $environmentExample);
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

    public function test_public_status_page_has_skip_navigation_and_machine_readable_incident_dates(): void
    {
        $statusPage = file_get_contents(base_path('frontend/src/routes/status/[id]/+page.svelte'));
        $styles = file_get_contents(base_path('frontend/src/app.css'));

        $this->assertIsString($statusPage);
        $this->assertIsString($styles);
        $this->assertStringContainsString('status-skip-link', $statusPage);
        $this->assertStringContainsString('id="status-content"', $statusPage);
        $this->assertStringContainsString('<time datetime={incident.down_at}>', $statusPage);
        $this->assertStringContainsString('<time datetime={update.published_at}>', $statusPage);
        $this->assertStringContainsString('prefers-reduced-transparency', $styles);
        $this->assertStringContainsString('forced-colors: active', $styles);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $styles);
    }

    public function test_accessibility_statement_uses_configured_imprint_contact_and_localized_copy(): void
    {
        $page = file_get_contents(base_path('frontend/src/routes/accessibility/+page.svelte'));
        $server = file_get_contents(base_path('frontend/src/routes/accessibility/+page.server.ts'));
        $english = file_get_contents(base_path('resources/lang/en/sveltekit.php'));
        $german = file_get_contents(base_path('resources/lang/de/sveltekit.php'));

        $this->assertIsString($page);
        $this->assertIsString($server);
        $this->assertIsString($english);
        $this->assertIsString($german);
        $this->assertStringContainsString('href={data.imprintUrl}', $page);
        $this->assertStringContainsString('/api/auth/options', $server);
        $this->assertStringContainsString('WCAG 2.2 Level AA', $english);
        $this->assertStringContainsString('WCAG 2.2 Level AA', $german);
        $this->assertStringContainsString('remaining findings are tracked in a baseline', $english);
        $this->assertStringContainsString('VoiceOver screen reader review', $english);
        $this->assertStringContainsString('VoiceOver-Screenreader', $german);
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
}
