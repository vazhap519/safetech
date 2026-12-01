<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->fixProjectContentIssues();
        $this->fixBusinessItSupportOverview();
    }

    public function down(): void
    {
        // Intentionally left empty to avoid reverting CMS content corrections.
    }

    private function fixProjectContentIssues(): void
    {
        if (! Schema::hasTable('projects')) {
            return;
        }

        $projects = DB::table('projects')->get();

        foreach ($projects as $project) {
            $updates = [];

            foreach (['technology', 'description'] as $column) {
                if (! isset($project->{$column}) || ! is_string($project->{$column})) {
                    continue;
                }

                $replaced = $this->replaceRussianNetworkLabel($project->{$column});
                if ($replaced !== $project->{$column}) {
                    $updates[$column] = $replaced;
                }
            }

            foreach (['specs', 'meta', 'scope'] as $jsonColumn) {
                if (! isset($project->{$jsonColumn})) {
                    continue;
                }

                $decoded = json_decode((string) $project->{$jsonColumn}, true);
                if (! is_array($decoded)) {
                    continue;
                }

                $updated = $this->replaceRussianNetworkLabelInItems($decoded);
                if ($updated !== $decoded) {
                    $updates[$jsonColumn] = json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            $translations = json_decode((string) ($project->translations ?? '{}'), true);
            $translationsChanged = false;
            if (is_array($translations)) {
                $updatedTranslations = $this->replaceRussianNetworkLabelInGeorgianTranslations($translations);
                if ($updatedTranslations !== $translations) {
                    $translations = $updatedTranslations;
                    $translationsChanged = true;
                }
            }

            $title = (string) ($project->title ?? '');
            $name = (string) ($project->name ?? '');
            $combined = mb_strtolower($title.' '.$name);

            if (
                str_contains($combined, 'ხაშურ')
                && str_contains($combined, 'კომპიუტერ')
                && (str_contains($combined, 'მტვ') || str_contains($combined, 'გაწმენდ') || str_contains($combined, 'წმენდ'))
            ) {
                $correctedTitle = 'კომპიუტერის გაწმენდა მტვრისგან ხაშურში';

                if ($title !== '' && $title !== $correctedTitle) {
                    $updates['title'] = $correctedTitle;
                }

                if ($name !== '' && $name !== $correctedTitle) {
                    $updates['name'] = $correctedTitle;
                }

                if (is_array($translations)) {
                    if (isset($translations['fields']['title']['ka'])) {
                        $translations['fields']['title']['ka'] = $correctedTitle;
                        $translationsChanged = true;
                    }
                    if (isset($translations['fields']['name']['ka'])) {
                        $translations['fields']['name']['ka'] = $correctedTitle;
                        $translationsChanged = true;
                    }
                }
            }

            if ($translationsChanged) {
                $updates['translations'] = json_encode($translations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            if ($updates !== []) {
                $updates['updated_at'] = now();
                DB::table('projects')->where('id', $project->id)->update($updates);
            }
        }
    }

    private function fixBusinessItSupportOverview(): void
    {
        if (! Schema::hasTable('services')) {
            return;
        }

        $service = DB::table('services')->where('slug', 'business-it-support')->first();
        if (! $service) {
            return;
        }

        $overview = [
            'title' => 'რა შედის ბიზნეს IT მომსახურებაში',
            'paragraphs' => [
                'კომპიუტერების, ლეპტოპების და Windows სისტემების მხარდაჭერა, ოპტიმიზაცია და პროფილაქტიკა.',
                'საოფისე ქსელის (LAN/Wi-Fi), როუტერების, სვიჩებისა და VPN კავშირების ადმინისტრირება.',
                'Microsoft 365, კორპორატიული ელფოსტისა და მომხმარებელთა წვდომის უფლებების მართვა.',
                'სერვერების, NAS საცავების და ავტომატური სარეზერვო ასლების (Backup) მუდმივი კონტროლი.',
                'ქსელური პრინტერების, სკანერებისა და POS სალარო სისტემების ინტეგრაცია და გამართვა.',
                'ოპერატიული დისტანციური დახმარება (Helpdesk) და საჭიროების შემთხვევაში ადგილზე ვიზიტი.',
            ],
            'stats' => [],
        ];

        DB::table('services')
            ->where('id', $service->id)
            ->update([
                'overview' => json_encode($overview, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);

        if (! Schema::hasTable('site_settings')) {
            return;
        }

        $setting = DB::table('site_settings')->where('key', 'translations')->first();
        if (! $setting) {
            return;
        }

        $value = json_decode((string) $setting->value, true);
        if (! is_array($value) || ! isset($value['entries']) || ! is_array($value['entries'])) {
            return;
        }

        $replacements = [
            'service.business-it-support.overview.title' => [
                'ka' => 'რა შედის ბიზნეს IT მომსახურებაში',
                'en' => 'What Is Included in Business IT Support',
                'ru' => 'Что входит в IT-обслуживание бизнеса',
            ],
            'service.business-it-support.overview.paragraph.0' => [
                'ka' => 'კომპიუტერების, ლეპტოპების და Windows სისტემების მხარდაჭერა, ოპტიმიზაცია და პროფილაქტიკა.',
                'en' => 'Workstation, laptop, and Windows maintenance, troubleshooting, and preventive care.',
                'ru' => 'Обслуживание и профилактика компьютеров, ноутбуков и систем Windows.',
            ],
            'service.business-it-support.overview.paragraph.1' => [
                'ka' => 'საოფისე ქსელის (LAN/Wi-Fi), როუტერების, სვიჩებისა და VPN კავშირების ადმინისტრირება.',
                'en' => 'Office LAN/Wi-Fi network, router, switch, and secure VPN administration.',
                'ru' => 'Администрирование офисной сети LAN/Wi-Fi, роутеров, коммутаторов и VPN.',
            ],
            'service.business-it-support.overview.paragraph.2' => [
                'ka' => 'Microsoft 365, კორპორატიული ელფოსტისა და მომხმარებელთა წვდომის უფლებების მართვა.',
                'en' => 'Microsoft 365, corporate email, and user access permissions management.',
                'ru' => 'Управление Microsoft 365, корпоративной почтой и правами доступа пользователей.',
            ],
            'service.business-it-support.overview.paragraph.3' => [
                'ka' => 'სერვერების, NAS საცავების და ავტომატური სარეზერვო ასლების (Backup) მუდმივი კონტროლი.',
                'en' => 'Server, NAS storage, and automated backup monitoring and verification.',
                'ru' => 'Контроль серверов, NAS-хранилищ и автоматического резервного копирования.',
            ],
            'service.business-it-support.overview.paragraph.4' => [
                'ka' => 'ქსელური პრინტერების, სკანერებისა და POS სალარო სისტემების ინტეგრაცია და გამართვა.',
                'en' => 'Network printer, scanner, and POS retail workstation setup and support.',
                'ru' => 'Настройка и поддержка сетевых принтеров, сканеров и POS-систем.',
            ],
            'service.business-it-support.overview.paragraph.5' => [
                'ka' => 'ოპერატიული დისტანციური დახმარება (Helpdesk) და საჭიროების შემთხვევაში ადგილზე ვიზიტი.',
                'en' => 'Fast remote helpdesk support combined with scheduled or urgent on-site visits.',
                'ru' => 'Оперативная удаленная поддержка (Helpdesk) и выезд специалиста на объект.',
            ],
        ];

        $existingKeys = [];
        foreach ($value['entries'] as &$entry) {
            if (! is_array($entry) || ! isset($entry['key'])) {
                continue;
            }

            $key = (string) $entry['key'];
            if (isset($replacements[$key])) {
                $entry['ka'] = $replacements[$key]['ka'];
                $entry['en'] = $replacements[$key]['en'];
                $entry['ru'] = $replacements[$key]['ru'];
                $existingKeys[$key] = true;
            }
        }
        unset($entry);

        foreach ($replacements as $key => $texts) {
            if (! isset($existingKeys[$key])) {
                $value['entries'][] = [
                    'key' => $key,
                    'ka' => $texts['ka'],
                    'en' => $texts['en'],
                    'ru' => $texts['ru'],
                ];
            }
        }

        DB::table('site_settings')
            ->where('id', $setting->id)
            ->update([
                'value' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);
    }

    private function replaceRussianNetworkLabel(string $text): string
    {
        return str_replace(
            ['Сетевая технология', 'сетевая технология'],
            ['ქსელური ტექნოლოგია', 'ქსელური ტექნოლოგია'],
            $text,
        );
    }

    /** @param array<int|string, mixed> $items */
    private function replaceRussianNetworkLabelInItems(array $items): array
    {
        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            foreach (['label', 'value'] as $field) {
                if (isset($item[$field]) && is_string($item[$field])) {
                    $items[$index][$field] = $this->replaceRussianNetworkLabel($item[$field]);
                }
            }

            if (isset($item['translations']['ka']) && is_array($item['translations']['ka'])) {
                foreach (['label', 'value'] as $field) {
                    if (isset($item['translations']['ka'][$field]) && is_string($item['translations']['ka'][$field])) {
                        $items[$index]['translations']['ka'][$field] = $this->replaceRussianNetworkLabel(
                            $item['translations']['ka'][$field],
                        );
                    }
                }
            }
        }

        return $items;
    }

    /** @param array<string, mixed> $translations */
    private function replaceRussianNetworkLabelInGeorgianTranslations(array $translations): array
    {
        if (isset($translations['fields']) && is_array($translations['fields'])) {
            foreach ($translations['fields'] as $field => $locales) {
                if (is_array($locales) && isset($locales['ka']) && is_string($locales['ka'])) {
                    $translations['fields'][$field]['ka'] = $this->replaceRussianNetworkLabel($locales['ka']);
                }
            }
        }

        if (isset($translations['ka']) && is_array($translations['ka'])) {
            foreach ($translations['ka'] as $key => $val) {
                if (is_string($val)) {
                    $translations['ka'][$key] = $this->replaceRussianNetworkLabel($val);
                }
            }
        }

        return $translations;
    }
};
