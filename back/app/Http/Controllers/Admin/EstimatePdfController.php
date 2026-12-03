<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Estimate;
use App\Models\User;
use App\Support\Estimates\EstimatePdfDocument;
use Filament\Facades\Filament;
use Illuminate\Http\Response;

class EstimatePdfController extends Controller
{
    public function __invoke(int|string $estimate, EstimatePdfDocument $document): Response
    {
        $user = auth()->user();

        abort_unless(
            $user instanceof User && $user->canAccessPanel(Filament::getPanel('admin')),
            403,
        );

        $record = Estimate::query()->findOrFail($estimate);
        $safeNumber = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $record->estimate_number), '-');
        $filename = ($safeNumber !== '' ? $safeNumber : 'estimate-'.$record->getKey()).'.pdf';

        return response($document->render($record), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }
}
