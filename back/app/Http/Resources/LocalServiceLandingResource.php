<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\LocalizesResourceContent;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LocalServiceLandingResource extends JsonResource
{
    use LocalizesResourceContent;

    public function toArray(Request $request): array
    {
        $locale = $this->locale($request);
        $service = $this->service;
        $title = $this->translated('title', $this->title, $locale);
        $excerpt = $this->translated('excerpt', $this->excerpt, $locale);
        $content = $this->translated('content', $this->content, $locale);
        $seoTitle = $this->translated('seoTitle', $this->seo_title ?: $title, $locale);
        $seoDescription = $this->clampMetaDescription($this->translated(
            'seoDescription',
            $this->seo_description ?: ($excerpt ?: $content),
            $locale,
        ));
        // Replace only the previous published snippets. Later CMS edits take precedence.
        if ($locale === 'ka' && $this->location_slug === 'tbilisi') {
            $snippets = [
                'barrier-gate-installation' => [
                    'შლაგბაუმების მონტაჟი თბილისში. კორპუსის ეზო, ოფისი, მაღაზია ან პარკინგი: წინასწარ დგინდება შესასვლელები, მოძრაობის ნაკადი და უფლებამოსილი პირების დაშვება.',
                    'შლაგბაუმის მონტაჟი თბილისში ეზოსა და პარკინგისთვის. ნახეთ მექანიზმისა და ისრის ფასები ცალ-ცალკე. მონტაჟის შესაფასებლად მოგვწერეთ გასასვლელის სიგანე.',
                ],
                'security-camera-installation' => [
                    'უსაფრთხოების კამერების დაყენება და მონტაჟი თბილისში. კერძო სახლის, კორპუსის ეზოს, ოფისისა და მაღაზიისთვის კამერების განლაგებას ვგეგმავთ შესასვლელების…',
                    'კამერების მონტაჟი თბილისში სახლისა და ბიზნესისთვის. შეადარეთ 2, 4, 8 და 16 კამერის კომპლექტები. ტექნიკის ფასში ინსტალაცია არ შედის.',
                ],
                'low-voltage-cabling' => [
                    'სუსტი დენების გაყვანა თბილისში. ბინასა და ოფისში ოთახების განლაგება, ქსელის პორტები და საერთო საკომუნიკაციო სივრცე განსაზღვრავს ქსელის გეგმას. SafeTech.',
                    'სტრუქტურირებული საკაბელო სისტემები თბილისში. შეადარეთ CAT 5e კაბელის მეტრისა და ხვეულის ფასები. ქსელის მოსაწყობად მოგვწერეთ წერტილების რაოდენობა.',
                ],
                'intercom-access-control-installation' => [
                    'დომოფონებისა და დაშვების სისტემების მონტაჟი თბილისში. კორპუსის ეზო, ოფისი, მაღაზია ან პარკინგი: წინასწარ დგინდება შესასვლელები, მოძრაობის ნაკადი და…',
                    'ვიდეოდომოფონის მონტაჟი და დაშვების კონტროლი თბილისში. შეადარეთ დომოფონები და მოგვწერეთ კარის ტიპი, რომ შევამოწმოთ საკეტთან თავსებადობა.',
                ],
                'business-it-support' => [
                    'IT მხარდაჭერა თბილისში. საცალო ობიექტსა და ოფისში გათვალისწინებულია სავაჭრო საათები, სალაროს ან სამუშაო სადგურის გათიშვის გავლენა და ქსელის დამოკიდებულებები.',
                    'IT მხარდაჭერა თბილისში ერთჯერადი დახმარებით ან ყოველთვიური მომსახურებით. მოგვწერეთ კომპიუტერების რაოდენობა და რა უშლის ხელს თქვენს გუნდს მუშაობაში.',
                ],
                'network-installation-configuration' => [
                    'როუტერების ინსტალაცია და კონფიგურაცია თბილისში. ბინასა და ოფისში ოთახების განლაგება, ქსელის პორტები და საერთო საკომუნიკაციო სივრცე განსაზღვრავს ქსელის გეგმას.',
                    'Wi-Fi და კომპიუტერული ქსელის მოწყობა თბილისში. სუსტი სიგნალის ან კავშირის წყვეტისას მიუთითეთ სივრცის ფართობი და პრობლემური ოთახები.',
                ],
                'operating-system-installation' => [
                    'ოპერაციული სისტემების ინსტალაცია თბილისში. საოფისე სამუშაო ადგილისა და კერძო კომპიუტერისთვის წინასწარ ვარკვევთ მონაცემების შენარჩუნების, ლიცენზიებისა და…',
                    'Windows-ის გადაყენება თბილისში. მოგვწერეთ კომპიუტერის მოდელი, ირთვება თუ არა სისტემა და გჭირდებათ თუ არა ფაილების გადატანა.',
                ],
            ];
            $snippet = $snippets[$service->slug] ?? null;
            if ($snippet && $seoDescription === $snippet[0]) {
                $seoDescription = $this->clampMetaDescription($snippet[1]);
            }
        }
        $ogTitle = $this->translated('ogTitle', $seoTitle ?: $title, $locale);
        $ogDescription = $this->translated('ogDescription', $seoDescription ?: ($excerpt ?: $content), $locale);
        $localizedKeywords = data_get($this->translations, "keywords.{$locale}");
        $keywords = is_array($localizedKeywords)
            ? array_values(array_filter($localizedKeywords, 'is_string'))
            : ($this->keywords ?? []);
        $translationAvailable = $this->hasLocalizedFieldsForLocale(
            $this->resource,
            [
                'locationName' => $this->location_name,
                'title' => $this->title,
                'content' => $this->content,
                'seoTitle' => $this->seo_title ?: $this->title,
                'seoDescription' => $this->seo_description ?: ($this->excerpt ?: $this->content),
            ],
            $locale,
        );

        return [
            'id' => $this->id,
            'translationAvailable' => $translationAvailable,
            'availableLocales' => (new LocalServiceLandingSitemapResource($this->resource))->toArray($request)['availableLocales'],
            'locationSlug' => $this->location_slug,
            'locationName' => $this->translated('locationName', $this->location_name, $locale),
            'eyebrow' => $this->translated('eyebrow', $this->eyebrow, $locale),
            'title' => $title,
            'excerpt' => $excerpt,
            'content' => $content,
            'benefits' => $this->localizedItems($this->benefits, ['title', 'description'], $locale),
            'faqs' => $this->localizedItems($this->faq, ['question', 'answer'], $locale),
            'ctaTitle' => $this->translated('ctaTitle', $this->cta_title, $locale),
            'ctaText' => $this->translated('ctaText', $this->cta_text, $locale),
            'primaryKeyword' => $this->translated(
                'primaryKeyword',
                $this->primary_keyword,
                $locale,
            ),
            'keywords' => $keywords,
            'service' => [
                'slug' => $service->slug,
                'name' => $this->translatedModel(
                    $service,
                    'name',
                    $service->name ?: $service->title,
                    $locale,
                ),
                'title' => $this->translatedModel(
                    $service,
                    'title',
                    $service->title ?: $service->name,
                    $locale,
                ),
                'heroImage' => $service->image,
            ],
            'projects' => $this->publicProjects
                ->map(fn (Project $project): array => [
                    'slug' => $project->slug,
                    'title' => $this->translatedModel(
                        $project,
                        'title',
                        $project->title ?: $project->name,
                        $locale,
                    ),
                    'description' => $this->translatedModel(
                        $project,
                        'description',
                        $project->description ?: $project->excerpt,
                        $locale,
                    ),
                    'image' => $project->thumb_url ?: $project->cover_url,
                ])
                ->values()
                ->all(),
            'seo' => [
                'title' => $seoTitle ?: $title,
                'description' => $seoDescription,
                'keywords' => $keywords,
                'image' => $this->og_image_url ?: ($service->og_image_url ?: $service->social_image_url ?: $service->image),
                'noindex' => $this->noindex,
                'canonical' => data_get($this->translations, 'seo.canonical'),
                'schemaType' => data_get($this->translations, 'seo.schema_type', 'Service'),
                'og' => ['title' => $ogTitle, 'description' => $ogDescription],
                'schema' => $this->schema,
            ],
            'updated_at' => $this->updated_at?->toAtomString(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $items
     * @param  array<int, string>  $fields
     * @return array<int, array<string, mixed>>
     */
    private function localizedItems(?array $items, array $fields, string $locale): array
    {
        return collect($items ?? [])
            ->filter(fn (mixed $item): bool => is_array($item))
            ->map(function (array $item) use ($fields, $locale): array {
                foreach ($fields as $field) {
                    $fallback = trim((string) ($item[$field] ?? ''));
                    $localized = trim((string) data_get(
                        $item,
                        "translations.{$locale}.{$field}",
                        '',
                    ));
                    $item[$field] = $localized !== '' ? $localized : $fallback;
                }

                unset($item['translations']);

                return $item;
            })
            ->filter(function (array $item) use ($fields): bool {
                return collect($fields)
                    ->contains(fn (string $field): bool => filled($item[$field] ?? null));
            })
            ->values()
            ->all();
    }

    private function clampMetaDescription(?string $value, int $maxLength = 160): ?string
    {
        if ($value === null) {
            return null;
        }

        $cleaned = trim((string) preg_replace('/\s+/u', ' ', strip_tags($value)));
        if ($cleaned === '' || mb_strlen($cleaned, 'UTF-8') <= $maxLength) {
            return $cleaned;
        }

        $slice = mb_substr($cleaned, 0, $maxLength - 1, 'UTF-8');
        $sentenceOffsets = array_filter(
            [
                mb_strrpos($slice, '. ', 0, 'UTF-8'),
                mb_strrpos($slice, '! ', 0, 'UTF-8'),
                mb_strrpos($slice, '? ', 0, 'UTF-8'),
            ],
            static fn (int|false $offset): bool => $offset !== false,
        );
        $lastSentence = $sentenceOffsets !== [] ? max($sentenceOffsets) : -1;

        if ($lastSentence >= 90) {
            return trim(mb_substr($slice, 0, $lastSentence + 1, 'UTF-8'));
        }

        $lastSpace = mb_strrpos($slice, ' ', 0, 'UTF-8');
        $trimmed = ($lastSpace !== false && $lastSpace >= 80)
            ? mb_substr($slice, 0, $lastSpace, 'UTF-8')
            : $slice;
        $trimmed = trim((string) preg_replace('/[,;:\-—–]+$/u', '', $trimmed));

        return $trimmed.'…';
    }
}
