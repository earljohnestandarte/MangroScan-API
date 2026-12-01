<?php

namespace App\Services\Report;

use App\Models\Report;
use Carbon\CarbonImmutable;

class SimplePdfRenderer
{
    /** @param array<string, mixed> $summary
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>|null  $preview
     */
    public function render(Report $report, array $summary, array $options, ?array $preview = null): string
    {
        [$width, $height] = $this->dimensions(
            (string) ($options['page_size'] ?? 'a4'),
            (string) ($options['orientation'] ?? 'portrait'),
        );

        $missionCode = (string) ($preview['mission']['mission_code'] ?? $summary['mission']['mission_code']);
        $missionTitle = (string) ($preview['mission']['mission_title'] ?? $summary['mission']['mission_title']);
        $missionId = (string) ($preview['mission']['mission_id'] ?? $summary['mission']['mission_id'] ?? $report->mission_id);
        $location = (string) ($preview['mission']['location'] ?? ($summary['site']['site_code'].' - '.$summary['site']['site_name']));
        $surveyDateRaw = $preview['mission']['survey_date'] ?? null;
        $surveyDate = is_string($surveyDateRaw) && $surveyDateRaw !== '' ? $surveyDateRaw : 'Not available';
        $generatedAt = (string) ($preview['generated_at'] ?? CarbonImmutable::now('UTC')->toIso8601String());

        $lines = [
            ['MangroScan Monitoring Report', 18, 'bold'],
            [$report->report_title, 13, 'bold'],
            ['Mission: '.$missionCode.' - '.$missionTitle.' (ID: '.$missionId.')', 9, 'normal'],
            ['Location: '.$location.' | Site: '.$summary['site']['site_name'], 9, 'normal'],
            ['Survey Date: '.$surveyDate.' | Generated: '.$generatedAt, 9, 'normal'],
            ['', 8, 'normal'],
        ];

        $limitationsText = $report->limitations
            ?: ($preview['limitations'] ?? 'AI detections and age estimates carry confidence uncertainty and require validation; missing coordinates or ages are marked Not available.');

        foreach ([
            'Audience' => $report->audience,
            'Summary' => $report->summary,
            'Interpretation' => $report->interpretation,
            'Recommendations' => $report->recommendations,
        ] as $heading => $content) {
            if ($content !== null && trim($content) !== '') {
                $lines[] = [$heading, 11, 'bold'];
                foreach ($this->wrap($content, 88) as $line) {
                    $lines[] = [$line, 9, 'normal'];
                }
                $lines[] = ['', 6, 'normal'];
            }
        }

        if (($options['include_source_summary'] ?? true) === true) {
            $lines[] = ['Detection Totals & Classification Breakdown', 11, 'bold'];
            $totalDet = (int) ($preview['totals']['total_detections'] ?? $summary['trees']['total']);
            $verifiedDet = (int) ($preview['totals']['manually_verified'] ?? $summary['trees']['validated']);
            $aiOnlyDet = (int) ($preview['totals']['ai_generated'] ?? max(0, $totalDet - $verifiedDet));
            $lines[] = [sprintf(
                'Total Detections: %d | Manually verified: %d | AI-generated: %d | Species: %d',
                $totalDet, $verifiedDet, $aiOnlyDet, (int) $summary['trees']['distinct_species'],
            ), 9, 'normal'];

            foreach (($preview['totals']['species_breakdown'] ?? []) as $row) {
                $lines[] = [sprintf('  - %s: %d', (string) ($row['species'] ?? 'Unclassified'), (int) ($row['count'] ?? 0)), 9, 'normal'];
            }
            $lines[] = [sprintf(
                'Validation Sessions: %d (%d completed) | Ground-truth records: %d',
                $summary['validation']['sessions'], $summary['validation']['completed_sessions'],
                $summary['validation']['ground_truth_records'],
            ), 9, 'normal'];
            $accuracy = collect($summary['accuracy'])->map(
                fn (?string $value, string $key): string => str_replace('_', ' ', $key).': '.($value ?? 'Not available'),
            )->implode('; ');
            foreach ($this->wrap('Accuracy Metrics: '.$accuracy, 88) as $line) {
                $lines[] = [$line, 9, 'normal'];
            }
            $lines[] = ['', 6, 'normal'];
        }

        $fieldNotes = $preview['field_notes'] ?? [];
        $lines[] = ['Field Validation Notes', 11, 'bold'];
        if (is_array($fieldNotes) && count($fieldNotes) > 0) {
            foreach ($fieldNotes as $note) {
                foreach ($this->wrap('- '.(string) $note, 86) as $wrapped) {
                    $lines[] = [$wrapped, 9, 'normal'];
                }
            }
        } else {
            $lines[] = ['No field notes recorded.', 9, 'normal'];
        }
        $lines[] = ['', 6, 'normal'];

        $detections = $preview['detections'] ?? [];
        if (is_array($detections) && count($detections) > 0) {
            $lines[] = ['Detection Records & Confidence Status', 11, 'bold'];
            foreach ($detections as $det) {
                $confLabel = $det['confidence'] !== null ? number_format((float) $det['confidence'] * 100, 1).'%' : 'Not available';
                $gpsLabel = ($det['latitude'] !== null && $det['longitude'] !== null)
                    ? sprintf('%.5f, %.5f', (float) $det['latitude'], (float) $det['longitude'])
                    : 'Not available';
                $ageLabel = $det['age_estimate_years'] !== null
                    ? 'Estimated '.number_format((float) $det['age_estimate_years'], 2).' yr'
                    : 'Not available';
                $imgLabel = $det['image_name'] ?: 'Not available';
                $aiInfo = isset($det['ai_category']) || isset($det['ai_confidence'])
                    ? sprintf(
                        ' | AI: %s (%s)',
                        (string) ($det['ai_category'] ?? 'Not available'),
                        isset($det['ai_confidence']) && $det['ai_confidence'] !== null
                            ? number_format((float) $det['ai_confidence'] * 100, 1).'%'
                            : 'N/A',
                    )
                    : '';
                $manualInfo = isset($det['verified_category']) && $det['verified_category'] !== null
                    ? sprintf(
                        ' | Verified: %s by %s on %s',
                        (string) $det['verified_category'],
                        (string) ($det['verified_by_name'] ?? 'Specialist'),
                        (string) ($det['verified_at'] ?? 'Not available'),
                    )
                    : '';
                $rowStr = sprintf(
                    '%s | %s | Conf: %s | %s | GPS: %s | Age: %s | Img: %s%s%s',
                    (string) $det['tree_code'],
                    (string) ($det['category'] ?? 'Unclassified'),
                    $confLabel,
                    (string) ($det['verification_status'] ?? 'AI-generated - Unverified'),
                    $gpsLabel,
                    $ageLabel,
                    $imgLabel,
                    $aiInfo,
                    $manualInfo,
                );
                foreach ($this->wrap($rowStr, 92) as $wrapped) {
                    $lines[] = [$wrapped, 8, 'normal'];
                }
            }
            $lines[] = ['', 6, 'normal'];
        }

        $lines[] = ['Limitations and Confidence', 11, 'bold'];
        foreach ($this->wrap($limitationsText, 88) as $line) {
            $lines[] = [$line, 9, 'normal'];
        }

        $mapPoints = [];
        foreach ($detections as $det) {
            if (isset($det['latitude'], $det['longitude']) && $det['latitude'] !== null && $det['longitude'] !== null) {
                $mapPoints[] = [
                    'lat' => (float) $det['latitude'],
                    'lng' => (float) $det['longitude'],
                    'verified' => ($det['verification_status'] ?? '') === 'Manually verified',
                ];
            }
        }

        return $this->buildMultiPageDocument(
            lines: $lines,
            mapPoints: $mapPoints,
            width: $width,
            height: $height,
            title: $report->report_title,
            headerMeta: $missionCode.' | '.$report->report_title,
            footerMeta: 'Mission ID: '.$missionId.' | Generated: '.$generatedAt,
        );
    }

