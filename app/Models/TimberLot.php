<?php

namespace App\Models;

use App\Enums\LotEventType;
use App\Enums\TimberLotStatus;
use App\Support\GeoJsonPolygon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A structured Timber Lot (implementation blueprint §8) — the unit
 * everything downstream (traceability events, mass-balance transformations,
 * the Timber Passport) attaches to. Distinct from Product: a Product is a
 * public marketplace listing; a TimberLot is the underlying supply-chain
 * object a listing may (optionally) reference.
 */
class TimberLot extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => TimberLotStatus::class,
            'quantity' => 'decimal:2',
            'volume_m3' => 'decimal:3',
            'available_quantity' => 'decimal:2',
            'reserved_quantity' => 'decimal:2',
            'origin_latitude' => 'decimal:6',
            'origin_longitude' => 'decimal:6',
            'harvest_period_start' => 'date',
            'harvest_period_end' => 'date',
        ];
    }

    /**
     * The plot/harvest-area boundary (blueprint §12), stored as a GeoJSON
     * Polygon in the jsonb `origin_boundary` column. Validated on write via
     * App\Support\GeoJsonPolygon — invalid structures never reach the DB.
     */
    protected function originBoundary(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : json_decode($value, true),
            set: function (mixed $value) {
                if (is_string($value)) {
                    $value = json_decode($value, true);
                }

                if ($value !== null && ! GeoJsonPolygon::isValid($value)) {
                    throw new \InvalidArgumentException(implode(' ', GeoJsonPolygon::geometryErrors(is_array($value) ? $value : [])));
                }

                return $value === null ? null : json_encode($value);
            },
        );
    }

    public function getRouteKeyName(): string
    {
        return 'lot_number';
    }

    /** Approximate bounding box of Cameroon: [minLat, maxLat, minLng, maxLng]. */
    public const CAMEROON_BBOX = [1.65, 13.1, 8.45, 16.2];

    /**
     * Validate origin point/boundary consistency; throws a ValidationException
     * with specific per-field messages.
     */
    public function validateOrigin(): void
    {
        $errors = [];
        $lat = $this->origin_latitude !== null ? (float) $this->origin_latitude : null;
        $lng = $this->origin_longitude !== null ? (float) $this->origin_longitude : null;

        if (($lat === null) !== ($lng === null)) {
            $errors['origin_latitude'][] = 'Origin latitude and longitude must be provided together.';
        }

        if ($lat !== null && ($lat < -90 || $lat > 90)) {
            $errors['origin_latitude'][] = 'Origin latitude must be between -90 and 90.';
        }
        if ($lng !== null && ($lng < -180 || $lng > 180)) {
            $errors['origin_longitude'][] = 'Origin longitude must be between -180 and 180.';
        }

        if ($errors === [] && $lat !== null && $lng !== null && strtoupper((string) $this->origin_country) === 'CM') {
            [$minLat, $maxLat, $minLng, $maxLng] = self::CAMEROON_BBOX;
            if ($lat < $minLat || $lat > $maxLat || $lng < $minLng || $lng > $maxLng) {
                $errors['origin_latitude'][] = 'Origin point is outside Cameroon (latitude '.$minLat.'..'.$maxLat.', longitude '.$minLng.'..'.$maxLng.').';
            }
        }

        $boundary = $this->origin_boundary;
        if (is_array($boundary)) {
            foreach (GeoJsonPolygon::geometryErrors($boundary) as $message) {
                $errors['origin_boundary'][] = $message;
            }
            if ($errors === [] && $lat !== null && $lng !== null && ! GeoJsonPolygon::containsPoint($boundary, $lng, $lat)) {
                $errors['origin_boundary'][] = 'Origin point must lie inside (or within about 100 m of) the origin boundary polygon.';
            }
        }

        if ($errors !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }
    }

    protected static function booted(): void
    {
        static::saving(function (TimberLot $lot) {
            if (! $lot->exists || $lot->isDirty(['origin_latitude', 'origin_longitude', 'origin_country', 'origin_boundary'])) {
                $lot->validateOrigin();
            }
        });

        static::creating(function (TimberLot $lot) {
            if (! $lot->lot_number) {
                $lot->lot_number = self::generateLotNumber();
            }
        });
    }

    /** "CTH-TIM-{year}-{6-digit sequence}", per the blueprint's own example format. */
    public static function generateLotNumber(): string
    {
        $year = now()->year;
        $count = self::query()->whereYear('created_at', $year)->count() + 1;

        return sprintf('CTH-TIM-%d-%06d', $year, $count);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function species(): BelongsTo
    {
        return $this->belongsTo(Species::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', TimberLotStatus::Available->value);
    }

    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->where('company_id', $companyId);
    }

    /** Records a Traceability Event Ledger entry (blueprint §10) for this lot, without callers needing to know the hash-chaining mechanics. */
    public function recordEvent(LotEventType $type, array $attributes = []): \App\Models\LotEvent
    {
        return $this->lotEvents()->create(array_merge([
            'event_type' => $type,
            'actor_id' => auth()->id(),
            'occurred_at' => now(),
        ], $attributes));
    }

    public function lotEvents(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\LotEvent::class);
    }

    /** Shipments carrying this lot (blueprint §10 wiring), with the m3 quantity on each leg. */
    public function shipments(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\App\Models\Shipment::class, 'shipment_timber_lots')->withPivot('quantity_m3');
    }

    /** Transformations (blueprint §11 mass-balance ledger) that consumed this lot as an input. */
    public function inputTransformations(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\App\Models\LotTransformation::class, 'lot_transformation_inputs')
            ->withPivot('quantity_m3')
            ->withTimestamps();
    }

    /** Transformations (blueprint §11 mass-balance ledger) that produced this lot as an output. */
    public function outputTransformations(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\App\Models\LotTransformation::class, 'lot_transformation_outputs')
            ->withPivot('quantity_m3')
            ->withTimestamps();
    }
}
