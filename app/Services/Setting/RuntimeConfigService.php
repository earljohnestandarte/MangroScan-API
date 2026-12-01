<?php

namespace App\Services\Setting;

use App\Models\SystemSetting;
use Throwable;

class RuntimeConfigService
{
    public function confidenceThreshold(): float
    {
        $raw = $this->readValue('ai_confidence_threshold');
        if ($raw !== null && is_numeric($raw)) {
            $value = (float) $raw;

            return max(0.0, min(1.0, $value));
        }

        return (float) config('mangroscan.ai_processing.conf_threshold', 0.65);
    }

    public function retryLimit(): int
    {
        $raw = $this->readValue('processing_retry_limit');
        if ($raw !== null && is_numeric($raw)) {
            return max(1, (int) $raw);
        }

        return max(1, (int) config('mangroscan.ai_processing.retry_limit', 3));
    }

    public function confidenceTolerance(): float
    {
        $raw = $this->readValue('ai_confidence_tolerance');
        if ($raw !== null && is_numeric($raw)) {
            $value = (float) $raw;

            return max(0.0, min(1.0, $value));
        }

        return (float) config('mangroscan.ai_processing.tolerance', 0.05);
    }

    /**
     * Strict boundary rule (IP-005 & IP-005a):
     * - confidence < CONF_THRESHOLD  => requires manual verification ("AI-generated - Unverified")
     * - confidence >= CONF_THRESHOLD => passes without low-confidence manual-verification warning flag
     */
    public function requiresManualVerification(?float $confidence): bool
    {
        if ($confidence === null) {
            return true;
        }

        return $confidence < $this->confidenceThreshold();
    }

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        $threshold = $this->confidenceThreshold();

        return [
            'conf_threshold' => $threshold,
            'retry_limit' => $this->retryLimit(),
            'tolerance' => $this->confidenceTolerance(),
            'threshold_rule' => sprintf(
                'confidence < %.2f flags "Requires manual verification" ("AI-generated - Unverified"); confidence >= %.2f passes without low-confidence flag.',
                $threshold,
                $threshold,
            ),
        ];
    }

    private function readValue(string $key): ?string
    {
        try {
            $value = SystemSetting::query()->where('setting_key', $key)->value('setting_value');

            return is_string($value) ? trim($value) : ($value !== null ? (string) $value : null);
        } catch (Throwable) {
            return null;
        }
    }
}
