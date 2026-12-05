<?php

namespace App\Support\Outreach;

use App\Models\B2bLead;
use RuntimeException;

final class B2bLeadCsvImporter
{
    /**
     * @return array{imported: int, skipped_duplicates: int, invalid: int}
     */
    public function importFromPath(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('CSV ფაილის წაკითხვა ვერ მოხერხდა.');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('CSV ფაილის გახსნა ვერ მოხერხდა.');
        }

        $imported = 0;
        $skippedDuplicates = 0;
        $invalid = 0;

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                return ['imported' => 0, 'skipped_duplicates' => 0, 'invalid' => 0];
            }

            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
            $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

            rewind($handle);
            $headerRow = fgetcsv($handle, 0, $delimiter);
            if (! is_array($headerRow)) {
                return ['imported' => 0, 'skipped_duplicates' => 0, 'invalid' => 0];
            }

            $headerRow[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($headerRow[0] ?? '')) ?? '';

            $columnMap = $this->resolveHeaderMap($headerRow);
            $hasHeader = $columnMap !== null;

            if (! $hasHeader) {
                $columnMap = ['company_name' => 0, 'email' => 1, 'category' => 2];
                rewind($handle);
            }

            $existingEmails = B2bLead::query()
                ->pluck('email')
                ->map(fn (string $email): string => mb_strtolower(trim($email)))
                ->flip()
                ->all();

            $rowNumber = 0;
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                $rowNumber++;

                if ($rowNumber === 1 && ! $hasHeader && isset($row[0])) {
                    $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]) ?? '';
                }

                if ($this->isEmptyRow($row)) {
                    continue;
                }

                $companyName = trim((string) ($row[$columnMap['company_name']] ?? ''));
                $email = mb_strtolower(trim((string) ($row[$columnMap['email']] ?? '')));
                $categoryIndex = $columnMap['category'] ?? null;
                $category = $categoryIndex !== null ? trim((string) ($row[$categoryIndex] ?? '')) : '';
                $source = trim((string) ($row[$columnMap['source_url'] ?? -1] ?? ''));
                $subject = trim((string) ($row[$columnMap['draft_subject'] ?? -1] ?? ''));
                $body = trim((string) ($row[$columnMap['draft_body'] ?? -1] ?? ''));

                if ($companyName === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false
                    || ($subject === '') !== ($body === '')
                    || mb_strlen($subject) > 255 || mb_strlen($body) > 12000
                    || ($source !== '' && (mb_strlen($source) > 2048 || ! preg_match('~^https?://~i', $source)
                        || filter_var($source, FILTER_VALIDATE_URL) === false))) {
                    $invalid++;

                    continue;
                }

                if (isset($existingEmails[$email])) {
                    $skippedDuplicates++;

                    continue;
                }

                B2bLead::query()->create([
                    'company_name' => mb_substr($companyName, 0, 255),
                    'email' => mb_substr($email, 0, 255),
                    'category' => $category !== '' ? mb_substr($category, 0, 255) : null,
                    'source_url' => $source !== '' ? $source : null,
                    'draft_subject' => $subject !== '' ? $subject : null,
                    'draft_body' => $body !== '' ? $body : null,
                    'step' => 0,
                    'status' => B2bLead::STATUS_DRAFT,
                ]);

                $existingEmails[$email] = true;
                $imported++;
            }
        } finally {
            fclose($handle);
        }

        return [
            'imported' => $imported,
            'skipped_duplicates' => $skippedDuplicates,
            'invalid' => $invalid,
        ];
    }

    /**
     * @param  array<int, string|null>  $headerRow
     * @return array<string, int|null>|null
     */
    private function resolveHeaderMap(array $headerRow): ?array
    {
        $normalized = array_map(
            fn (?string $cell): string => mb_strtolower(trim((string) $cell)),
            $headerRow,
        );

        $companyIndex = $this->findColumn($normalized, ['company_name', 'company', 'name', 'კომპანია', 'კომპანიის დასახელება']);
        $emailIndex = $this->findColumn($normalized, ['email', 'e-mail', 'mail', 'ელფოსტა', 'ელ-ფოსტა']);
        $categoryIndex = $this->findColumn($normalized, ['category', 'industry', 'sector', 'სფერო', 'კატეგორია']);

        if ($companyIndex === null || $emailIndex === null) {
            return null;
        }

        return [
            'company_name' => $companyIndex,
            'email' => $emailIndex,
            'category' => $categoryIndex,
            'source_url' => $this->findColumn($normalized, ['source_url']),
            'draft_subject' => $this->findColumn($normalized, ['draft_subject']),
            'draft_body' => $this->findColumn($normalized, ['draft_body']),
        ];
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, string>  $aliases
     */
    private function findColumn(array $headers, array $aliases): ?int
    {
        foreach ($headers as $index => $header) {
            if (in_array($header, $aliases, true)) {
                return $index;
            }
        }

        return null;
    }

    /** @param  array<int, string|null>  $row */
    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
