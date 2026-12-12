<?php

namespace App\Support\Outreach;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class B2bOutreachTemplateStore
{
    public const SETTING_KEY = 'b2b_outreach';

    /**
     * @return array<int, string>
     */
    public static function stepLabels(): array
    {
        return [
            0 => 'ეტაპი 0 — პირველი წერილი (დაუყოვნებლივ)',
            1 => 'ეტაპი 1 — Follow-up #1 (+2 დღე)',
            2 => 'ეტაპი 2 — Follow-up #2 (+3 დღე)',
            3 => 'ეტაპი 3 — Follow-up #3 (+4 დღე → Completed)',
        ];
    }

    /**
     * @return array<int, array{subject: string, body: string}>
     */
    public static function defaults(): array
    {
        return [
            0 => [
                'subject' => 'უსაფრთხოების და IT ინფრასტრუქტურა — {{company_name}}',
                'body' => <<<'TEXT'
გამარჯობა, {{company_name}}-ის გუნდო,

გწერთ კომპანია SafeTech-დან (safetech.ge). ვეხმარებით ბიზნესებს ვიდეოსამეთვალყურეო კამერების, ქსელისა და Wi-Fi ინფრასტრუქტურის, დაშვების კონტროლისა და IT მხარდაჭერის გამართვაში.

თუ უახლოეს პერიოდში გეგმავთ სისტემების განახლებას, გაფართოებას ან ტექნიკურ შემოწმებას, სიამოვნებით მოვამზადებთ თქვენს ობიექტზე მორგებულ წინასწარ გათვლას.

თუ საინტერესოა, უბრალოდ მიპასუხეთ ამ წერილზე და შევათანხმოთ მოკლე საუბარი.

პატივისცემით,
SafeTech Georgia
https://safetech.ge
info@safetech.ge
TEXT,
            ],
            1 => [
                'subject' => 'Re: უსაფრთხოების და IT ინფრასტრუქტურა — {{company_name}}',
                'body' => <<<'TEXT'
გამარჯობა,

რამდენიმე დღის წინ მოგწერეთ {{company_name}}-ის უსაფრთხოებისა და IT ინფრასტრუქტურის თემაზე და მოკლედ გიბრუნდებით, ხომ არ დაგეკარგათ წერილი.

სურვილის შემთხვევაში შეგვიძლია უსასყიდლოდ შევაფასოთ არსებული კამერების, ქსელის ან დაშვების სისტემის მდგომარეობა და მოგაწოდოთ კონკრეტული რეკომენდაციები.

მომწერეთ მოსახერხებელი დრო ან ტელეფონის ნომერი.

პატივისცემით,
SafeTech Georgia
https://safetech.ge
info@safetech.ge
TEXT,
            ],
            2 => [
                'subject' => 'მოკლე კითხვა — {{company_name}}',
                'body' => <<<'TEXT'
გამარჯობა,

მესმის, რომ {{company_name}}-ში დატვირთული გრაფიკი გაქვთ. მხოლოდ ერთი მოკლე კითხვა მაქვს:

ახლა თუ არ გჭირდებათ კამერების, ქსელის ან IT მხარდაჭერის განახლება, ვისთან ჯობს კონტაქტის დატოვება სამომავლო საჭიროებისთვის?

მადლობა წინასწარ პასუხისთვის.

პატივისცემით,
SafeTech Georgia
https://safetech.ge
info@safetech.ge
TEXT,
            ],
            3 => [
                'subject' => 'ბოლო შეხსენება — {{company_name}}',
                'body' => <<<'TEXT'
გამარჯობა,

ბოლოჯერ გწერთ, რომ ზედმეტად არ შეგაწუხოთ. თუ ამ ეტაპზე {{company_name}}-ში IT ან უსაფრთხოების სისტემების განახლება აქტუალური არ არის, ეს წერილი შეგიძლიათ უბრალოდ უგულებელყოთ.

სამომავლოდ, როცა კამერების, ქსელის, დომოფონის, შლაგბაუმის ან IT მხარდაჭერის საკითხი დადგება, ნებისმიერ დროს შეგიძლიათ მოგვწეროთ info@safetech.ge-ზე ან ეწვიოთ safetech.ge-ს.

წარმატებულ კვირას გისურვებთ!

პატივისცემით,
SafeTech Georgia
https://safetech.ge
info@safetech.ge
TEXT,
            ],
        ];
    }

