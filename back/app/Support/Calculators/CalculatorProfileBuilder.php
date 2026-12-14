<?php

namespace App\Support\Calculators;

use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Support\MultilingualContent;

final class CalculatorProfileBuilder
{
    public function enabled(Service $service): bool
    {
        if ($service->exists && (! $service->is_published || ($service->category_for_service_id !== null && ! $service->category?->is_published))) {
            return false;
        }

        $custom = is_array($service->lead_form) ? $service->lead_form : [];

        if (array_key_exists('calculator_enabled', $custom)) {
            return (bool) $custom['calculator_enabled'];
        }

        return $this->config($service) !== [];
    }

    /** @return array<string, mixed> */
    public function build(Service $service, string $locale): array
    {
        $locale = in_array($locale, MultilingualContent::LOCALES, true) ? $locale : 'ka';
        $config = $this->config($service);
        $pricing = is_array($config['pricing'] ?? null) ? $config['pricing'] : [];

        return [
            'intercomCatalog' => isset($config['intercom_version']) ? IntercomProfile::catalog() : null,
            'barrierCatalog' => isset($config['barrier_quote_version']) ? BarrierQuoteProfile::catalog() : null,
            'serviceId' => (int) ($service->getKey() ?? 0),
            'slug' => $service->slug,
            'name' => $this->serviceValue($service, 'name', $locale, $service->name ?: $service->title),
            'description' => $this->serviceValue($service, 'description', $locale, $service->description),
            'icon' => $service->icon ?: 'settings',
            'currency' => strtoupper($this->string($pricing['currency'] ?? 'GEL')),
            'basePrice' => $this->money($pricing['base_price'] ?? 0),
            'monthlyBasePrice' => $this->money($pricing['monthly_base_price'] ?? 0),
            'minimumPrice' => $this->money($pricing['minimum_price'] ?? 0),
            'laborPrice' => $this->money($pricing['labor_price'] ?? 0),
            'discountPercentage' => $this->percentage($pricing['discount_percentage'] ?? 0),
            'projectSize' => [
                'label' => $this->localizedLabel($config, 'project_size_label', $locale, 'Project size'),
                'options' => $this->options($config['project_size_options'] ?? [], $locale),
            ],
            'propertyType' => [
                'label' => $this->localizedLabel($config, 'property_type_label', $locale, 'Property type'),
                'options' => $this->options($config['property_type_options'] ?? [], $locale),
            ],
            'fields' => $this->fields($config['extra_fields'] ?? [], $locale),
            'packages' => $this->packages($config['packages'] ?? [], $locale),
            'components' => $this->catalogComponents(
                $service,
                $this->components($config['components'] ?? [], $locale),
            ),
            'disclaimer' => $this->localizedLabel(
                $config,
                'calculator_disclaimer',
                $locale,
                'The result is indicative. The final price is confirmed after a technical assessment.',
            ),
        ];
    }

    /** @return array<string, mixed> */
    public function config(Service $service): array
    {
        $slug = $this->string($service->slug);
        $name = $this->string($service->name ?: $service->title);
        $isCanonical = in_array($slug, CanonicalServiceCalculator::slugs(), true);
        $defaults = $isCanonical
            ? CanonicalServiceCalculator::for($slug, $name)
            : DefaultCalculatorProfiles::for($slug, $name);

        if (! $isCanonical) {
            $defaults['components'] = DefaultConfiguratorComponents::for($slug, $name);
        }

        $custom = is_array($service->lead_form) ? $service->lead_form : [];
        $config = $this->mergeConfig($defaults, $custom);

        if ($isCanonical) {
            // Compatibility and quantity rules are application logic, not
            // editorial content. Keep current canonical definitions even when
            // production still contains an older saved calculator profile.
            $config['extra_fields'] = $this->mergeDefinitionsByKey(
                $defaults['extra_fields'] ?? [],
                $custom['extra_fields'] ?? [],
            );
            $config['components'] = $this->mergeCanonicalComponentContent(
                $defaults['components'] ?? [],
                $custom['components'] ?? [],
            );
        }

        return $config;
    }

