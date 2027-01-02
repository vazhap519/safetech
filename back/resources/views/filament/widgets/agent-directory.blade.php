<x-filament-widgets::widget>
    <x-filament::section heading="CMS აგენტების მართვა · {{ count($roles) }} როლი" collapsible>
        <x-slot name="afterHeader">
            <x-filament::link :href="\App\Filament\Pages\AgentReviewPage::getUrl()">ყველა ანგარიში</x-filament::link>
        </x-slot>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,16rem),1fr));gap:1rem">
            @foreach ($roles as $role)
                <div>
                    <x-filament::link :href="\App\Filament\Pages\AgentReviewPage::getUrl(['agent' => $role])">
                        {{ \App\Application\Ai\AgentDesk::LABELS[$role] }}
                    </x-filament::link>
                    <p class="text-sm">დასამტკიცებელი {{ $counts[$role]->pending ?? 0 }} · შეცდომები (24 სთ) {{ $counts[$role]->failures ?? 0 }}</p>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
