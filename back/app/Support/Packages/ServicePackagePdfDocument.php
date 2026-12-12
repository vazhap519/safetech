<?php

namespace App\Support\Packages;

use App\Models\ServicePackage;
use App\Models\SiteSetting;
use App\Support\MultilingualContent;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\QRCode;
use Throwable;

final class ServicePackagePdfDocument
{
    public function render(
        ServicePackage $package,
        string $locale = 'ka',
        bool $includeInstallation = true,
    ): string {
        $resolvedLocale = in_array($locale, MultilingualContent::LOCALES, true) ? $locale : 'ka';
        $package->loadMissing(['service', 'items.catalogItem']);

        $branding = SiteSetting::query()->where('key', 'branding')->first()?->value ?? [];
        $contact = SiteSetting::query()->where('key', 'contact')->first()?->value ?? [];

        $breakdown = $package->pricingBreakdown();
        $visibleItems = $package->items->filter(function ($item) use ($includeInstallation): bool {
            if ($includeInstallation) {
                return true;
            }

            return strtolower(trim((string) ($item->catalogItem?->category ?? ''))) !== 'labor';
        })->values();

        $fullAmount = $package->price_status === ServicePackage::PRICE_QUOTE
            ? null
            : ($package->display_price !== null ? (float) $package->display_price : null);

        if ($includeInstallation || ! $breakdown['hasLaborItems']) {
            $activeAmount = $fullAmount;
            $compareAtAmount = $package->compare_at_price !== null
                && $activeAmount !== null
                && (float) $package->compare_at_price > $activeAmount
                ? (float) $package->compare_at_price
                : null;
            $partialSubtotal = $activeAmount === null && ($breakdown['equipmentTotal'] + $breakdown['laborTotal']) > 0
                ? round($breakdown['equipmentTotal'] + $breakdown['laborTotal'], 2)
                : null;
        } else {
            $activeAmount = $breakdown['equipmentComplete'] && $breakdown['equipmentTotal'] > 0
                ? $breakdown['equipmentTotal']
                : null;
            $compareAtAmount = null;
            $partialSubtotal = $activeAmount === null && $breakdown['equipmentTotal'] > 0
                ? $breakdown['equipmentTotal']
                : null;
        }

        $discountPercent = ($includeInstallation || ! $breakdown['hasLaborItems'])
            ? $package->effectiveDiscountPercent()
            : null;
        $promoBadge = $package->localized('promo_badge', $resolvedLocale);

        $inclusionsRaw = is_array($package->inclusions) ? $package->inclusions : [];
        $inclusions = [
            'installation' => $includeInstallation && (bool) ($inclusionsRaw['installation'] ?? false),
            'cabling' => (bool) ($inclusionsRaw['cabling'] ?? false),
            'transport' => (bool) ($inclusionsRaw['transport'] ?? false),
            'tax' => (bool) ($inclusionsRaw['tax'] ?? false),
        ];

        $serviceName = MultilingualContent::valuesForField(
            $package->service,
            'name',
            $package->service->name,
        )[$resolvedLocale] ?: $package->service->name;

        $packageUrl = 'https://safetech.ge/packages?service='.rawurlencode($package->service->slug);
        try {
            $qrImage = (new QRCode)->render($packageUrl);
        } catch (Throwable) {
            $qrImage = null;
        }

        $copy = $this->copyForLocale($resolvedLocale);
        $currency = strtoupper($package->currency ?: 'GEL');
        $rawPhone = trim((string) ($contact['phone'] ?? ''));
        $formattedPhone = preg_match('/^(?:5\d{8}|32\d{7})$/', preg_replace('/\D+/', '', $rawPhone) ?? '')
            ? '+995 '.preg_replace('/\D+/', '', $rawPhone)
            : $rawPhone;

        return Pdf::loadView('packages.pdf', [
            'package' => $package,
            'locale' => $resolvedLocale,
            'includeInstallation' => $includeInstallation,
            'title' => $package->localized('title', $resolvedLocale),
            'description' => $package->localized('description', $resolvedLocale),
            'serviceName' => $serviceName,
            'warranty' => $package->localized('warranty', $resolvedLocale),
            'availability' => $package->localized('availability', $resolvedLocale),
            'items' => $visibleItems,
            'activeAmount' => $activeAmount,
            'compareAtAmount' => $compareAtAmount,
            'partialSubtotal' => $partialSubtotal,
            'discountPercent' => $discountPercent,
            'promoBadge' => $promoBadge,
            'priceStatus' => $package->price_status,
            'currency' => $currency,
            'inclusions' => $inclusions,
            'branding' => is_array($branding) ? $branding : [],
            'contactEmail' => trim((string) ($contact['email'] ?? 'info@safetech.ge')) ?: 'info@safetech.ge',
            'contactPhone' => $formattedPhone,
            'contactAddress' => trim((string) ($contact['address'] ?? '')),
            'qrImage' => $qrImage,
            'copy' => $copy,
        ])->setPaper('a4')->output();
    }

