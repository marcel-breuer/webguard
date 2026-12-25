<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import MonitoringForm from "#lib/components/MonitoringForm.svelte";
    import MonitoringOperationsPanel from "#lib/components/MonitoringOperationsPanel.svelte";
    import type { MonitoringFormOptions } from "#lib/api/monitoring.ts";

    interface Props { data: { form: MonitoringFormOptions; preferences: NotificationPreferences }; }
    let { data }: Props = $props();

    interface NotificationPreferences { effective: { notification_on_failure: boolean; notification_channels: string[]; ssl_expiry_warning_days: number; }; permitted_channels: string[]; can_update: boolean; }
</script>

<svelte:head><title>Edit monitoring | WebGuard</title></svelte:head>

<PageContainer width="narrow">
    <PageHeader title="Edit monitoring" description="Update monitoring configuration and alert behavior." />
    <MonitoringForm options={data.form} action={`/api/monitorings/${data.form.monitoring?.id}`} method="PATCH" />
    <MonitoringOperationsPanel options={data.form} preferences={data.preferences} />
</PageContainer>
