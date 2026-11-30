@props(['product', 'group' => 'product-cards', 'photo' => null])
@php
    $detailsUrl = route('product', ['locale' => app()->getLocale(), 'product' => $product]);
    $specs = collect($product->publicSpecifications())->filter(fn (array $spec) => mb_strlen($spec['value']) <= 42)->take(2);
    $imageUrl = $photo['url'] ?? $product->imageUrl();
    $imageAlt = $photo['alt'] ?? $product->imageAlt();
    $imageFit = $photo['fit'] ?? $product->image_fit;
    $caption = $photo ? $photo['caption'] : $product->imageCaption();
@endphp
<article class="product-card">
    <div @class(['card-photo', 'card-photo--contain' => $imageFit === 'contain'])>
        @if($imageUrl)
            <x-photo-link :src="$imageUrl" :alt="$imageAlt.($caption ? ' - '.$caption : '')" :group="$group" class="card-image-link" data-photo-details="{{ $detailsUrl }}" />
        @else
            <div class="photo-placeholder" aria-hidden="true"><x-business-brand /></div>
        @endif
        @if($product->is_popular)<span class="popular-badge">{{ __('merchandising.popular') }}</span>@endif
        @if($product->brand)<span class="card-brand-name">{{ $product->brand }}</span>@endif
    </div>
    <div class="card-copy">
        <div class="card-overline"><span class="card-category">{{ __($product->category) }}</span></div>
        <a class="product-detail-link" href="{{ $detailsUrl }}" title="{{ $product->text('title') }}">
            <h3>{{ $product->text('title') }}</h3>
        </a>
        @if($specs->isNotEmpty())<ul class="card-specs">@foreach($specs as $spec)<li title="{{ __($spec['label']) }}">{{ str_starts_with($spec['value'], '@') ? __(substr($spec['value'], 1)) : $spec['value'] }}</li>@endforeach</ul>@endif
        <div class="card-bottom">
            <a class="card-details" href="{{ $detailsUrl }}">{{ __('viewDetails') }} <span aria-hidden="true">&#8594;</span></a>
            <a class="card-enquire" href="{{ route('contact', ['locale' => app()->getLocale(), 'product' => $product->slug]) }}" aria-label="{{ __('merchandising.quoteFor', ['product' => $product->text('title')]) }}">{{ __('merchandising.getQuote') }}</a>
        </div>
    </div>
</article>
