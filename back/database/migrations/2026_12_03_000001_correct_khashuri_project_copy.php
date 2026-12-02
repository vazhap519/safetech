<?php

use App\Models\Project;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $project = Project::query()->where('slug', 'kompiuteris-gatsmenda-mtvrisgan-khashurshi')->first();

        if (! $project) {
            return;
        }

        $fields = $project->only([
            'title', 'name', 'excerpt', 'description', 'content', 'seo_description',
            'image_alt', 'translations', 'seo', 'meta', 'scope', 'specs', 'gallery',
            'challenges', 'solutions', 'process', 'results',
        ]);

        $project->fill($this->correctCopy($fields));
        if ($project->isDirty()) {
            $project->saveQuietly();
        }
    }

    public function down(): void
    {
        // The previous misspellings cannot be recovered from corrected text.
    }

    private function correctCopy(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->correctCopy(...), $value);
        }

        return is_string($value) ? strtr($value, [
            'განმენდა' => 'გაწმენდა',
            'განმინდა' => 'გაწმინდა',
        ]) : $value;
    }
};
