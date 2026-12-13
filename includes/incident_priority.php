<?php

declare(strict_types=1);

function calculateIncidentPriority(array $report): array
{
    $points = [];
    $points['injuries'] = min(30, max(0, (int) ($report['injured_people'] ?? 0)) * 6);
    $points['missing'] = min(20, max(0, (int) ($report['missing_people'] ?? 0)) * 5);
    $points['affected'] = min(15, (int) ceil(max(0, (int) ($report['affected_people'] ?? 0)) / 10));
    $points['evacuation'] = min(10, max(0, (int) ($report['evacuation_needed'] ?? 0)) * 2);
    $points['vulnerability'] = min(10, (int) ceil(max(0, (int) ($report['vulnerable_households'] ?? 0)) / 5));

    $roadAccess = (string) ($report['road_accessibility'] ?? 'Unknown');
    $points['road_access'] = match ($roadAccess) {
        'Blocked' => 15,
        'Limited' => 8,
        'Unknown' => 2,
        default => 0,
    };

    $needFields = ['food_requirements', 'water_requirements', 'medical_requirements', 'shelter_requirements'];
    $unmetNeedCount = count(array_filter(
        $needFields,
        static fn(string $field): bool => (int) ($report[$field] ?? 0) > 0
    ));
    $points['essential_needs'] = min(12, $unmetNeedCount * 3);

    $score = min(100, array_sum($points));
    $priority = match (true) {
        $score >= 70 => 'Critical',
        $score >= 45 => 'High',
        $score >= 20 => 'Moderate',
        default => 'Low',
    };
    $reasons = [];
    foreach ([
        'injuries' => 'injuries reported',
        'missing' => 'people reported missing',
        'affected' => 'affected population',
        'evacuation' => 'evacuation need',
        'vulnerability' => 'vulnerable households',
        'road_access' => 'road access',
        'essential_needs' => 'essential supply needs',
    ] as $key => $label) {
        if ($points[$key] > 0) {
            $reasons[] = $label;
        }
    }

    return [
        'score' => $score,
        'level' => $priority,
        'explanation' => $reasons
            ? 'Automated estimate raised by ' . implode(', ', $reasons) . '. Coordinator review is required.'
            : 'No additional urgency indicators were reported. Coordinator review is required.',
    ];
}