    /** @return array{float, float} */
    private function dimensions(string $pageSize, string $orientation): array
    {
        $dimensions = $pageSize === 'letter' ? [612.0, 792.0] : [595.28, 841.89];

        return $orientation === 'landscape' ? [$dimensions[1], $dimensions[0]] : $dimensions;
    }

    /** @return list<string> */
    private function wrap(string $value, int $width): array
    {
        $plain = preg_replace('/\s+/', ' ', trim(strip_tags($value))) ?? '';
        if ($plain === '') {
            return [];
        }

        return explode("\n", wordwrap($plain, $width, "\n", true));
    }

    /**
     * @param list<array{0: string, 1: int, 2: string}> $lines
     * @param list<array{lat: float, lng: float, verified: bool}> $mapPoints
     */
    private function buildMultiPageDocument(
        array $lines,
        array $mapPoints,
        float $width,
        float $height,
        string $title,
        string $headerMeta,
        string $footerMeta,
    ): string {
        $topY = $height - 54.0;
        $bottomLimit = 72.0;
        $mapBoxHeight = 96.0;

        $pages = [];
        $currentStream = '';
        $y = $topY;
        $pageIndex = 0;

        $drawHeaderFooter = function (int $num, int $total) use ($width, $height, $headerMeta, $footerMeta): string {
            $out = "q\n0.40 0.45 0.48 rg\n";
            $out .= sprintf("BT /F1 8 Tf 54 %.2F Td (%s) Tj ET\n", $height - 28.0, $this->escape($headerMeta));
            $out .= sprintf("BT /F1 8 Tf 54 32.00 Td (%s) Tj ET\n", $this->escape($footerMeta.' | Page '.$num.' of '.$total));
            $out .= "0.82 0.85 0.88 RG 0.5 w 54 44 m ".sprintf('%.2F', $width - 54).' 44 l S ';
            $out .= sprintf("54 %.2F m %.2F %.2F l S\nQ\n", $height - 34.0, $width - 54.0, $height - 34.0);

            return $out;
        };

        $mapGraphic = $this->renderVectorMapBox($mapPoints, 54.0, $topY - 220.0, $width - 108.0, $mapBoxHeight);

        foreach ($lines as [$line, $size, $weight]) {
            $step = $size + 6.0;
            if ($y - $step < $bottomLimit) {
                $pages[] = $currentStream;
                $currentStream = '';
                $y = $topY;
                $pageIndex++;
            }
            $fontKey = $weight === 'bold' ? '/F2' : '/F1';
            $currentStream .= sprintf("BT %s %d Tf 54 %.2F Td (%s) Tj ET\n", $fontKey, $size, $y, $this->escape($line));
            $y -= $step;

            // Place compact vector Spatial Map overview cleanly after header metadata on page 1
            if ($pageIndex === 0 && $line === '' && $mapGraphic !== '' && $y > ($bottomLimit + $mapBoxHeight + 24.0)) {
                $mapY = $y - $mapBoxHeight;
                $mapGraphic = $this->renderVectorMapBox($mapPoints, 54.0, $mapY, $width - 108.0, $mapBoxHeight);
                $currentStream .= $mapGraphic;
                $y = $mapY - 18.0;
                $mapGraphic = '';
            }
        }
        if ($mapGraphic !== '') {
            if ($y - $mapBoxHeight < $bottomLimit) {
                $pages[] = $currentStream;
                $currentStream = '';
                $y = $topY;
            }
            $mapY = $y - $mapBoxHeight;
            $currentStream .= $this->renderVectorMapBox($mapPoints, 54.0, $mapY, $width - 108.0, $mapBoxHeight);
        }
        if ($currentStream !== '' || empty($pages)) {
            $pages[] = $currentStream;
        }

        $totalPages = count($pages);
        $objects = [];
        // 1: Catalog, 2: Pages, 3: Font F1, 4: Font F2 (Helvetica-Bold), 5: Info
        $pageObjectIds = [];
        $nextId = 6;
        foreach ($pages as $idx => $pageBody) {
            $pageObjId = $nextId++;
            $contentObjId = $nextId++;
            $pageObjectIds[] = $pageObjId;
            $fullBody = $drawHeaderFooter($idx + 1, $totalPages).$pageBody;
            $objects[$pageObjId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                $width, $height, $contentObjId,
            );
            $objects[$contentObjId] = "<< /Length ".strlen($fullBody)." >>\nstream\n".$fullBody.'endstream';
        }

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', array_map(fn (int $id): string => $id.' 0 R', $pageObjectIds)).'] /Count '.$totalPages.' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';
        $pdfDate = 'D:'.gmdate('YmdHis').'Z';
        $objects[5] = sprintf(
            '<< /Title (%s) /Producer (MangroScan Ecological Reporting Engine) /CreationDate (%s) >>',
            $this->escape($title),
            $pdfDate,
        );
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($id = 1; $id <= count($objects); $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }

