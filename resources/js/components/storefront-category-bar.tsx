import { Link, usePage } from '@inertiajs/react';
import { useLayoutEffect, useRef } from 'react';

import { home } from '@/routes';
import { show as showCollection } from '@/routes/collections';

type Props = {
    activeCategorySlug: string;
    pendingPath?: string | null;
};

export default function StorefrontCategoryBar({
    activeCategorySlug,
    pendingPath = null,
}: Props) {
    const { storefrontCategories } = usePage().props;
    const listRef = useRef<HTMLUListElement>(null);

    useLayoutEffect(() => {
        const list = listRef.current;
        const activeLink = list?.querySelector('[aria-current="page"]');

        if (!list || !activeLink) {
            return;
        }

        const listBounds = list.getBoundingClientRect();
        const linkBounds = activeLink.getBoundingClientRect();

        list.scrollLeft +=
            linkBounds.left -
            listBounds.left -
            (listBounds.width - linkBounds.width) / 2;
    }, [activeCategorySlug]);

    if (storefrontCategories.length === 0) {
        return null;
    }

    const items = [
        {
            id: 'all',
            label: 'All',
            path: home.url(),
            href: `${home.url()}#new-in`,
            isCurrent: false,
        },
        ...storefrontCategories.map((category) => ({
            id: category.id,
            label: category.name,
            path: showCollection.url(category.slug),
            href: showCollection.url(category.slug),
            isCurrent: activeCategorySlug === category.slug,
        })),
    ];

    return (
        <nav
            aria-label="Product categories"
            className="sticky top-[68px] z-30 border-y border-[#dfd8cc] bg-[#f8f4ed] lg:hidden"
        >
            <ul
                ref={listRef}
                className="flex [scrollbar-width:none] gap-2 overflow-x-auto overscroll-x-contain px-6 py-2 [&::-webkit-scrollbar]:hidden"
            >
                {items.map((item) => {
                    const isHighlighted = pendingPath
                        ? pendingPath === item.path
                        : item.isCurrent;

                    return (
                        <li key={item.id} className="shrink-0">
                            <Link
                                href={item.href}
                                aria-current={
                                    item.isCurrent ? 'page' : undefined
                                }
                                className={`inline-flex h-11 items-center border px-4 text-[12px] font-bold tracking-[0.08em] uppercase transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#151513] ${isHighlighted ? 'border-[#151513] bg-[#151513] text-white' : 'border-[#cfc6b8] active:bg-[#e8ded2]'}`}
                            >
                                {item.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
            <div
                aria-hidden="true"
                className="pointer-events-none absolute inset-y-0 right-0 w-6 bg-linear-to-l from-[#f8f4ed] to-transparent"
            />
        </nav>
    );
}