    /**
     * Preserve admin labels/prices on known fields while adding new canonical
     * inputs and dropping no longer supported legacy definitions.
     *
     * @return array<int, array<string, mixed>>
     */
    private function mergeDefinitionsByKey(mixed $defaults, mixed $custom): array
    {
        if (! is_array($defaults)) {
            return [];
        }

        $customByKey = collect(is_array($custom) ? $custom : [])
            ->filter(fn ($item): bool => is_array($item) && filled($item['key'] ?? null))
            ->keyBy(fn (array $item): string => (string) $item['key']);

        return collect($defaults)
            ->filter(fn ($item): bool => is_array($item) && filled($item['key'] ?? null))
            ->map(function (array $definition) use ($customByKey): array {
                $saved = $customByKey->get((string) $definition['key']);

                return is_array($saved)
                    ? $this->mergeConfig($definition, $saved)
                    : $definition;
            })
            ->values()
            ->all();
    }

    /**
     * Compatibility rules stay canonical while existing catalog-facing copy
     * and prices remain editable and survive profile upgrades.
     *
     * @return array<int, array<string, mixed>>
     */
    private function mergeCanonicalComponentContent(mixed $defaults, mixed $custom): array
    {
        $editableKeys = [
            'title_ka', 'title_en', 'title_ru',
            'description_ka', 'description_en', 'description_ru',
            'unit_price', 'monthly_price', 'quote_required',
        ];
        $customByKey = collect(is_array($custom) ? $custom : [])
            ->filter(fn ($item): bool => is_array($item) && filled($item['key'] ?? null))
            ->keyBy(fn (array $item): string => (string) $item['key']);

        return collect(is_array($defaults) ? $defaults : [])
            ->filter(fn ($item): bool => is_array($item) && filled($item['key'] ?? null))
            ->map(function (array $definition) use ($customByKey, $editableKeys): array {
                $saved = $customByKey->get((string) $definition['key']);

                if (! is_array($saved)) {
                    return $definition;
                }

                foreach ($editableKeys as $key) {
                    if (array_key_exists($key, $saved)) {
                        if (str_starts_with($key, 'description_') && trim((string) $saved[$key]) === '') {
                            continue;
                        }
                        $definition[$key] = $saved[$key];
                    }
                }

                return $definition;
            })
            ->values()
            ->all();
    }

    /**
     * Merge associative configuration recursively while replacing list values
     * (fields, options, packages and components) as complete admin-managed collections.
     *
     * @param  array<string, mixed>  $defaults
     * @param  array<string, mixed>  $custom
     * @return array<string, mixed>
     */
    private function mergeConfig(array $defaults, array $custom): array
    {
        foreach ($custom as $key => $value) {
            if (
                isset($defaults[$key])
                && is_array($defaults[$key])
                && is_array($value)
                && array_is_list($defaults[$key]) === false
                && array_is_list($value) === false
            ) {
                $defaults[$key] = $this->mergeConfig($defaults[$key], $value);

                continue;
            }

            $defaults[$key] = $value;
        }

        return $defaults;
    }

    private function serviceValue(
        Service $service,
        string $field,
        string $locale,
        mixed $fallback,
    ): string {
        $values = MultilingualContent::valuesForField($service, $field, $fallback);

        return $this->string($values[$locale] ?? $values['ka'] ?? $fallback);
    }

