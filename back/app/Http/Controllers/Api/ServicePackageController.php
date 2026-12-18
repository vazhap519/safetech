<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServicePackageResource;
use App\Models\ServicePackage;
use App\Support\Packages\EquipmentCatalog;
use App\Support\Packages\ServicePackagePdfDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class ServicePackageController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection|JsonResponse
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

        $resources = ServicePackageResource::collection($packages);
        if (! $request->boolean('equipment')) {
            return $resources;
        }

        $rows = $resources->resolve($request);
        $services = array_column($rows, 'service');
        $names = array_column($services, 'name', 'slug');
        $offers = [];
        foreach (EquipmentCatalog::listings($request->string('locale')->toString()) as $offer) {
            $slug = $offer['service']['slug'];
            if (isset($names[$slug])) {
                $offer['service']['name'] = $names[$slug];
                $offers[] = $offer;
            }
        }

        return response()->json(['data' => array_merge($offers, $rows)]);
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
        if (str_starts_with($slug, 'equipment-')) {
            $locale = $request->string('locale')->toString();
            $offer = collect(EquipmentCatalog::listings($locale))->firstWhere('slug', $slug);
            abort_unless($offer && ServicePackage::query()->published()->whereHas(
                'service',
                fn ($query) => $query->where('slug', $offer['service']['slug']),
            )->exists(), 404);
            $disposition = $request->boolean('download') ? 'attachment' : 'inline';

            return response(EquipmentCatalog::render($offer, $locale), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "{$disposition}; filename=\"safetech-{$slug}.pdf\"",
                'X-Content-Type-Options' => 'nosniff',
                'X-Robots-Tag' => 'noindex, nofollow',
                'Cache-Control' => 'public, max-age=300',
            ]);
        }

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
