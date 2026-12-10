<?php

use CodebarAg\MicrosoftAzure\Data\Arm\MetricResultData;
use CodebarAg\MicrosoftAzure\Requests\Arm\Monitor\GetMetrics;
use CodebarAg\MicrosoftAzure\Requests\Arm\Monitor\ListMetricDefinitions;
use CodebarAg\MicrosoftAzure\Resources\MetricsResource;
use Saloon\Http\Faking\MockResponse;

it('maps metric results with name, unit and points', function (): void {
    $client = clientWithArmMock([
        GetMetrics::class => MockResponse::make(body: [
            'value' => [
                [
                    'name' => ['value' => 'Requests', 'localizedValue' => 'Requests'],
                    'unit' => 'Count',
                    'timeseries' => [
                        [
                            'data' => [
                                ['timeStamp' => '2026-01-01T00:00:00Z', 'total' => 10.5],
                                ['timeStamp' => '2026-01-01T01:00:00Z', 'total' => 25.5],
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $metrics = (new MetricsResource($client, 'subscriptions/sub-1/resourceGroups/rg-test/providers/Microsoft.Web/sites/app1'))
        ->get(['Requests'], 'PT2H', 'PT1H');

    expect($metrics)->toHaveCount(1);

    $metric = $metrics->first();

    expect($metric)->toBeInstanceOf(MetricResultData::class)
        ->and($metric->name)->toBe('Requests')
        ->and($metric->unit)->toBe('Count')
        ->and($metric->points)->toHaveCount(2)
        ->and($metric->points[0])->toBe(['timestamp' => '2026-01-01T00:00:00Z', 'total' => 10.5])
        ->and($metric->points[1]['total'])->toBe(25.5);
});

it('maps metric results from a 2023-10-01 style payload', function (): void {
    $client = clientWithArmMock([
        GetMetrics::class => MockResponse::make(body: [
            'cost' => 59,
            'interval' => 'PT1H',
            'value' => [
                [
                    'name' => ['value' => 'Requests', 'localizedValue' => 'Requests'],
                    'unit' => 'Count',
                    'errorCode' => 'Success',
                    'timeseries' => [
                        [
                            'metadatavalues' => [],
                            'data' => [
                                ['timeStamp' => '2026-01-01T00:00:00Z', 'total' => 4.5],
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $metrics = (new MetricsResource($client, 'subscriptions/sub-1/resourceGroups/rg-test/providers/Microsoft.Web/sites/app1'))
        ->get(['Requests'], 'PT2H', 'PT1H');

    expect($metrics)->toHaveCount(1)
        ->and($metrics->first()->points[0]['total'])->toBe(4.5);
});

it('sends a dimension filter and maps one series per dimension value', function (): void {
    $client = clientWithArmMock([
        GetMetrics::class => MockResponse::make(body: [
            'value' => [
                [
                    'name' => ['value' => 'ProcessedPromptTokens'],
                    'unit' => 'Count',
                    'timeseries' => [
                        [
                            'metadatavalues' => [['name' => ['value' => 'modeldeploymentname'], 'value' => 'gpt-5-4-nano']],
                            'data' => [['timeStamp' => '2026-01-01T00:00:00Z', 'total' => 100.0], ['timeStamp' => '2026-01-02T00:00:00Z']],
                        ],
                        [
                            'metadatavalues' => [['name' => ['value' => 'modeldeploymentname'], 'value' => 'text-embedding-3-large']],
                            'data' => [['timeStamp' => '2026-01-01T00:00:00Z', 'total' => 40.0], ['timeStamp' => '2026-01-02T00:00:00Z', 'total' => 2.0]],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $metrics = (new MetricsResource($client, 'subscriptions/sub-1/resourceGroups/rg/providers/Microsoft.CognitiveServices/accounts/a'))
        ->get(['ProcessedPromptTokens'], 'P2D', 'P1D', filter: "ModelDeploymentName eq '*'");

    $metric = $metrics->first();

    expect($metric->series)->toHaveCount(2)
        ->and($metric->series[0]['dimensions'])->toBe(['modeldeploymentname' => 'gpt-5-4-nano'])
        ->and($metric->series[1]['dimensions'])->toBe(['modeldeploymentname' => 'text-embedding-3-large'])
        ->and(MetricResultData::sumPoints($metric->series[1]['points']))->toBe(42.0)
        ->and(MetricResultData::sumPoints($metric->series[0]['points']))->toBe(100.0)
        ->and($metric->points)->toBe($metric->series[0]['points']);
});

it('puts the filter into the query only when one is given', function (): void {
    $plain = new GetMetrics('/subscriptions/s/providers/x', ['A', 'B'], 'P1D');
    $filtered = new GetMetrics('/subscriptions/s/providers/x', ['A'], 'P1D', 'PT1H', 'Total', "ModelDeploymentName eq '*'");

    expect($plain->query()->all())->not->toHaveKey('$filter')
        ->and($plain->query()->get('metricnames'))->toBe('A,B')
        ->and($filtered->query()->get('$filter'))->toBe("ModelDeploymentName eq '*'")
        ->and($filtered->query()->get('interval'))->toBe('PT1H');
});

it('skips malformed dimension metadata and keeps an unfiltered result as one series without dimensions', function (): void {
    $result = MetricResultData::fromAzure([
        'name' => ['value' => 'Requests'],
        'timeseries' => [
            ['metadatavalues' => ['skip-me', ['name' => ['value' => 'a']], ['name' => 'not-an-array', 'value' => 'v']], 'data' => [['total' => 1]]],
            'skip-me',
        ],
    ]);

    expect($result->series)->toHaveCount(1)
        ->and($result->series[0]['dimensions'])->toBe([])
        ->and(MetricResultData::fromAzure(['name' => ['value' => 'R'], 'timeseries' => [['metadatavalues' => 'x', 'data' => 'y']]])->series[0])
        ->toBe(['dimensions' => [], 'points' => []]);
});

it('lists metric definitions as name/unit arrays', function (): void {
    $client = clientWithArmMock([
        ListMetricDefinitions::class => MockResponse::make(body: [
            'value' => [
                ['name' => ['value' => 'Requests'], 'unit' => 'Count'],
                ['name' => ['value' => 'CpuTime'], 'unit' => 'Seconds'],
            ],
        ]),
    ]);

    $definitions = (new MetricsResource($client, 'subscriptions/sub-1/providers/Microsoft.Web/sites/app1'))
        ->definitions();

    expect($definitions)->toHaveCount(2)
        ->and($definitions->first())->toBe(['name' => 'Requests', 'unit' => 'Count']);
});
