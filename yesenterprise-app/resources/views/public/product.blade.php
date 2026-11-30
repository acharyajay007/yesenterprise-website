@extends('layouts.public', ['title' => $product->text('title'), 'description' => $product->text('seo_description')])
@section('content')
<div class="wrap product-page">
    <nav class="product-breadcrumb" aria-label="{{ __('navigation') }}"><a href="{{ route('home', ['locale' => $locale]) }}">{{ __('home') }}</a><span aria-hidden="true">/</span><a href="{{ route('category', ['locale' => $locale, 'category' => $product->category]) }}">{{ __($product->category) }}</a><span aria-hidden="true">/</span><span>{{ $product->text('title') }}</span></nav>
    <div class="detail-layout">
        <div class="detail-visual">
            @if($images)
                <x-photo-link :src="$images[0]['url']" :alt="$images[0]['alt']" :group="'product-'.$product->slug" class="product-lead-photo" loading="eager" priority="high" />
                @if($caption = $product->imageCaption())<p class="product-photo-caption">{{ $caption }}</p>@endif
                @if(count($images) > 1)
                    <div class="product-thumbnails" aria-label="{{ __('photos.title') }}">@foreach($images as $image)
                        <x-photo-link :src="$image['url']" :alt="$image['alt']" :group="'product-'.$product->slug" :aria-label="__('photos.thumbnail', ['number' => $loop->iteration])" />
                    @endforeach</div>
                @endif
            @else
                <div class="photo-placeholder" aria-hidden="true"><x-business-brand /></div>
            @endif
        </div>
        <div class="detail-copy">
            <div class="product-meta"><a class="eyebrow" href="{{ route('category', ['locale' => $locale, 'category' => $product->category]) }}">{{ __($product->category) }}</a>@if($product->is_popular)<span class="popular-badge">{{ __('merchandising.popular') }}</span>@endif</div>
            <h1>{{ $product->text('title') }}</h1>
            @if($product->brand)<p class="product-brand">{{ __('brand') }} <strong>{{ $product->brand }}</strong></p>@endif
            <p class="product-description">{{ $product->text('description') }}</p>
            <form class="product-enquiry" action="{{ route('contact', ['locale' => $locale]) }}"><input type="hidden" name="product" value="{{ $product->slug }}">
                @if($product->variantChoices())<label for="variant">{{ __('finish') }}</label><select id="variant" name="variant">@foreach($product->variantChoices() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>@endif
                <button class="button">{{ __('enquiryProduct') }} &#8594;</button>
            </form>
            @foreach($product->catalogueVariants->where('published', true) as $variant)
                <section class="variant-details"><h2>{{ $variant->label() }}</h2><p>SKU: {{ $variant->sku }}</p>
                    @if($variant->image_path && (!config('website.indexable') || $variant->media_approved))
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('media')->url($variant->image_path) }}" alt="{{ $variant->label() }}" loading="lazy" style="max-width:240px">
                    @endif
                    <dl>@foreach($variant->attributes ?? [] as $attribute)<dt>{{ $attribute['label'] }}</dt><dd>{{ $attribute['value'] }}</dd>@endforeach</dl>
                </section>
            @endforeach
            @if($product->publicSpecifications())
                <section class="product-specifications"><h2>{{ __('specifications') }}</h2><table class="spec-table"><tbody>@foreach($product->publicSpecifications() as $spec)<tr><th scope="row">{{ __($spec['label']) }}</th><td>{{ str_starts_with($spec['value'], '@') ? __(substr($spec['value'], 1)) : $spec['value'] }}</td></tr>@endforeach</tbody></table></section>
            @endif
            @foreach(['details' => 'products.details_title', 'selection_guide' => 'products.guide_title', 'ordering_notes' => 'products.options'] as $field => $heading)
                @if($product->text($field))
                    <section class="product-specifications"><h2>{{ __($heading) }}</h2>
                        @foreach(preg_split('/\n\s*\n/', $product->text($field)) as $paragraph)<p>{{ $paragraph }}</p>@endforeach
                    </section>
                @endif
            @endforeach
            @if($product->category === 'awnings')<a class="arrow-link product-service-link" href="{{ route('awning', ['locale' => $locale]) }}">{{ __('awning.explore') }}</a>@endif
            <a class="text-button product-back" href="{{ route('catalogue', ['locale' => $locale]) }}">{{ __('photos.back') }}</a>
        </div>
    </div>
</div>
@if($relatedProducts->isNotEmpty())
    <section class="section related-products tint"><div class="wrap"><div class="section-heading"><div><span class="eyebrow">{{ __($product->category) }}</span><h2>{{ __('photos.related') }}</h2></div></div><div class="product-grid">@foreach($relatedProducts as $related)<x-product-card :product="$related" group="related-products" />@endforeach</div></div></section>
@endif
@endsection
