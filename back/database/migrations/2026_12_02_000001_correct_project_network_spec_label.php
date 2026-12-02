<?php

use App\Models\Project;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceLabel('Сетевая технология', 'ქსელის ტექნოლოგია');

        $cover = Project::query()->where('slug', 'kompiuteris-gatsmenda-mtvrisgan-khashurshi')
            ->first()?->getFirstMedia('cover');
        if ($cover?->file_name === '01M4FHC2N24DCGRNH6PYWRSK4J.png') {
            $cover->setCustomProperty('preserve_original_crop', true)->save();
        }
    }

    public function down(): void
    {
        $this->replaceLabel('ქსელის ტექნოლოგია', 'Сетевая технология');

        $cover = Project::query()->where('slug', 'kompiuteris-gatsmenda-mtvrisgan-khashurshi')
            ->first()?->getFirstMedia('cover');
        if ($cover?->file_name === '01M4FHC2N24DCGRNH6PYWRSK4J.png') {
            $cover->forgetCustomProperty('preserve_original_crop')->save();
        }
    }

    private function replaceLabel(string $before, string $after): void
    {
        $project = Project::query()->where('slug', 'kerdzo-sakhlis-susti-denebis-infrastruqtura')->first();

        if (! $project) {
            return;
        }

        $specs = $project->specs ?? [];
        foreach ($specs as &$spec) {
            if (($spec['label'] ?? null) === $before && ($spec['value'] ?? null) === 'Ethernet') {
                $spec['label'] = $after;
            }
        }
        unset($spec);

        if ($specs !== $project->specs) {
            $project->forceFill(['specs' => $specs])->saveQuietly();
        }
    }
};
