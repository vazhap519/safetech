<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\LocalizesResourceContent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectSitemapResource extends JsonResource
{
    use LocalizesResourceContent;

    public function toArray(Request $request): array
    {
        $locale = $this->locale($request);
        $fallbackName = $this->name ?: $this->title;
        $title = $this->translated('title', $this->title ?: $fallbackName, $locale);
        $description = $this->translated(
            'description',
            $this->description ?: ($this->excerpt ?: $this->content),
            $locale,
        );

        return [
            'slug' => $this->slug,
            'name' => $this->translated('name', $fallbackName, $locale),
            'title' => $title,
            'description' => $description,
            'image' => $this->cover_url ?: $this->image,
            'category' => $this->category_slug,
            'videoUrl' => $this->video_url,
            'video_url' => $this->video_url,
            'seo' => [
                'noindex' => (bool) data_get($this->seo, 'noindex', false),
            ],
            'indexable' => true,
            'updated_at' => $this->updated_at?->toAtomString(),
            'publishedAt' => $this->published_at?->toAtomString(),
        ];
    }
}
