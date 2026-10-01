<?php

namespace App\Services\Site;

use App\Models\MonitoringPlot;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class MonitoringPlotDeleteService
{
    public function __construct(
        private readonly AuditLogger $auditLogger
    ) {}

    public function delete(
        MonitoringPlot $plot,
        User $actor,
        ?string $ip,
        ?string $agent,
        ?string $requestId
    ): void {
        DB::transaction(function () use ($plot, $actor, $ip, $agent, $requestId) {
            $oldValues = [
                'plot_id' => $plot->plot_id,
                'site_id' => $plot->site_id,
                'plot_code' => $plot->plot_code,
                'plot_name' => $plot->plot_name,
            ];

            $plot->delete();

            $this->auditLogger->record(
                action: 'plot.delete',
                tableName: 'monitoring_plots',
                recordId: $plot->plot_id,
                userId: $actor->user_id,
                oldValues: $oldValues,
                newValues: [
                    'is_deleted' => true,
                    'deleted_at' => (string) $plot->deleted_at,
                ],
                ipAddress: $ip,
                userAgent: $agent,
                requestId: $requestId
            );
        });
    }
}