    /**
     * @return array<string, string>
     */
    private function copyForLocale(string $locale): array
    {
        return match ($locale) {
            'en' => [
                'subtitle' => 'Package Specification & Indicative Estimate',
                'dateLabel' => 'Date',
                'serviceLabel' => 'Service',
                'modeLabel' => 'Scope',
                'modeWithInstall' => 'Equipment + Installation',
                'modeEquipmentOnly' => 'Equipment Only',
                'from' => 'From',
                'quoteOnRequest' => 'Price on request',
                'equipmentSubtotal' => 'Equipment subtotal',
                'itemsTitle' => 'Included Components & Pricing',
                'colItem' => 'Component',
                'colBrandModel' => 'Brand / Model',
                'colQty' => 'Qty',
                'colUnit' => 'Unit Price',
                'colTotal' => 'Total',
                'onRequest' => 'On request',
                'included' => 'Included',
                'excluded' => 'Not included',
                'installation' => 'Installation',
                'cabling' => 'Cabling',
                'transport' => 'Transport',
                'tax' => 'Tax',
                'warranty' => 'Warranty',
                'availability' => 'Availability',
                'scanQr' => 'Open packages catalog online',
                'note' => 'Note: Prices are indicative and finalized after confirming object geometry, cable routing length, and mounting conditions.',
            ],
            'ru' => [
                'subtitle' => 'Спецификация комплекта и предварительный расчёт',
                'dateLabel' => 'Дата',
                'serviceLabel' => 'Услуга',
                'modeLabel' => 'Формат',
                'modeWithInstall' => 'Оборудование + монтаж',
                'modeEquipmentOnly' => 'Только оборудование',
                'from' => 'От',
                'quoteOnRequest' => 'Цена по запросу',
                'equipmentSubtotal' => 'Предварительная сумма',
                'itemsTitle' => 'Состав комплекта и стоимость позиций',
                'colItem' => 'Позиция',
                'colBrandModel' => 'Бренд / Модель',
                'colQty' => 'Кол-во',
                'colUnit' => 'Цена ед.',
                'colTotal' => 'Сумма',
                'onRequest' => 'По запросу',
                'included' => 'Включено',
                'excluded' => 'Не включено',
                'installation' => 'Монтаж',
                'cabling' => 'Кабель',
                'transport' => 'Транспорт',
                'tax' => 'Налог',
                'warranty' => 'Гарантия',
                'availability' => 'Наличие',
                'scanQr' => 'Открыть каталог онлайн',
                'note' => 'Примечание: цены ориентировочные и уточняются с учётом параметров объекта, длины кабеля и условий монтажа.',
            ],
            default => [
                'subtitle' => 'კომპლექტაციის სპეციფიკაცია და წინასწარი გათვლა',
                'dateLabel' => 'თარიღი',
                'serviceLabel' => 'სერვისი',
                'modeLabel' => 'ფორმატი',
                'modeWithInstall' => 'აპარატურა + მონტაჟი',
                'modeEquipmentOnly' => 'მხოლოდ აპარატურა',
                'from' => 'დან',
                'quoteOnRequest' => 'ფასი მოთხოვნით',
                'equipmentSubtotal' => 'წინასწარი ჯამი',
                'itemsTitle' => 'შემადგენლობა და კომპონენტების ფასები',
                'colItem' => 'დასახელება',
                'colBrandModel' => 'ბრენდი / მოდელი',
                'colQty' => 'რაოდენობა',
                'colUnit' => 'ერთეული',
                'colTotal' => 'ჯამი',
                'onRequest' => 'მოთხოვნით',
                'included' => 'შედის',
                'excluded' => 'არ შედის',
                'installation' => 'მონტაჟი',
                'cabling' => 'კაბელი',
                'transport' => 'ტრანსპორტი',
                'tax' => 'გადასახადი',
                'warranty' => 'გარანტია',
                'availability' => 'ხელმისაწვდომობა',
                'scanQr' => 'იხილეთ კატალოგი ონლაინ',
                'note' => 'შენიშვნა: ფასები საორიენტაციოა და საბოლოოდ ზუსტდება ობიექტის სპეციფიკისა და კაბელის სიგრძის მიხედვით.',
            ],
        };
    }
}
