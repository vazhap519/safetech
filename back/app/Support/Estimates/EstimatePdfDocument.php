<?php

namespace App\Support\Estimates;

use App\Models\Estimate;
use App\Models\SiteSetting;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\QRCode;
use Throwable;

class EstimatePdfDocument
{
    public function render(Estimate $estimate): string
    {
        abort_if($estimate->hasInvalidInvoice(), 422, Estimate::RETAIL_WARNING);

        $estimate->loadMissing(['payments.creator', 'creditNotes.creator']);
        $branding = SiteSetting::query()->where('key', 'branding')->first()?->value ?? [];
        $contact = SiteSetting::query()->where('key', 'contact')->first()?->value ?? [];
        $paymentPayload = implode("\n", array_filter([
            "SafeTech invoice {$estimate->estimate_number}",
            'Amount due: '.number_format($estimate->balanceDue(), 2, '.', '').' GEL',
            $estimate->usesSupplierAccount() ? 'Beneficiary: '.Estimate::SUPPLIER : null,
            $estimate->usesSupplierAccount() ? 'SWIFT: '.Estimate::SWIFT : null,
            $estimate->bank_name ? "Bank: {$estimate->bank_name}" : null,
            $estimate->bank_account ? "IBAN: {$estimate->bank_account}" : null,
            'Reference: '.($estimate->payment_reference ?: $estimate->estimate_number),
        ]));

        try {
            $paymentQr = (new QRCode)->render($paymentPayload);
        } catch (Throwable) {
            $paymentQr = null;
        }

        return Pdf::loadView('estimates.pdf', [
            'estimate' => $estimate,
            'calculation' => $estimate->calculation ?? [],
            'branding' => $branding,
            'contact' => $contact,
            'paymentQr' => $paymentQr,
        ])->setPaper('a4')->output();
    }
}
