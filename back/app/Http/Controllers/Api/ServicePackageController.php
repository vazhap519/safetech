<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServicePackageResource;
use App\Models\ServicePackage;
use App\Support\Packages\ServicePackagePdfDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class ServicePackageController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $service = $request->string('service')->trim()->toString();

        $packages = ServicePackage::query()
            ->published()
            ->with(['service', 'items.catalogItem'])
            ->when($service !== '', fn ($query) => $query->whereHas(
                'service',
                fn ($serviceQuery) => $serviceQuery->where('slug', $service),
            ))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return ServicePackageResource::collection($packages);
    }

    public function show(Request $request, string $slug): ServicePackageResource
    {
        $package = ServicePackage::query()
            ->published()
            ->with(['service', 'items.catalogItem'])
            ->where('slug', $slug)
            ->firstOrFail();

        return new ServicePackageResource($package);
    }

    public function pdf(
        Request $request,
        string $slug,
        ServicePackagePdfDocument $document,
    ): Response {
        $package = ServicePackage::query()
            ->published()
            ->with(['service', 'items.catalogItem'])
            ->where('slug', $slug)
            ->firstOrFail();

        $locale = $request->string('locale')->trim()->toString();
        $installationRaw = strtolower($request->string('installation', '1')->trim()->toString());
        $includeInstallation = ! in_array($installationRaw, ['0', 'false', 'no'], true);
        $downloadRaw = strtolower($request->string('download', '0')->trim()->toString());
        $download = in_array($downloadRaw, ['1', 'true', 'yes'], true);

        $pdf = $document->render($package, $locale ?: 'ka', $includeInstallation);
        $disposition = $download ? 'attachment' : 'inline';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"safetech-{$package->slug}.pdf\"",
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
