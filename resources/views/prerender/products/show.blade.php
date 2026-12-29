@extends('prerender.layout')

@section('content')
    @php($product = $props['product'])

    <p class="flex gap-2 text-[11px]">
        <a href="{{ route('home') }}">Home</a> /
        @if ($product['category'])
            <a href="{{ route('collections.show', $product['category']['slug']) }}">{{ $product['category']['name'] }}</a> /
        @endif
        <span>{{ $product['name'] }}</span>
    </p>
    <div class="mt-6 grid gap-8 lg:grid-cols-[1.35fr_1fr]">
        @if ($product['image_url'])
            <img src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" class="aspect-[0.86] w-full bg-[#ded7cc] object-cover">
        @endif
        <div>
            <h1 class="[font-family:Georgia,_serif] text-[38px] leading-[1.05]">{{ $product['name'] }}</h1>
            <p class="mt-3 text-[18px] font-semibold">
                {{ $price($product['price_cents'], $product['currency']) }}
                @if ($product['compare_at_price_cents'])
                    <s class="text-sm font-normal">{{ $price($product['compare_at_price_cents'], $product['currency']) }}</s>
                @endif
            </p>
            @if ($product['description'])
                <p class="mt-5 max-w-[430px] text-[14px] leading-6">{{ $product['description'] }}</p>
            @endif
            @if ($product['colors'])
                <p class="mt-5 text-sm">Color: {{ collect($product['colors'])->pluck('name')->implode(', ') }}</p>
            @endif
            @if ($product['sizes'])
                <p class="mt-2 text-sm">Size: {{ implode(', ', $product['sizes']) }}</p>
            @endif
        </div>
    </div>
    @if ($props['relatedProducts'])
        @include('prerender.product-list', ['products' => $props['relatedProducts']])
    @endif
@endsection
