<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MonitoringTagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['user_id', 'team_id', 'name', 'color'])]
#[Table(name: 'monitoring_tags', key: 'id', keyType: 'string')]
class MonitoringTag extends Model
{
    /** @use HasFactory<MonitoringTagFactory> */
    use HasFactory;
    use HasUlids;

    /** @use HasFactory<MonitoringTagFactory> */
    protected static function newFactory(): MonitoringTagFactory
    {
        return MonitoringTagFactory::new();
    }

    /** @return BelongsToMany<Monitoring, $this> */
    public function monitorings(): BelongsToMany
    {
        return $this->belongsToMany(Monitoring::class, 'monitoring_tag_monitoring');
    }
}