    /** @return array<int, array<string, mixed>> */
    private function options(mixed $options, string $locale): array
    {
        if (is_array($options) === false) {
            return [];
        }

        return collect($options)
            ->filter(fn ($option): bool => is_array($option) && filled($option['value'] ?? null))
            ->map(fn (array $option): array => [
                'value' => $this->string($option['value']),
                'label' => $this->localizedValue($option, $locale, $this->string($option['value'])),
                'oneTimePrice' => $this->money($option['one_time_price'] ?? 0),
                'monthlyPrice' => $this->money($option['monthly_price'] ?? 0),
            ])
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function fields(mixed $fields, string $locale): array
    {
        if (is_array($fields) === false) {
            return [];
        }

        $allowedTypes = ['text', 'number', 'textarea', 'select', 'checkbox'];

        return collect($fields)
            ->filter(fn ($field): bool => is_array($field) && filled($field['key'] ?? null))
            ->map(function (array $field) use ($allowedTypes, $locale): array {
                $type = in_array($field['type'] ?? null, $allowedTypes, true)
                    ? $field['type']
                    : 'text';

                return [
                    'key' => $this->string($field['key']),
                    'type' => $type,
                    'required' => (bool) ($field['required'] ?? false),
                    'label' => $this->localizedValue($field, $locale, $this->string($field['key'])),
                    'placeholder' => $this->localizedLabel($field, 'placeholder', $locale),
                    'help' => $this->localizedLabel($field, 'help', $locale),
                    'unit' => $this->localizedLabel($field, 'unit', $locale),
                    'min' => $this->numberOrNull($field['min'] ?? null),
                    'max' => $this->numberOrNull($field['max'] ?? null),
                    'step' => $this->numberOrNull($field['step'] ?? null),
                    'defaultValue' => $field['default'] ?? ($type === 'checkbox' ? false : ''),
                    'unitPrice' => $this->money($field['unit_price'] ?? 0),
                    'monthlyUnitPrice' => $this->money($field['monthly_unit_price'] ?? 0),
                    'priceMultiplierField' => $this->string($field['price_multiplier_field'] ?? ''),
                    'options' => $this->options($field['options'] ?? [], $locale),
                ];
            })
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function packages(mixed $packages, string $locale): array
    {
        if (is_array($packages) === false) {
            return [];
        }

        return collect($packages)
            ->filter(fn ($package): bool => is_array($package) && filled($package['key'] ?? null))
            ->map(fn (array $package): array => [
                'key' => $this->string($package['key']),
                'title' => $this->localizedLabel($package, 'title', $locale, $this->string($package['key'])),
                'description' => $this->localizedLabel($package, 'description', $locale),
                'oneTimePrice' => $this->money($package['one_time_price'] ?? 0),
                'monthlyPrice' => $this->money($package['monthly_price'] ?? 0),
                'recommended' => (bool) ($package['recommended'] ?? false),
            ])
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function components(mixed $components, string $locale): array
    {
        if (is_array($components) === false) {
            return [];
        }

        $quantityModes = ['fixed', 'field', 'ceil'];
        $operators = ['equals', 'not_equals', 'gte', 'lte', 'contains', 'one_of', 'truthy', 'falsy'];

        return collect($components)
            ->filter(fn ($component): bool => is_array($component) && filled($component['key'] ?? null))
            ->map(function (array $component) use ($locale, $quantityModes, $operators): array {
                $rules = collect(is_array($component['rules'] ?? null) ? $component['rules'] : [])
                    ->filter(fn ($rule): bool => is_array($rule) && filled($rule['field'] ?? null))
                    ->map(function (array $rule) use ($operators): array {
                        $operator = $this->string($rule['operator'] ?? 'equals');

                        return [
                            'field' => $this->string($rule['field']),
                            'operator' => in_array($operator, $operators, true) ? $operator : 'equals',
                            'value' => $this->string($rule['value'] ?? ''),
                        ];
                    })
                    ->values()
                    ->all();
                $mode = $this->string($component['quantity_mode'] ?? 'fixed');

                return [
                    'key' => $this->string($component['key']),
                    'category' => $this->string($component['category'] ?? 'other'),
                    'title' => $this->localizedLabel($component, 'title', $locale, $this->string($component['key'])),
                    'description' => $this->localizedLabel($component, 'description', $locale),
                    'unitPrice' => $this->money($component['unit_price'] ?? 0),
                    'monthlyPrice' => $this->money($component['monthly_price'] ?? 0),
                    'quantityLocked' => (bool) ($component['quantity_locked'] ?? false),
                    'priceOnRequest' => (bool) ($component['quote_required'] ?? false) && $this->money($component['unit_price'] ?? 0) <= 0,
                    'quantityMode' => in_array($mode, $quantityModes, true) ? $mode : 'fixed',
                    'quantityField' => $this->string($component['quantity_field'] ?? ''),
                    'defaultQuantity' => max(0, $this->number($component['default_quantity'] ?? 1)),
                    'unitsPerComponent' => max(1, $this->number($component['units_per_component'] ?? 1)),
                    'minimumQuantity' => max(0, $this->number($component['minimum_quantity'] ?? 0)),
                    'maximumQuantity' => $this->positiveNumberOrNull($component['maximum_quantity'] ?? null),
                    'required' => (bool) ($component['required'] ?? false),
                    'recommended' => (bool) ($component['recommended'] ?? false),
                    'exclusiveGroup' => $this->string($component['exclusive_group'] ?? ''),
                    'priority' => (int) ($component['priority'] ?? 0),
                    'rules' => $rules,
                ];
            })
            ->sortByDesc('priority')
            ->values()
            ->all();
    }

    /**
     * Apply the active commercial catalog without replacing the canonical
     * compatibility rules. This keeps the public estimator and Quote Engine
     * on the same product name, model and final selling price.
     *
     * @param  array<int, array<string, mixed>>  $components
     * @return array<int, array<string, mixed>>
     */
    private function catalogComponents(Service $service, array $components): array
    {
        if (! $service->exists || $components === []) {
            return $components;
        }

        $catalog = QuoteCatalogItem::query()
            ->where('service_id', $service->getKey())
            ->where('is_active', true)
            ->get()
            ->keyBy('component_key');

        return collect($components)
            ->map(function (array $component) use ($catalog): array {
                /** @var QuoteCatalogItem|null $item */
                $item = $catalog->get($component['key']);

                if (! $item) {
                    return $component;
                }

                $component['catalogName'] = $this->string($item->name);
                $component['brand'] = $this->string($item->brand);
                $component['model'] = $this->string($item->model);
                $component['unitPrice'] = $item->effectiveSalePrice((float) $component['unitPrice']);
                $component['priceOnRequest'] = $component['unitPrice'] <= 0;

                return CatalogCompatibility::apply($component, $item);
            })
            ->all();
    }

    /** @param  array<string, mixed>  $source */
    private function localizedLabel(
        array $source,
        string $prefix,
        string $locale,
        string $fallback = '',
    ): string {
        return $this->localizedValue([
            'ka' => $source["{$prefix}_ka"] ?? null,
            'en' => $source["{$prefix}_en"] ?? null,
            'ru' => $source["{$prefix}_ru"] ?? null,
        ], $locale, $fallback);
    }

    /** @param  array<string, mixed>  $values */
    private function localizedValue(array $values, string $locale, string $fallback = ''): string
    {
        foreach ([$locale, 'ka', 'en', 'ru'] as $candidate) {
            $value = $this->string($values[$candidate] ?? '');

            if ($value !== '') {
                return $value;
            }
        }

        return $fallback;
    }

    private function string(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function money(mixed $value): float
    {
        return round(max(0, is_numeric($value) ? (float) $value : 0), 2);
    }

    private function percentage(mixed $value): float
    {
        return round(min(100, max(0, is_numeric($value) ? (float) $value : 0)), 2);
    }

    private function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0;
    }

    private function numberOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private function positiveNumberOrNull(mixed $value): ?float
    {
        return is_numeric($value) && (float) $value > 0 ? (float) $value : null;
    }
}
