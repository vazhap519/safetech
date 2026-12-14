<?php

namespace App\Support\Calculators;

use App\Models\QuoteCatalogItem;

final class CatalogCompatibility
{
    /** @var array<int, string> */
    private const SAFE_PUBLIC_SPEC_KEYS = [
        'signal_type',
        'recorder_type',
        'channels',
        'poe_ports',
        'poe_budget_watts',
        'incoming_bandwidth_mbps',
        'max_resolution_mp',
        'sata_bays',
        'max_hdd_tb',
        'raid_levels',
        'codecs',
        'onvif',
        'power_watts',
        'ups_va',
        'ups_watts',
        'battery_wh',
        'supports_external_battery',
        'topology',
    ];

    /** @param array<string, mixed> $component */
    public static function apply(array $component, QuoteCatalogItem $item): array
    {
        $rawSpecs = is_array($item->technical_specs) ? $item->technical_specs : [];
        $specs = array_intersect_key($rawSpecs, array_flip(self::SAFE_PUBLIC_SPEC_KEYS));
        $rules = is_array($component['rules'] ?? null) ? $component['rules'] : [];
        $isScalableMultiUnit = ($component['quantity_mode'] ?? $component['quantityMode'] ?? '') === 'ceil'
            && ($component['quantity_field'] ?? $component['quantityField'] ?? '') === 'camera_count';

        if ($item->category === 'camera') {
            $signal = strtolower(trim((string) ($specs['signal_type'] ?? '')));
            if (in_array($signal, ['ip', 'analog'], true)) {
                self::appendRule($rules, 'camera_technology', 'equals', $signal);
            }
        }

        if ($item->category === 'recorder') {
            $signal = strtolower(trim((string) ($specs['signal_type'] ?? '')));
            if (in_array($signal, ['ip', 'analog'], true)) {
                self::appendRule($rules, 'camera_technology', 'equals', $signal);
            }

            if (! $isScalableMultiUnit) {
                self::appendMaximum($rules, 'camera_count', $specs['channels'] ?? null);
                self::appendMaximum($rules, 'video_bandwidth_mbps', $specs['incoming_bandwidth_mbps'] ?? null);
                self::appendMaximum($rules, 'required_raid_bays', $specs['sata_bays'] ?? null);
                self::appendMaximum($rules, 'required_storage_tb', self::usableStorageTb($specs));
            }

            self::appendMaximum($rules, 'resolution_mp', $specs['max_resolution_mp'] ?? null);
            self::appendOneOf($rules, 'recording_codec', $specs['codecs'] ?? null);
            self::appendOneOf($rules, 'storage_raid', $specs['raid_levels'] ?? null);
        }

        if ($item->category === 'network' && ! $isScalableMultiUnit) {
            self::appendMaximum($rules, 'camera_count', $specs['poe_ports'] ?? null);
            self::appendMaximum($rules, 'poe_budget_required_watts', $specs['poe_budget_watts'] ?? null);
        }

        $component['rules'] = $rules;
        $component['technicalSpecs'] = $specs;

        return $component;
    }

    /** @param array<int, array<string, mixed>> $rules */
    private static function appendRule(array &$rules, string $field, string $operator, string $value): void
    {
        foreach ($rules as $existing) {
            if (($existing['field'] ?? null) === $field
                && ($existing['operator'] ?? null) === $operator
                && strtolower((string) ($existing['value'] ?? '')) === strtolower($value)) {
                return;
            }
        }

        $rules[] = ['field' => $field, 'operator' => $operator, 'value' => $value];
    }

    /** @param array<int, array<string, mixed>> $rules */
    private static function appendMaximum(array &$rules, string $field, mixed $maximum): void
    {
        if (! is_numeric($maximum) || (float) $maximum <= 0) {
            return;
        }

        $rules[] = [
            'field' => $field,
            'operator' => 'lte',
            'value' => (string) round((float) $maximum, 3),
        ];
    }

    /** @param array<int, array<string, mixed>> $rules */
    private static function appendOneOf(array &$rules, string $field, mixed $options): void
    {
        if (! is_array($options) || $options === []) {
            return;
        }

        $values = collect($options)
            ->filter(fn ($value): bool => is_scalar($value) && trim((string) $value) !== '')
            ->map(fn ($value): string => strtolower(trim((string) $value)))
            ->unique()
            ->values()
            ->all();

        if ($values !== []) {
            $rules[] = ['field' => $field, 'operator' => 'one_of', 'value' => implode(',', $values)];
        }
    }

    /** @param array<string, mixed> $specs */
    private static function usableStorageTb(array $specs): ?float
    {
        $bays = is_numeric($specs['sata_bays'] ?? null) ? (int) $specs['sata_bays'] : 0;
        $maxDisk = is_numeric($specs['max_hdd_tb'] ?? null) ? (float) $specs['max_hdd_tb'] : 0;

        if ($bays <= 0 || $maxDisk <= 0) {
            return null;
        }

        return $bays * $maxDisk;
    }
}
