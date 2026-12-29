{{--
    Plain version of a storefront page, inside the React container.
    Crawlers that do not run scripts read it, visitors see it until React replaces it.
    Show the same facts as the React page and nothing else.
--}}
<div class="min-h-screen bg-[#f5f1e9] text-[#151513]">
    <header class="mx-auto flex max-w-[1158px] flex-wrap items-center gap-6 px-6 py-6">
        <a href="{{ route('home') }}" class="[font-family:Georgia,_serif] text-2xl">Doren</a>
        <nav aria-label="Collections" class="flex flex-wrap gap-5 text-[11px] font-bold tracking-[0.12em] uppercase">
            @foreach ($props['storefrontCategories'] ?? [] as $navigationCategory)
                <a href="{{ route('collections.show', $navigationCategory['slug']) }}">{{ $navigationCategory['name'] }}</a>
            @endforeach
        </nav>
    </header>
    <main class="mx-auto max-w-[1158px] px-6 pb-12">
        @yield('content')
    </main>
    <footer class="mx-auto max-w-[1158px] px-6 py-8 text-[11px] leading-5">
        Based in Prizren, Kosovo. Delivery to Kosovo, Albania and North Macedonia.
    </footer>
</div>
