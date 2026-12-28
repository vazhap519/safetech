<?php

namespace App\Support;

use Illuminate\Support\Collection;

final class SiteSettingValueNormalizer
{
    /** @return array<string, mixed> */
    public static function normalize(string $key, mixed $value): array
    {
        $payload = is_array($value) ? $value : [];

        return match ($key) {
            'contact' => self::normalizeContact($payload),
            'socials' => self::normalizeSocials($payload),
            default => $payload,
        };
    }

    /** @param array<string, mixed> $value
     * @return array<string, mixed>
     */
    public static function normalizeContact(array $value): array
    {
        $labels = [];
        foreach ((array) ($value['phone_labels'] ?? []) as $row) {
            if (is_array($row) && is_string($row['value'] ?? null)) {
                $labels[trim($row['value'])] = $row;
            }
        }
        foreach ((array) ($value['phones'] ?? []) as $row) {
            if (is_array($row) && is_string($row['value'] ?? null)) {
                $labels[trim($row['value'])] = $row;
            }
        }
        if (filled($value['phone'] ?? null) && array_key_exists('phone_label', $value)) {
            $labels[trim($value['phone'])] = [
                'label' => $value['phone_label'],
                'label_en' => $value['phone_label_en'] ?? '',
                'label_ru' => $value['phone_label_ru'] ?? '',
            ];
        }
        unset($value['phone_label'], $value['phone_label_en'], $value['phone_label_ru']);

        $phones = self::normalizePhoneCollection($value['phones'] ?? []);

        if (filled($value['phone'] ?? null)) {
            $phones->prepend(trim((string) $value['phone']));
        }

        $normalizedPhones = $phones
            ->filter()
            ->unique()
            ->values()
            ->all();

        return array_merge($value, [
            'phone' => $normalizedPhones[0] ?? '',
            'phones' => $normalizedPhones,
            'packages_enabled' => self::booleanValue($value['packages_enabled'] ?? true, true),
            'phone_labels' => array_map(static fn (string $number): array => [
                'value' => $number,
                'label' => self::trimmedString($labels[$number]['label'] ?? ''),
                'label_en' => self::trimmedString($labels[$number]['label_en'] ?? ''),
                'label_ru' => self::trimmedString($labels[$number]['label_ru'] ?? ''),
            ], $normalizedPhones),
            'email' => self::trimmedString($value['email'] ?? ''),
            'address' => self::trimmedString($value['address'] ?? ''),
            'address_en' => self::trimmedString($value['address_en'] ?? ''),
            'address_ru' => self::trimmedString($value['address_ru'] ?? ''),
            'whatsapp' => self::trimmedString($value['whatsapp'] ?? ''),
            'whatsapp_enabled' => self::booleanValue($value['whatsapp_enabled'] ?? true, true),
            'whatsapp_message' => self::stringValue($value['whatsapp_message'] ?? ''),
            'whatsapp_message_en' => self::stringValue($value['whatsapp_message_en'] ?? ''),
            'whatsapp_message_ru' => self::stringValue($value['whatsapp_message_ru'] ?? ''),
            'hours' => self::stringValue($value['hours'] ?? ''),
            'hours_en' => self::stringValue($value['hours_en'] ?? ''),
            'hours_ru' => self::stringValue($value['hours_ru'] ?? ''),
            'lead_email' => self::trimmedString(
                $value['lead_email'] ?? 'info@safetech.ge',
                'info@safetech.ge',
            ),
        ]);
    }

    /** @param array<string, mixed> $value
     * @return array<string, mixed>
     */
    public static function normalizeSocials(array $value): array
    {
        // links_managed distinguishes the new repeater format from legacy records.
        // Existing production rows may contain both links: [] (added by a seeder)
        // and old top-level network keys. We migrate those once, then the repeater
        // becomes authoritative so a deleted row can never be resurrected.
        $linksManaged = self::booleanValue($value['links_managed'] ?? false, false);
        $links = collect(is_array($value['links'] ?? null) ? $value['links'] : [])
            ->map(fn (mixed $item): ?array => self::normalizeSocialLinkItem($item))
            ->filter(fn (?array $item): bool => is_array($item));

        if (! $linksManaged) {
            foreach ($value as $network => $href) {
                $normalizedNetwork = self::normalizeSocialNetwork(is_string($network) ? $network : null);

                if ($normalizedNetwork === null || ! is_string($href) || blank($href)) {
                    continue;
                }

                $links->push([
                    'network' => $normalizedNetwork,
                    'label' => self::socialLabel($normalizedNetwork),
                    'href' => trim($href),
                    'enabled' => true,
                    'open_in_new_tab' => true,
                ]);
            }
        }

        // Strip old scalar social keys from the normalized payload. The edit form
        // receives only the repeater state, and saving it marks that state managed.
        foreach (array_keys($value) as $key) {
            if (self::normalizeSocialNetwork(is_string($key) ? $key : null) !== null) {
                unset($value[$key]);
            }
        }

        $shareButtons = collect(is_array($value['share_buttons'] ?? null) ? $value['share_buttons'] : [])
            ->map(fn (mixed $button): ?array => self::normalizeShareButtonItem($button))
            ->filter(fn (?array $button): bool => is_array($button))
            ->unique('type')
            ->values()
            ->all();

        return array_merge($value, [
            'links_managed' => true,
            'links' => $links
                ->unique(fn (array $item): string => "{$item['network']}|{$item['href']}")
                ->values()
                ->all(),
            'share_enabled' => self::booleanValue($value['share_enabled'] ?? true, true),
            'share_on_services' => self::booleanValue($value['share_on_services'] ?? true, true),
            'share_on_projects' => self::booleanValue($value['share_on_projects'] ?? true, true),
            'share_title' => self::stringValue($value['share_title'] ?? ''),
            'share_title_ka' => self::trimmedString($value['share_title_ka'] ?? ''),
            'share_title_en' => self::trimmedString($value['share_title_en'] ?? ''),
            'share_title_ru' => self::trimmedString($value['share_title_ru'] ?? ''),
            'share_buttons' => $shareButtons,
        ]);
    }