    /**
     * Returns custom subject & body ONLY when an explicit non-default override is saved.
     * Returns null when the step uses the built-in plain-text Blade template.
     *
     * @return array{subject: string, body: string}|null
     */
    public function customForStep(int $step): ?array
    {
        $normalizedStep = max(0, min(3, $step));
        $defaults = self::defaults()[$normalizedStep];
        $stored = $this->readStoredSteps()["step_{$normalizedStep}"] ?? null;

        if (! is_array($stored)) {
            return null;
        }

        $subject = self::normalizeLine((string) ($stored['subject'] ?? ''));
        $body = self::normalizeBody((string) ($stored['body'] ?? ''));

        if ($subject === '' && $body === '') {
            return null;
        }

        $effectiveSubject = $subject !== '' ? $subject : $defaults['subject'];
        $effectiveBody = $body !== '' ? $body : $defaults['body'];

        if (
            $effectiveSubject === self::normalizeLine($defaults['subject'])
            && $effectiveBody === self::normalizeBody($defaults['body'])
        ) {
            return null;
        }

        return [
            'subject' => $effectiveSubject,
            'body' => $effectiveBody,
        ];
    }

    /**
     * Returns all 4 steps merged (custom override or built-in default) for editing in Filament.
     *
     * @return array<int, array{subject: string, body: string}>
     */
    public function allForEditor(): array
    {
        $defaults = self::defaults();
        $result = [];

        foreach (range(0, 3) as $step) {
            $result[$step] = $this->customForStep($step) ?? $defaults[$step];
        }

        return $result;
    }

    /**
     * @return array<int, bool>
     */
    public function customStatusMap(): array
    {
        $map = [];

        foreach (range(0, 3) as $step) {
            $map[$step] = $this->customForStep($step) !== null;
        }

        return $map;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $steps
     */
    public function saveAll(array $steps): void
    {
        $defaults = self::defaults();
        $storedSteps = [];

        foreach (range(0, 3) as $step) {
            $input = $steps[$step] ?? $steps[(string) $step] ?? $steps["step_{$step}"] ?? [];
            if (! is_array($input)) {
                continue;
            }

            $defaultSubject = self::normalizeLine($defaults[$step]['subject']);
            $defaultBody = self::normalizeBody($defaults[$step]['body']);

            $subject = self::normalizeLine((string) ($input['subject'] ?? ''));
            $body = self::normalizeBody((string) ($input['body'] ?? ''));

            if ($subject === '' && $body === '') {
                continue;
            }

            $effectiveSubject = $subject !== '' ? $subject : $defaultSubject;
            $effectiveBody = $body !== '' ? $body : $defaultBody;

            if ($effectiveSubject === $defaultSubject && $effectiveBody === $defaultBody) {
                continue;
            }

            $storedSteps["step_{$step}"] = [
                'subject' => $effectiveSubject,
                'body' => $effectiveBody,
            ];
        }

        if ($storedSteps === []) {
            $this->resetAll();

            return;
        }

        SiteSetting::query()->updateOrCreate(
            ['key' => self::SETTING_KEY],
            [
                'value' => [
                    'steps' => $storedSteps,
                ],
                'is_public' => false,
            ],
        );
    }

    public function resetAll(): void
    {
        SiteSetting::query()
            ->where('key', self::SETTING_KEY)
            ->delete();
    }

    public static function interpolate(string $template, string $companyName, ?string $category = null): string
    {
        $cleanCompany = self::normalizeLine($companyName);
        $cleanCategory = $category !== null ? self::normalizeLine($category) : '';

        return strtr(self::normalizeBody($template), [
            '{{company_name}}' => $cleanCompany,
            '{{ company_name }}' => $cleanCompany,
            '{{category}}' => $cleanCategory,
            '{{ category }}' => $cleanCategory,
        ]);
    }

    public static function normalizeLine(string $value): string
    {
        $normalized = preg_replace('/[\r\n\t]+/u', ' ', trim($value));

        return trim((string) ($normalized ?? ''));
    }

    public static function normalizeBody(string $value): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $value);

        return trim($normalized);
    }

    /**
     * @return array<string, mixed>
     */
    private function readStoredSteps(): array
    {
        try {
            if (! Schema::hasTable('site_settings')) {
                return [];
            }

            $value = SiteSetting::query()
                ->where('key', self::SETTING_KEY)
                ->value('value');

            if (! is_array($value)) {
                return [];
            }

            $steps = $value['steps'] ?? [];

            return is_array($steps) ? $steps : [];
        } catch (Throwable) {
            return [];
        }
    }
}
