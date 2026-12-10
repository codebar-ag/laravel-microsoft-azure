<?php

namespace CodebarAg\MicrosoftAzure\Data\Arm;

use CodebarAg\MicrosoftAzure\Data\AzureData;
use CodebarAg\MicrosoftAzure\Data\Support\Field;

final class MetricResultData extends AzureData
{
    /**
     * @param  list<array{timestamp: ?string, total: mixed}>  $points  the first series, kept for callers that query without a dimension filter
     * @param  list<array{dimensions: array<string, string>, points: list<array{timestamp: ?string, total: mixed}>}>  $series  every series, one per dimension value when the query used a `$filter`
     */
    public function __construct(
        public string $name,
        public ?string $unit = null,
        public array $points = [],
        public array $series = [],
    ) {}

    /**
     * Map ONE entry of the metrics `value` array.
     *
     * @param  array<string, mixed>  $item
     */
    public static function fromAzure(array $item): self
    {
        $timeseries = $item['timeseries'] ?? [];

        /** @var list<array{dimensions: array<string, string>, points: list<array{timestamp: ?string, total: mixed}>}> $series */
        $series = [];

        if (is_array($timeseries)) {
            foreach ($timeseries as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $series[] = [
                    'dimensions' => self::dimensions($entry['metadatavalues'] ?? []),
                    'points' => self::points($entry['data'] ?? []),
                ];
            }
        }

        return new self(
            name: Field::arrString($item, 'name.value'),
            unit: Field::arrNullableString($item, 'unit'),
            points: $series[0]['points'] ?? [],
            series: $series,
        );
    }

    /**
     * Sum one series' points, skipping empty buckets.
     *
     * @param  list<array{timestamp: ?string, total: mixed}>  $points
     */
    public static function sumPoints(array $points): float
    {
        $sum = 0.0;

        foreach ($points as $point) {
            if (is_numeric($point['total'])) {
                $sum += (float) $point['total'];
            }
        }

        return $sum;
    }

    /**
     * @return array<string, string>
     */
    private static function dimensions(mixed $metadataValues): array
    {
        $dimensions = [];

        if (! is_array($metadataValues)) {
            return $dimensions;
        }

        foreach ($metadataValues as $metadata) {
            if (! is_array($metadata)) {
                continue;
            }

            $nameField = $metadata['name'] ?? null;
            $name = is_array($nameField) ? ($nameField['value'] ?? null) : null;
            $value = $metadata['value'] ?? null;

            if (is_string($name) && is_string($value)) {
                $dimensions[$name] = $value;
            }
        }

        return $dimensions;
    }

    /**
     * @return list<array{timestamp: ?string, total: mixed}>
     */
    private static function points(mixed $rawData): array
    {
        $points = [];

        if (! is_array($rawData)) {
            return $points;
        }

        foreach ($rawData as $point) {
            if (! is_array($point)) {
                continue;
            }

            $value = null;
            foreach (['total', 'average', 'count', 'minimum', 'maximum'] as $aggregation) {
                if (array_key_exists($aggregation, $point)) {
                    $value = $point[$aggregation];

                    break;
                }
            }

            $points[] = [
                'timestamp' => isset($point['timeStamp']) && is_string($point['timeStamp'])
                    ? $point['timeStamp']
                    : (isset($point['timestamp']) && is_string($point['timestamp']) ? $point['timestamp'] : null),
                'total' => $value,
            ];
        }

        return $points;
    }
}
