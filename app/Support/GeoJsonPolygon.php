<?php

namespace App\Support;

/**
 * Validation helper for a plot/harvest-area boundary stored on TimberLot
 * (implementation blueprint §12) as a portable jsonb GeoJSON Polygon —
 * deliberately NOT a PostGIS geometry column, to avoid infra risk.
 *
 * A minimal, defensive check: we are not a full GeoJSON validator, just
 * enough structural sanity to catch obviously-malformed input before it
 * lands in the database.
 */
class GeoJsonPolygon
{
    public static function isValid(array $geojson): bool
    {
        if (($geojson['type'] ?? null) !== 'Polygon') {
            return false;
        }

        $coordinates = $geojson['coordinates'] ?? null;

        if (! is_array($coordinates) || $coordinates === []) {
            return false;
        }

        foreach ($coordinates as $ring) {
            if (! self::isValidRing($ring)) {
                return false;
            }
        }

        return self::geometryErrors($geojson) === [];
    }

    /**
     * Semantic problems beyond structure: vertex ranges and self-intersection.
     * Returns a single structural message if the shape itself is invalid.
     *
     * @return list<string>
     */
    public static function geometryErrors(array $geojson): array
    {
        $coordinates = $geojson['coordinates'] ?? null;
        $structural = ($geojson['type'] ?? null) === 'Polygon' && is_array($coordinates) && $coordinates !== [];
        if ($structural) {
            foreach ($coordinates as $ring) {
                if (! self::isValidRing($ring)) {
                    $structural = false;
                    break;
                }
            }
        }
        if (! $structural) {
            return ['origin_boundary must be a valid GeoJSON Polygon with closed rings of at least 4 points.'];
        }

        $errors = [];
        foreach ($coordinates as $i => $ring) {
            foreach ($ring as $point) {
                if ($point[0] < -180 || $point[0] > 180 || $point[1] < -90 || $point[1] > 90) {
                    $errors[] = 'origin_boundary has a vertex out of range (longitude must be -180..180, latitude -90..90).';
                    break 2;
                }
            }
            if (self::ringSelfIntersects($ring)) {
                $errors[] = 'origin_boundary ring '.$i.' is self-intersecting.';
            }
        }

        return $errors;
    }

    /** Number of vertices in the outer ring, excluding the closing duplicate. */
    public static function pointCount(array $geojson): int
    {
        return max(0, count($geojson['coordinates'][0] ?? []) - 1);
    }

    /**
     * Is the point inside the outer ring, or within $tolerance degrees of its
     * edge (about 110 m per 0.001).
     */
    public static function containsPoint(array $geojson, float $lng, float $lat, float $tolerance = 0.001): bool
    {
        $ring = $geojson['coordinates'][0] ?? [];
        $n = count($ring);
        $inside = false;
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$xi, $yi] = [(float) $ring[$i][0], (float) $ring[$i][1]];
            [$xj, $yj] = [(float) $ring[$j][0], (float) $ring[$j][1]];
            if (self::distanceToSegment($lng, $lat, $xi, $yi, $xj, $yj) <= $tolerance) {
                return true;
            }
            if ((($yi > $lat) !== ($yj > $lat)) && ($lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi)) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private static function distanceToSegment(float $px, float $py, float $ax, float $ay, float $bx, float $by): float
    {
        $dx = $bx - $ax;
        $dy = $by - $ay;
        $len2 = $dx * $dx + $dy * $dy;
        $t = $len2 == 0.0 ? 0.0 : max(0.0, min(1.0, (($px - $ax) * $dx + ($py - $ay) * $dy) / $len2));

        return hypot($px - ($ax + $t * $dx), $py - ($ay + $t * $dy));
    }

    private static function ringSelfIntersects(array $ring): bool
    {
        $segments = count($ring) - 1;
        for ($i = 0; $i < $segments; $i++) {
            for ($j = $i + 1; $j < $segments; $j++) {
                $adjacent = $j === $i + 1 || ($i === 0 && $j === $segments - 1);
                if ($adjacent) {
                    continue;
                }
                if (self::segmentsIntersect($ring[$i], $ring[$i + 1], $ring[$j], $ring[$j + 1])) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function orient(array $a, array $b, array $c): int
    {
        $v = ($b[0] - $a[0]) * ($c[1] - $a[1]) - ($b[1] - $a[1]) * ($c[0] - $a[0]);

        return $v <=> 0;
    }

    private static function onSegment(array $a, array $b, array $c): bool
    {
        return min($a[0], $b[0]) <= $c[0] && $c[0] <= max($a[0], $b[0])
            && min($a[1], $b[1]) <= $c[1] && $c[1] <= max($a[1], $b[1]);
    }

    private static function segmentsIntersect(array $p1, array $p2, array $p3, array $p4): bool
    {
        $o1 = self::orient($p1, $p2, $p3);
        $o2 = self::orient($p1, $p2, $p4);
        $o3 = self::orient($p3, $p4, $p1);
        $o4 = self::orient($p3, $p4, $p2);

        if ($o1 !== $o2 && $o3 !== $o4) {
            return true;
        }

        return ($o1 === 0 && self::onSegment($p1, $p2, $p3))
            || ($o2 === 0 && self::onSegment($p1, $p2, $p4))
            || ($o3 === 0 && self::onSegment($p3, $p4, $p1))
            || ($o4 === 0 && self::onSegment($p3, $p4, $p2));
    }

    private static function isValidRing(mixed $ring): bool
    {
        if (! is_array($ring) || count($ring) < 4) {
            return false;
        }

        foreach ($ring as $point) {
            if (! self::isValidPoint($point)) {
                return false;
            }
        }

        $first = $ring[0];
        $last = $ring[count($ring) - 1];

        return $first === $last;
    }

    private static function isValidPoint(mixed $point): bool
    {
        return is_array($point)
            && count($point) === 2
            && is_numeric($point[0] ?? null)
            && is_numeric($point[1] ?? null);
    }
}
