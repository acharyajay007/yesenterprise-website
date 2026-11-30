<x-filament-widgets::widget>
    <div class="workspace-welcome">
        <div><span class="workspace-eyebrow">YES ENTERPRISE / CONTENT WORKSPACE</span><h2>Build a better catalogue. Keep your website current.</h2><p>Start with a product or page. Review your publishing queue before going live.</p></div>
        <div class="workspace-primary-actions">
            <x-filament::button :href="\App\Filament\Resources\Products\ProductResource::getUrl('create')" tag="a" icon="heroicon-o-plus">Add product</x-filament::button>
            <x-filament::button :href="\App\Filament\Resources\Pages\PageResource::getUrl('create')" tag="a" color="gray" icon="heroicon-o-document-plus">Add page</x-filament::button>
            <a href="{{ route('home', ['locale' => 'en']) }}" target="_blank" rel="noopener">View website &rarr;</a>
        </div>
    </div>
    <div class="workspace-dashboard-grid">
    <x-filament::section class="workspace-section" heading="Manage your workspace" description="Dedicated tools, organized around your work.">
        <nav class="workspace-shortcuts" aria-label="Website management shortcuts">
            @foreach($this->shortcuts() as $shortcut)
                <a class="workspace-shortcut" href="{{ $shortcut['url'] }}">
                    <span class="workspace-shortcut-icon"><x-filament::icon :icon="$shortcut['icon']" /></span>
                    <span class="workspace-shortcut-title">{{ $shortcut['title'] }}</span>
                    <span class="workspace-shortcut-description">{{ $shortcut['description'] }}</span>
                </a>
            @endforeach
        </nav>
    </x-filament::section>
    <div class="workspace-dashboard-side">
        <x-filament::section heading="Publishing queue" description="Items that need your attention.">
            <div class="workspace-queue">
                @foreach($this->reviewQueue() as $item)
                    <a href="{{ $item['url'] }}"><span><strong>{{ $item['title'] }}</strong><small>{{ $item['description'] }}</small></span><b>{{ $item['count'] }}</b></a>
                @endforeach
            </div>
            <p class="workspace-indexing-note">{{ config('website.indexable') && \App\Models\SeoSetting::firstOrFail()->allow_indexing ? 'Search indexing is enabled. Review SEO before publishing.' : 'Preview mode: search indexing is disabled.' }}</p>
        </x-filament::section>
        <x-filament::section heading="Recently updated" description="Continue where you left off.">
            <div class="workspace-recent">
                @foreach($this->recentContent() as $item)
                    <a href="{{ $item['url'] }}"><span><small>{{ $item['type'] }} / {{ $item['published'] ? 'Published' : 'Draft' }}</small><strong>{{ $item['title'] }}</strong></span><time datetime="{{ $item['updated_at']->toIso8601String() }}">{{ $item['updated_at']->format('d M') }}</time></a>
                @endforeach
            </div>
        </x-filament::section>
    </div>
    </div>
</x-filament-widgets::widget>
