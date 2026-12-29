import { RefreshCw } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';

import { AdminApiState } from '@/components/admin-api-state';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useAdminApi } from '@/hooks/use-admin-api';
import { formatDate } from '@/lib/admin-format';
import { activity } from '@/routes/api/admin/seo';

type Day = { date: string; visitors: number; views: number };

type ActivityData = {
    days: number;
    counting_since: string | null;
    totals: { online: number; visitors: number; views: number; orders: number };
    daily: Day[];
    steps: { product: number; cart: number; checkout: number };
    pages: { path: string; name: string; visitors: number; views: number }[];
    sources: { name: string; visitors: number }[];
    crawlers: { name: string; hits: number; last_seen_at: string | null }[];
    recent: {
        path: string;
        name: string;
        source: string | null;
        last_seen_at: string;
    }[];
};

const number = new Intl.NumberFormat('en-US');

function formatDay(date: string): string {
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${date}T00:00:00Z`));
}

function formatTime(value: string): string {
    return new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value));
}

function VisitorsChart({ daily }: { daily: Day[] }) {
    const [activeIndex, setActiveIndex] = useState<number | null>(null);
    const highest = Math.max(...daily.map((day) => day.visitors), 1);
    const active = activeIndex === null ? null : daily[activeIndex];

    return (
        <div>
            <p className="h-5 text-sm text-muted-foreground" aria-hidden="true">
                {active
                    ? `${formatDay(active.date)}: ${number.format(active.visitors)} visitors, ${number.format(active.views)} page views`
                    : `Busiest day: ${number.format(Math.max(...daily.map((day) => day.visitors)))} visitors`}
            </p>
            <div
                role="img"
                aria-label={`Visitors per day from ${formatDay(daily[0].date)} to ${formatDay(daily[daily.length - 1].date)}. The table below has every number.`}
                className="mt-3 flex h-40 items-stretch gap-0.5 border-b"
                onMouseLeave={() => setActiveIndex(null)}
            >
                {daily.map((day, dayIndex) => (
                    <div
                        key={day.date}
                        className="flex flex-1 items-end justify-center hover:bg-muted"
                        onMouseEnter={() => setActiveIndex(dayIndex)}
                    >
                        <div
                            className="w-full max-w-6 rounded-t-[4px] bg-[#9a6700] dark:bg-[#b8801f]"
                            style={{
                                height: `${(day.visitors / highest) * 100}%`,
                                minHeight: day.visitors > 0 ? 3 : 0,
                            }}
                        />
                    </div>
                ))}
            </div>
            <div className="mt-2 flex justify-between text-xs text-muted-foreground">
                <span>{formatDay(daily[0].date)}</span>
                <span>{formatDay(daily[daily.length - 1].date)}</span>
            </div>
            <details className="mt-3 text-sm">
                <summary className="w-fit cursor-pointer py-1 text-muted-foreground">
                    Show as table
                </summary>
                <div className="mt-2 max-h-64 overflow-y-auto">
                    <table className="w-full text-left">
                        <thead>
                            <tr className="border-b">
                                <th className="py-2 font-medium">Day</th>
                                <th className="py-2 text-right font-medium">Visitors</th>
                                <th className="py-2 text-right font-medium">Page views</th>
                            </tr>
                        </thead>
                        <tbody className="tabular-nums">
                            {[...daily].reverse().map((day) => (
                                <tr key={day.date} className="border-b last:border-0">
                                    <td className="py-2">{formatDay(day.date)}</td>
                                    <td className="py-2 text-right">{number.format(day.visitors)}</td>
                                    <td className="py-2 text-right">{number.format(day.views)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    );
}

function ListCard({
    title,
    note,
    empty,
    children,
}: {
    title: string;
    note: string;
    empty: string | null;
    children: ReactNode;
}) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>{title}</CardTitle>
                <p className="text-sm text-muted-foreground">{note}</p>
            </CardHeader>
            <CardContent>
                {empty ? (
                    <p className="text-sm text-muted-foreground">{empty}</p>
                ) : (
                    <ul className="divide-y text-sm">{children}</ul>
                )}
            </CardContent>
        </Card>
    );
}

function ListRow({ label, value }: { label: ReactNode; value: ReactNode }) {
    return (
        <li className="flex items-baseline justify-between gap-4 py-2.5">
            <span className="min-w-0 break-words">{label}</span>
            <span className="shrink-0 text-muted-foreground tabular-nums">{value}</span>
        </li>
    );
}

export function StorefrontActivity() {
    const [days, setDays] = useState('30');
    const { data, error, reload } = useAdminApi<ActivityData>(
        activity.url({ query: { days } }),
    );

    if (!data) {
        return <AdminApiState error={error} />;
    }

    const totals = [
        { label: 'On the site now', value: data.totals.online },
        { label: 'Visitors', value: data.totals.visitors },
        { label: 'Page views', value: data.totals.views },
        { label: 'Online orders', value: data.totals.orders },
    ];

    return (
        <section aria-labelledby="activity-title" className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="activity-title" className="text-lg font-semibold">
                        Website activity
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {data.counting_since
                            ? `Counting since ${formatDate(data.counting_since)}. A person who comes back on another day counts again.`
                            : 'No visits counted yet. Visits by signed-in staff are left out.'}
                    </p>
                </div>
                <div className="flex gap-2">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={days}
                        onValueChange={(value) => value && setDays(value)}
                        aria-label="Period"
                    >
                        {['7', '30', '90'].map((period) => (
                            <ToggleGroupItem key={period} value={period} className="px-3">
                                {period} days
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>
                    <Button variant="outline" onClick={() => void reload()}>
                        <RefreshCw />
                        Refresh
                    </Button>
                </div>
            </div>

            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}

            <Card>
                <CardContent className="grid gap-6">
                    <dl className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        {totals.map((total) => (
                            <div key={total.label}>
                                <dt className="text-sm text-muted-foreground">{total.label}</dt>
                                <dd className="text-3xl font-semibold">{number.format(total.value)}</dd>
                            </div>
                        ))}
                    </dl>
                    <div>
                        <h3 className="font-medium">Visitors per day</h3>
                        <VisitorsChart daily={data.daily} />
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {number.format(data.steps.product)} visitors opened a product,{' '}
                        {number.format(data.steps.cart)} opened the shopping bag and{' '}
                        {number.format(data.steps.checkout)} reached the checkout.
                    </p>
                </CardContent>
            </Card>

            <div className="grid gap-4 lg:grid-cols-2">
                <ListCard
                    title="Most visited pages"
                    note="Visitors per page"
                    empty={data.pages.length ? null : 'No visits in this period.'}
                >
                    {data.pages.map((page) => (
                        <ListRow
                            key={page.path}
                            label={
                                <a href={page.path} target="_blank" rel="noreferrer" className="hover:underline">
                                    {page.name}
                                </a>
                            }
                            value={number.format(page.visitors)}
                        />
                    ))}
                </ListCard>
                <ListCard
                    title="Where visitors come from"
                    note="Direct means they typed the address or opened a private link"
                    empty={data.sources.length ? null : 'No visits in this period.'}
                >
                    {data.sources.map((source) => (
                        <ListRow key={source.name} label={source.name} value={number.format(source.visitors)} />
                    ))}
                </ListCard>
                <ListCard
                    title="Search engines and AI"
                    note="How often their robots read your pages"
                    empty={data.crawlers.length ? null : 'No robots have read the shop in this period.'}
                >
                    {data.crawlers.map((crawler) => (
                        <ListRow
                            key={crawler.name}
                            label={crawler.name}
                            value={`${number.format(crawler.hits)} pages${crawler.last_seen_at ? `, last ${formatTime(crawler.last_seen_at)}` : ''}`}
                        />
                    ))}
                </ListCard>
                <ListCard
                    title="Latest visits"
                    note="The last pages opened in this period"
                    empty={data.recent.length ? null : 'No visits in this period.'}
                >
                    {data.recent.map((visit, visitIndex) => (
                        <ListRow
                            key={`${visit.path}-${visit.last_seen_at}-${visitIndex}`}
                            label={visit.source ? `${visit.name}, from ${visit.source}` : visit.name}
                            value={formatTime(visit.last_seen_at)}
                        />
                    ))}
                </ListCard>
            </div>
        </section>
    );
}
