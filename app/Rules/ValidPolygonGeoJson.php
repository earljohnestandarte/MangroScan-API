<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidPolygonGeoJson implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value) || ($value['type'] ?? null) !== 'Polygon') {
            $fail('The :attribute field must be a GeoJSON Polygon.');

            return;
        }
        if (array_key_exists('crs', $value)) {
            $fail('Use WGS 84 longitude and latitude without a custom coordinate reference system.');

            return;
        }

        $rings = $value['coordinates'] ?? null;
        if (! is_array($rings) || ! array_is_list($rings) || $rings === []) {
            $fail('The :attribute field must contain at least one linear ring.');

            return;
        }

        foreach ($rings as $ring) {
            if (! is_array($ring) || ! array_is_list($ring) || count($ring) < 4) {
                $fail('Each :attribute linear ring must contain at least four positions.');

                return;
            }
            foreach ($ring as $position) {
                if (! is_array($position) || ! array_is_list($position) || count($position) !== 2
                    || ! is_numeric($position[0]) || ! is_numeric($position[1])
                    || ! is_finite((float) $position[0]) || ! is_finite((float) $position[1])
                    || abs((float) $position[0]) > 180 || abs((float) $position[1]) > 90) {
                    $fail('Each :attribute position must contain valid longitude and latitude.');

                    return;
                }
            }
            $vertices = array_map(static fn (array $position): array => array_map('floatval', $position), $ring);
            if ($vertices[0] !== $vertices[array_key_last($vertices)]) {
                $fail('Each :attribute linear ring must be closed.');

                return;
            }
            $points = array_unique(array_map(
                static fn (array $point): string => $point[0].','.$point[1],
                array_slice($vertices, 0, -1),
            ));
            if (count($points) < 3) {
                $fail('Each :attribute linear ring must contain at least three distinct positions.');

                return;
            }
            if (count($points) !== count($vertices) - 1) {
                $fail('Each :attribute linear ring must use each vertex only once before closing.');

                return;
            }
            if ($this->selfIntersects($vertices)) {
                $fail('Each :attribute linear ring must not self-intersect.');

                return;
            }
            if ($this->isZeroArea($vertices)) {
                $fail('Each :attribute linear ring must enclose a nonzero area.');

                return;
            }
        }
    }

    /** @param list<array{float, float}> $ring */
    private function isZeroArea(array $ring): bool
    {
        [$originX, $originY] = $ring[0];
        $doubleArea = 0.0;
        for ($index = 1; $index < count($ring) - 2; $index++) {
            $a = $ring[$index];
            $b = $ring[$index + 1];
            $doubleArea += ($a[0] - $originX) * ($b[1] - $originY) - ($a[1] - $originY) * ($b[0] - $originX);
        }

        return abs($doubleArea) <= PHP_FLOAT_EPSILON;
    }

    /** @param list<array{float, float}> $ring */
    private function selfIntersects(array $ring): bool
    {
        $lastSegment = count($ring) - 2;
        for ($first = 0; $first <= $lastSegment; $first++) {
            for ($second = $first + 2; $second <= $lastSegment; $second++) {
                if ($first === 0 && $second === $lastSegment) {
                    continue;
                }
                if ($this->segmentsIntersect($ring[$first], $ring[$first + 1], $ring[$second], $ring[$second + 1])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array{float, float} $a
     * @param array{float, float} $b
     * @param array{float, float} $c
     * @param array{float, float} $d
     */
    private function segmentsIntersect(array $a, array $b, array $c, array $d): bool
    {
        $orientation = static fn (array $p, array $q, array $r): float =>
            ($q[0] - $p[0]) * ($r[1] - $p[1]) - ($q[1] - $p[1]) * ($r[0] - $p[0]);
        $inside = static fn (array $p, array $q, array $r): bool =>
            $r[0] >= min($p[0], $q[0]) && $r[0] <= max($p[0], $q[0])
            && $r[1] >= min($p[1], $q[1]) && $r[1] <= max($p[1], $q[1]);

        $o1 = $orientation($a, $b, $c);
        $o2 = $orientation($a, $b, $d);
        $o3 = $orientation($c, $d, $a);
        $o4 = $orientation($c, $d, $b);

        return ($o1 * $o2 < 0 && $o3 * $o4 < 0)
            || ($o1 === 0.0 && $inside($a, $b, $c))
            || ($o2 === 0.0 && $inside($a, $b, $d))
            || ($o3 === 0.0 && $inside($c, $d, $a))
            || ($o4 === 0.0 && $inside($c, $d, $b));
    }
}
