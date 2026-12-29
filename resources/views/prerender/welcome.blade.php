@extends('prerender.layout')

@section('content')
    @php
        $category = $props['activeCategory'] ?? null;
        $search = $props['search'] ?? '';
        $listing = $props['newInProducts'];
        $hero = $props['banners']['hero'][0] ?? null;
    @endphp

    @if ($search !== '')
        <h1 class="pt-10 [font-family:Georgia,_serif] text-[32px]">Search results for “{{ $search }}”</h1>
    @elseif ($category)
        <h1 class="pt-10 [font-family:Georgia,_serif] text-[38px] leading-tight">Men's {{ $category['name'] }}</h1>
        <p class="mt-3 max-w-2xl text-sm leading-6">{{ $category['description'] ?: "Explore Doren men's ".Str::lower($category['name']).'.' }}</p>
    @else
        <h1 class="pt-10 [font-family:Georgia,_serif] text-[48px] leading-none">{{ $hero['title'] ?? 'Timeless style. Modern man.' }}</h1>
        <p class="mt-6 max-w-[410px] text-[15px] leading-6">{{ $hero['subtitle'] ?? 'Refined essentials, masterfully crafted. For the man who values quality in every detail.' }}</p>
        <p class="mt-3 text-sm">Doren menswear from Prizren, Kosovo, with delivery to Kosovo, Albania and North Macedonia.</p>
    @endif

    @include('prerender.product-list', ['products' => $listing['data']])

    <nav aria-label="Pages" class="mt-8 flex gap-6 text-sm">
        @if ($listing['prev_page_url'])
            <a href="{{ $listing['prev_page_url'] }}" rel="prev">Previous</a>
        @endif
        @if ($listing['next_page_url'])
            <a href="{{ $listing['next_page_url'] }}" rel="next">Next</a>
        @endif
    </nav>
@endsection
