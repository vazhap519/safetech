<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FailedJob extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function getTable(): string
    {
        return (string) config('queue.failed.table', 'failed_jobs');
    }

    public function getConnectionName(): ?string
    {
        return config('queue.failed.database') ?: parent::getConnectionName();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'failed_at' => 'datetime',
        ];
    }

    public function jobDisplayName(): string
    {
        $decoded = json_decode((string) $this->payload, true);

        if (is_array($decoded)) {
            $candidates = [
                $decoded['displayName'] ?? null,
                $decoded['data']['commandName'] ?? null,
                $decoded['job'] ?? null,
            ];

            foreach ($candidates as $candidate) {
                if (is_string($candidate) && trim($candidate) !== '') {
                    return class_basename(trim($candidate));
                }
            }
        }

        return 'უცნობი ჯობი';
    }

    public function exceptionHeadline(): string
    {
        $exception = trim((string) $this->exception);

        if ($exception === '') {
            return '—';
        }

        $lines = preg_split('/\R/', $exception) ?: [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        return '—';
    }
}
