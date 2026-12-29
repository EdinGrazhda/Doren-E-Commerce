<ul class="mt-6 grid grid-cols-2 gap-5 md:grid-cols-4">
    @foreach ($products as $product)
        <li>
            <a href="{{ route('products.show', $product['slug']) }}">
                @if ($product['thumbnail_url'] ?? $product['image_url'])
                    <img src="{{ $product['thumbnail_url'] ?? $product['image_url'] }}" alt="{{ $product['name'] }}" loading="lazy" decoding="async" class="aspect-[0.91] w-full object-cover">
                @endif
                <span class="mt-3 block text-[13px] font-medium">{{ $product['name'] }}</span>
            </a>
            <span class="text-[12px] font-semibold">{{ $price($product['price_cents'], $product['currency']) }}</span>
        </li>
    @endforeach
</ul>