    private static function normalizePhoneCollection(mixed $value): Collection
    {
        return collect(is_array($value) ? $value : [])
            ->map(function (mixed $phone): ?string {
                if (is_array($phone)) {
                    $phone = $phone['value'] ?? null;
                }

                if (! is_string($phone)) {
                    return null;
                }

                $phone = trim($phone);

                return $phone !== '' ? $phone : null;
            })
            ->filter();
    }

    /** @return array{network: string, label: string, href: string, enabled: bool, open_in_new_tab: bool}|null */
    private static function normalizeSocialLinkItem(mixed $item): ?array
    {
        if (! is_array($item)) {
            return null;
        }

        $network = self::normalizeSocialNetwork(
            is_string($item['network'] ?? null) ? $item['network'] : null,
        );
        $href = is_string($item['href'] ?? null) ? trim((string) $item['href']) : '';

        if ($network === null || $href === '') {
            return null;
        }

        $label = is_string($item['label'] ?? null) && trim((string) $item['label']) !== ''
            ? trim((string) $item['label'])
            : self::socialLabel($network);

        return [
            'network' => $network,
            'label' => $label,
            'href' => $href,
            'enabled' => self::booleanValue($item['enabled'] ?? true, true),
            'open_in_new_tab' => self::booleanValue($item['open_in_new_tab'] ?? true, true),
        ];
    }

    /** @return array{type: string, label: string, enabled: bool}|null */
    private static function normalizeShareButtonItem(mixed $item): ?array
    {
        if (is_string($item)) {
            $item = ['type' => $item];
        }

        if (! is_array($item)) {
            return null;
        }

        $type = self::normalizeShareType(
            is_string($item['type'] ?? null)
                ? $item['type']
                : (is_string($item['name'] ?? null) ? $item['name'] : null),
        );

        if ($type === null) {
            return null;
        }

        return [
            'type' => $type,
            'label' => self::trimmedString($item['label'] ?? ''),
            'enabled' => self::booleanValue($item['enabled'] ?? true, true),
        ];
    }

    private static function normalizeSocialNetwork(?string $network): ?string
    {
        $normalized = strtolower(trim((string) $network));

        return match ($normalized) {
            'facebook', 'linkedin', 'instagram', 'tiktok', 'whatsapp', 'viber', 'pinterest', 'email', 'x', 'youtube', 'telegram' => $normalized,
            'twitter' => 'x',
            default => null,
        };
    }

    private static function normalizeShareType(?string $type): ?string
    {
        $normalized = strtolower(trim((string) $type));

        return match ($normalized) {
            'facebook', 'whatsapp', 'telegram', 'linkedin', 'x', 'pinterest', 'viber', 'email', 'native', 'copy' => $normalized,
            'twitter' => 'x',
            'link' => 'copy',
            'share' => 'native',
            default => null,
        };
    }

    private static function socialLabel(string $network): string
    {
        return match ($network) {
            'linkedin' => 'LinkedIn',
            'tiktok' => 'TikTok',
            'whatsapp' => 'WhatsApp',
            'youtube' => 'YouTube',
            'pinterest' => 'Pinterest',
            'viber' => 'Viber',
            'x' => 'X',
            default => ucfirst($network),
        };
    }

    private static function booleanValue(mixed $value, bool $fallback = false): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (is_string($value)) {
            return match (strtolower(trim($value))) {
                '1', 'true', 'yes', 'on' => true,
                '0', 'false', 'no', 'off', '' => false,
                default => $fallback,
            };
        }

        return $fallback;
    }

    private static function stringValue(mixed $value, string $fallback = ''): string
    {
        return is_string($value) ? $value : $fallback;
    }

    private static function trimmedString(mixed $value, string $fallback = ''): string
    {
        return is_string($value) ? trim($value) : $fallback;
    }
}
