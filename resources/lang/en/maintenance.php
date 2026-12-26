<?php

declare(strict_types=1);

return [
    'demo_limit' => 'The demo workspace allows up to 20 maintenance windows per hour.',
    'demo_private_only' => 'Demo maintenance can only target monitorings in this workspace.',
    'demo_end_required' => 'A maintenance end time is required in the demo workspace.',
    'demo_window_limit' => 'Demo maintenance can start at most 90 days ahead and last up to 30 days.',
    'demo_start_limit' => 'Demo maintenance can start at most 90 days ahead.',
    'title' => 'Maintenance',
    'schedule' => [
        'heading' => 'Schedule maintenance',
        'description' => 'Plan a maintenance window for one monitoring or apply the same window to every monitoring in a group.',
    ],
    'form' => [
        'mode' => 'Window type',
        'modes' => [
            'one_off' => 'One-off',
            'recurring' => 'Recurring',
        ],
        'scope' => 'Apply to',
        'scopes' => [
            'monitoring' => 'Single monitoring',
            'group' => 'Monitoring group',
        ],
        'monitoring' => 'Monitoring',
        'group' => 'Group',
        'select_monitoring' => 'Select monitoring',
        'select_group' => 'Select group',
        'from' => 'Maintenance from',
        'until' => 'Maintenance until',
        'recurring_starts_at' => 'First occurrence',
        'recurrence' => 'Repeats',
        'recurrences' => [
            'weekly' => 'Weekly',
            'monthly' => 'Monthly',
        ],
        'duration' => 'Duration (minutes)',
        'repeat_until' => 'Repeat until',
        'timezone' => 'Timezone',
        'recurring' => 'Recurring maintenance window',
        'help' => 'During the maintenance window, checks are skipped and the status is reported as UNKNOWN. Leave the end empty for an open-ended window.',
    ],
    'recurring' => [
        'heading' => 'Recurring windows',
        'description' => 'Repeating maintenance schedules remain active until disabled or their end date is reached.',
        'target' => 'Target',
        'schedule' => 'Schedule',
        'timezone' => 'Timezone',
        'starts' => 'First occurrence',
    ],
    'windows' => [
        'heading' => 'Planned windows',
        'description' => 'Current and upcoming windows across your monitorings.',
    ],
    'summary' => [
        'total' => 'Total',
    ],
    'table' => [
        'groups' => 'Groups',
        'actions' => 'Actions',
        'status_filter' => 'Maintenance status',
        'group_filter' => 'Monitoring group',
    ],
    'status' => [
        'active' => 'Active',
        'upcoming' => 'Upcoming',
        'expired' => 'Expired',
        'none' => 'None',
        'open_ended' => 'Open-ended',
    ],
    'actions' => [
        'schedule' => 'Schedule maintenance',
        'update' => 'Save changes',
        'edit' => 'Edit maintenance',
        'cancel_edit' => 'Cancel editing',
        'clear' => 'Clear maintenance',
        'clear_confirmation' => 'Clear this maintenance window?',
        'clear_recurring_confirmation' => 'Disable this recurring maintenance window?',
    ],
    'messages' => [
        'scheduled' => 'Maintenance was scheduled for :count monitoring.|Maintenance was scheduled for :count monitorings.',
        'updated' => 'Maintenance was updated for :count monitoring.|Maintenance was updated for :count monitorings.',
        'cleared' => 'Maintenance window was cleared.',
        'loading' => 'Loading maintenance data …',
        'error' => 'Maintenance data could not be loaded.',
        'recurring_scheduled' => 'Recurring maintenance window was scheduled.',
        'recurring_updated' => 'Recurring maintenance window was updated.',
        'recurring_cleared' => 'Recurring maintenance window was disabled.',
    ],
    'empty' => [
        'title' => 'No monitorings yet',
        'text' => 'Create a monitoring before planning maintenance.',
    ],
];
