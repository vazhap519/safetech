<?php

namespace App\Filament\Support;

use Closure;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class CmsMediaUploadField extends SpatieMediaLibraryFileUpload
{
    public function getValidationRules(): array
    {
        $message = app()->getLocale() === 'ka'
            ? 'დროებითი ფოტო აღარ არის ხელმისაწვდომი. ამ ველიდან მოხსენით მხოლოდ ახალი, პრობლემური ატვირთვა და ხელახლა დაამატეთ ფოტო.'
            : 'A temporary photo is no longer available. Remove only the failed new upload and upload the photo again.';

        $rules = array_map(
            static function (mixed $rule) use ($message): mixed {
                if (! $rule instanceof Closure) {
                    return $rule;
                }

                return static function (string $attribute, mixed $value, Closure $fail) use ($rule, $message): void {
                    try {
                        $rule($attribute, $value, $fail);
                    } catch (UnableToRetrieveMetadata|UnableToCheckFileExistence|UnableToReadFile) {
                        $fail($message);
                    }
                };
            },
            parent::getValidationRules(),
        );

        return [
            'bail',
            // Validate pending uploads before Filament reads MIME and file size.
            // Persisted media UUIDs must remain untouched.
            static function (string $attribute, mixed $value, Closure $fail) use ($message): void {
                if (! is_array($value)) {
                    return;
                }

                foreach ($value as $file) {
                    if (! $file instanceof TemporaryUploadedFile) {
                        continue;
                    }

                    if (! self::isReadableTemporaryUpload($file)) {
                        $fail($message);

                        return;
                    }
                }
            },
            ...$rules,
        ];
    }

    private static function isReadableTemporaryUpload(TemporaryUploadedFile $file): bool
    {
        try {
            if (! $file->exists() || $file->getSize() <= 0) {
                return false;
            }

            $stream = $file->readStream();

            if (! is_resource($stream)) {
                return false;
            }

            try {
                $firstByte = fread($stream, 1);

                return $firstByte !== false && $firstByte !== '';
            } finally {
                fclose($stream);
            }
        } catch (UnableToRetrieveMetadata|UnableToCheckFileExistence|UnableToReadFile) {
            return false;
        }
    }
}
