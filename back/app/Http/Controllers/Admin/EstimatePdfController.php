<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Estimate;
use App\Support\Estimates\EstimatePdfDocument;
use Illuminate\Http\Response;

class EstimatePdfController extends Controller
{
    public function __invoke(Estimate $estimate, EstimatePdfDocument $document): Response
    {
        abort_unless(auth()->user()?->is_admin, 403);

        return response($document->render($estimate), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$estimate->estimate_number.'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }
}
