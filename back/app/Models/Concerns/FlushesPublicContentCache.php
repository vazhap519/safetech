<?php

namespace App\Models\Concerns;

use App\Support\FrontendRevalidator;
use App\Support\PublicContentCache;
use Illuminate\Support\Facades\DB;

trait FlushesPublicContentCache
{
    protected static function bootFlushesPublicContentCache(): void
    {
        static::saved(fn () => self::refreshPublicContent());
        static::deleted(fn () => self::refreshPublicContent());
    }

    public static function refreshPublicContent(): void
    {
        DB::afterCommit(function (): void {
            PublicContentCache::flush();

            if (! app()->runningInConsole()) {
                FrontendRevalidator::revalidate('cms');
            }
        });
    }
}
