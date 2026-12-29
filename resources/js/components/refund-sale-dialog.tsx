import { useHttp } from '@inertiajs/react';
import { Undo2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';

import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { useAdminApi } from '@/hooks/use-admin-api';
import { formatMoney } from '@/lib/admin-format';
import { refundableSales } from '@/routes/api/admin/inventory';
import { store as storeRefund } from '@/routes/api/admin/inventory/refunds';

export type RefundableSale = {
    id: number;
    quantity: number;
    refunded_quantity: number;
    unit_amount_cents: number | null;
    reference: string | null;
    created_at: string;
};

/** Refund one known sale, or let the user pick from a variant's open sales. */
export type RefundTarget = { description: string } & (
    { sale: RefundableSale } | { variantId: number }
);

type RefundFormProps = {
    sales: RefundableSale[];
    onClose: () => void;
    onRefunded: () => void;
};

function formatSaleDate(value: string): string {
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    }).format(new Date(value));
}

function RefundForm({ sales, onClose, onRefunded }: RefundFormProps) {
    const [saleId, setSaleId] = useState(sales[0].id);
    const [saveError, setSaveError] = useState<string | null>(null);
    const form = useHttp<{ quantity: number; note: string }>({
        quantity: 1,
        note: '',
    });

    const sale = sales.find((candidate) => candidate.id === saleId) ?? sales[0];
    const refundable = sale.quantity - sale.refunded_quantity;
    const quantity = form.data.quantity;
    const isValidQuantity =
        Number.isInteger(quantity) && quantity >= 1 && quantity <= refundable;

    const chooseSale = (id: number) => {
        setSaleId(id);
        form.setData('quantity', 1);
        form.clearErrors();
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (form.processing || !isValidQuantity) {
            return;
        }

        setSaveError(null);

        void form
            .post(storeRefund.url(sale.id), {
                onSuccess: () => {
                    toast.success('Refund recorded');
                    onRefunded();
                },
            })
            .catch(() => {
                setSaveError(
                    'The refund could not be confirmed. Close this dialog and refresh the page before retrying to avoid refunding twice.',
                );
            });
    };

    return (
        <form className="grid gap-4" onSubmit={submit}>
            {saveError && (
                <p role="alert" className="text-sm text-destructive">
                    {saveError}
                </p>
            )}

            <fieldset className="grid gap-2">
                <legend className="mb-2 text-sm font-medium">
                    {sales.length > 1 ? 'Which sale?' : 'Sale'}
                </legend>
                <div className="max-h-56 divide-y overflow-y-auto rounded-md border">
                    {sales.map((option) => (
                        <label
                            key={option.id}
                            className="flex cursor-pointer items-center gap-3 p-3 text-sm has-checked:bg-muted/50"
                        >
                            <input
                                type="radio"
                                name="refund-sale"
                                className="size-4 shrink-0 accent-primary"
                                checked={option.id === sale.id}
                                onChange={() => chooseSale(option.id)}
                            />
                            <span className="min-w-0 flex-1">
                                <span className="block">
                                    {formatSaleDate(option.created_at)}
                                </span>
                                <span className="block truncate text-xs text-muted-foreground">
                                    {option.quantity} sold
                                    {option.refunded_quantity > 0 &&
                                        `, ${option.refunded_quantity} refunded`}
                                    {option.reference &&
                                        ` · ${option.reference}`}
                                </span>
                            </span>
                            <span className="font-medium tabular-nums">
                                {formatMoney(option.unit_amount_cents ?? 0)}
                                {option.quantity > 1 && ' each'}
                            </span>
                        </label>
                    ))}
                </div>
            </fieldset>

            <div className="grid gap-2">
                <Label htmlFor="refund-quantity">Quantity</Label>
                <Input
                    id="refund-quantity"
                    type="number"
                    min={1}
                    max={refundable}
                    value={quantity}
                    aria-invalid={Boolean(form.errors.quantity)}
                    aria-describedby="refund-quantity-help"
                    onChange={(event) =>
                        form.setData('quantity', Number(event.target.value))
                    }
                />
                <p
                    id="refund-quantity-help"
                    role={form.errors.quantity ? 'alert' : undefined}
                    className={
                        form.errors.quantity
                            ? 'text-sm text-destructive'
                            : 'text-xs text-muted-foreground'
                    }
                >
                    {form.errors.quantity ?? `Up to ${refundable} on this sale`}
                </p>
            </div>

            <div className="grid gap-2">
                <Label htmlFor="refund-note">Reason (optional)</Label>
                <Textarea
                    id="refund-note"
                    value={form.data.note}
                    maxLength={500}
                    rows={2}
                    aria-invalid={Boolean(form.errors.note)}
                    onChange={(event) =>
                        form.setData('note', event.target.value)
                    }
                />
                {form.errors.note && (
                    <p role="alert" className="text-sm text-destructive">
                        {form.errors.note}
                    </p>
                )}
            </div>

            <div className="flex items-baseline justify-between border-t pt-4">
                <span className="text-sm text-muted-foreground">
                    Money back to customer
                </span>
                <span
                    className="text-lg font-semibold tabular-nums"
                    aria-live="polite"
                >
                    {formatMoney(
                        isValidQuantity
                            ? quantity * (sale.unit_amount_cents ?? 0)
                            : 0,
                    )}
                </span>
            </div>

            <DialogFooter>
                <Button type="button" variant="outline" onClick={onClose}>
                    Cancel
                </Button>
                <Button
                    type="submit"
                    disabled={form.processing || !isValidQuantity}
                >
                    <Undo2 />
                    {form.processing ? 'Refunding...' : 'Refund'}
                </Button>
            </DialogFooter>
        </form>
    );
}

function VariantRefundForm({
    variantId,
    ...props
}: Omit<RefundFormProps, 'sales'> & { variantId: number }) {
    const { data, error } = useAdminApi<RefundableSale[]>(
        refundableSales.url(variantId),
    );

    if (error) {
        return (
            <p role="alert" className="text-sm text-destructive">
                {error} Close this dialog and try again.
            </p>
        );
    }

    if (!data) {
        return (
            <div className="grid gap-4" role="status">
                <span className="sr-only">Loading sales</span>
                <Skeleton className="h-16 w-full" />
                <Skeleton className="h-9 w-full" />
            </div>
        );
    }

    if (data.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Every sale of this item has already been refunded.
            </p>
        );
    }

    return <RefundForm sales={data} {...props} />;
}

export function RefundSaleDialog({
    target,
    onClose,
    onRefunded,
}: {
    target: RefundTarget | null;
    onClose: () => void;
    onRefunded: () => void;
}) {
    const formProps = {
        onClose,
        onRefunded: () => {
            onClose();
            onRefunded();
        },
    };

    return (
        <Dialog
            open={target !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Refund sale</DialogTitle>
                    <DialogDescription>
                        {target?.description}. The item goes back in stock.
                    </DialogDescription>
                </DialogHeader>
                {target &&
                    ('sale' in target ? (
                        <RefundForm sales={[target.sale]} {...formProps} />
                    ) : (
                        <VariantRefundForm
                            variantId={target.variantId}
                            {...formProps}
                        />
                    ))}
            </DialogContent>
        </Dialog>
    );
}
