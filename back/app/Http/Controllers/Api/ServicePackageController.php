<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServicePackageResource;
use App\Models\ServicePackage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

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
}