        return $pdf."trailer << /Size {$count} /Root 1 0 R /Info 5 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** @param list<array{lat: float, lng: float, verified: bool}> $points */
    private function renderVectorMapBox(array $points, float $x, float $y, float $w, float $h): string
    {
        $out = "q\n";
        $out .= sprintf("0.96 0.98 0.97 rg %.2F %.2F %.2F %.2F re f\n", $x, $y, $w, $h);
        $out .= sprintf("0.70 0.78 0.74 RG 0.8 w %.2F %.2F %.2F %.2F re S\n", $x, $y, $w, $h);
        $out .= sprintf("0.07 0.25 0.18 rg BT /F2 9 Tf %.2F %.2F Td (Spatial Detection Map Overview) Tj ET\n", $x + 10.0, $y + $h - 16.0);

        if (empty($points)) {
            $out .= sprintf("0.35 0.40 0.42 rg BT /F1 9 Tf %.2F %.2F Td (Georeferenced detection coordinates: Not available) Tj ET\n", $x + 10.0, $y + ($h / 2.0) - 4.0);

            return $out."Q\n";
        }

        $minLat = min(array_column($points, 'lat'));
        $maxLat = max(array_column($points, 'lat'));
        $minLng = min(array_column($points, 'lng'));
        $maxLng = max(array_column($points, 'lng'));
        $latSpan = max(0.0005, $maxLat - $minLat);
        $lngSpan = max(0.0005, $maxLng - $minLng);

        $padX = 24.0;
        $padY = 22.0;
        $plotW = max(40.0, $w - ($padX * 2));
        $plotH = max(30.0, $h - ($padY * 2) - 8.0);

        foreach ($points as $pt) {
            $px = $x + $padX + (($pt['lng'] - $minLng) / $lngSpan) * $plotW;
            $py = $y + $padY + (($pt['lat'] - $minLat) / $latSpan) * $plotH;
            $out .= $pt['verified'] ? "0.08 0.48 0.30 rg " : "0.80 0.45 0.10 rg ";
            $out .= sprintf("%.2F %.2F 5 5 re f\n", $px - 2.5, $py - 2.5);
        }

        $boundsLabel = sprintf('Mapped points: %d | Bounds: %.4f..%.4f N, %.4f..%.4f E', count($points), $minLat, $maxLat, $minLng, $maxLng);
        $out .= sprintf("0.30 0.35 0.38 rg BT /F1 8 Tf %.2F %.2F Td (%s) Tj ET\n", $x + 10.0, $y + 7.0, $this->escape($boundsLabel));

        return $out."Q\n";
    }

    private function escape(string $value): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii === false ? '' : $ascii);
    }
}
