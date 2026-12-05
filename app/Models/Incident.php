<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\IncidentContributingCategory;
use App\Enums\IncidentCustomerImpact;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentType;
use App\Enums\RegionalConsensusStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Class Incident
 *
 * Represents a monitoring incident, tracking downtime and uptime.
 *
 * @property string $id
 * @property string $monitoring_id
 * @property Carbon $down_at
 * @property Carbon|null $up_at
 * @property Carbon|null $acknowledged_at
 * @property string|null $acknowledged_by
 * @property IncidentType|null $incident_type
 * @property IncidentSeverity|null $severity
 * @property IncidentCustomerImpact|null $customer_impact
 * @property array<string, mixed>|null $diagnosis_snapshot
 * @property Carbon|null $diagnosed_at
 * @property string|null $escalation_policy_id
 * @property int $escalation_step
 * @property int $escalation_iteration
 * @property Carbon|null $next_escalation_at
 * @property Carbon|null $escalation_stopped_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Monitoring $monitoring
 */
#[Fillable([
    'monitoring_id',
    'consensus_status',
    'affected_locations',
    'consensus_snapshot',
    'diagnosis_snapshot',
    'diagnosed_at',
    'problem_description',
    'resolution_description',
    'incident_type',
    'severity',
    'affected_service',
    'customer_impact',
    'contributing_category',
    'down_at',
    'up_at',
    'acknowledged_at',
    'acknowledged_by',
    'escalation_policy_id',
    'escalation_step',
    'escalation_iteration',
    'next_escalation_at',
    'escalation_stopped_at',

])]
class Incident extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    use HasUlids;

    /**
     * Get the monitoring that the incident belongs to.
     *
     * @return BelongsTo<Monitoring, $this>
     */
    public function monitoring(): BelongsTo
    {
        return $this->belongsTo(Monitoring::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    /** @return BelongsTo<EscalationPolicy, $this> */
    public function escalationPolicy(): BelongsTo
    {
        return $this->belongsTo(EscalationPolicy::class);
    }

    /**
     * @return HasMany<IncidentUpdate, $this>
     */
    public function updates(): HasMany
    {
        return $this->hasMany(IncidentUpdate::class)->latest();
    }

    /**
     * @return HasMany<IncidentFollowUp, $this>
     */
    public function followUps(): HasMany
    {
        return $this->hasMany(IncidentFollowUp::class)->latest();
    }

    /**
     * @return HasMany<IncidentTimelineEvent, $this>
     */
    public function timelineEvents(): HasMany
    {
        return $this->hasMany(IncidentTimelineEvent::class)->oldest('occurred_at');
    }

    /**
     * The attributes that should be cast to native types.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'consensus_status' => RegionalConsensusStatus::class,
            'affected_locations' => 'array',
            'consensus_snapshot' => 'array',
            'diagnosis_snapshot' => 'array',
            'diagnosed_at' => 'datetime',
            'problem_description' => 'string',
            'resolution_description' => 'string',
            'incident_type' => IncidentType::class,
            'severity' => IncidentSeverity::class,
            'customer_impact' => IncidentCustomerImpact::class,
            'contributing_category' => IncidentContributingCategory::class,
            'down_at' => 'datetime',
            'up_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'next_escalation_at' => 'datetime',
            'escalation_stopped_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
