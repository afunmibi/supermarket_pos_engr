import React, { useState, useEffect, useId, useMemo } from 'react';
import { useNavigate } from 'react-router-dom';
import api from '../../services/api';
import { extractRows } from '../../components/DataTable';
import { useToast } from '../../context/ToastContext';
import { useSettings } from '../../context/SettingsContext';
import { ArrowLeft, Loader2, Save, ShoppingCart } from 'lucide-react';
import {
    Field, FormSection, FormGrid, FormActions, FormError,
    TextInput, SelectInput, MoneyInput,
} from '../../components/FormField';
import PurchaseItemRows, { emptyPurchaseItem, toPurchasePayload } from '../../components/PurchaseItemRows';

const PAYMENT_METHODS = [
    { value: 'cash', label: 'Cash' },
    { value: 'bank_transfer', label: 'Bank transfer' },
    { value: 'card', label: 'Card' },
    { value: 'pos', label: 'POS terminal' },
    { value: 'cheque', label: 'Cheque' },
    { value: 'other', label: 'Other' },
];

const PurchaseCreate = () => {
    const navigate = useNavigate();
    const { toast } = useToast();
    const { currencySymbol } = useSettings();

    const uid = useId();
    const ids = {
        supplier: `${uid}-supplier`,
        date: `${uid}-date`,
        method: `${uid}-method`,
        paid: `${uid}-paid`,
        notes: `${uid}-notes`,
    };

    const [suppliers, setSuppliers] = useState([]);
    const [products, setProducts] = useState([]);
    const [loading, setLoading] = useState(false);
    const [formError, setFormError] = useState('');
    const [errors, setErrors] = useState({});
    const [form, setForm] = useState({
        supplier_id: '', notes: '',
        purchase_date: new Date().toISOString().split('T')[0],
        amount_paid: '', payment_method: 'cash',
    });
    const [items, setItems] = useState([emptyPurchaseItem()]);

    useEffect(() => {
        api.get('/suppliers', { params: { per_page: 100 } }).then(res => {
            setSuppliers(extractRows(res.data?.data || res.data));
        }).catch(() => {});
        api.get('/products', { params: { per_page: 100 } }).then(res => {
            setProducts(extractRows(res.data?.data || res.data));
        }).catch(() => {});
    }, []);

    const subtotal = useMemo(
        () => items.reduce(
            (sum, item) => sum + (parseFloat(item.cost_price) || 0) * (parseInt(item.quantity, 10) || 0),
            0,
        ),
        [items],
    );

    const amountPaid = parseFloat(form.amount_paid) || 0;
    const balance = Math.max(0, subtotal - amountPaid);

    const set = (key) => (e) => {
        setForm(f => ({ ...f, [key]: e.target.value }));
        setErrors(prev => ({ ...prev, [key]: undefined }));
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setFormError('');
        setErrors({});

        const validItems = toPurchasePayload(items);

        if (!validItems.length) {
            setFormError('Add at least one product with a quantity greater than zero.');
            return;
        }

        setLoading(true);
        const payload = {
            supplier_id: form.supplier_id || null,
            notes: form.notes || null,
            purchase_date: form.purchase_date,
            payment_method: form.payment_method,
            amount_paid: amountPaid,
            items: validItems,
        };

        try {
            await api.post('/purchases', payload);
            toast({ title: 'Success', description: 'Purchase created and stock updated', type: 'success' });
            navigate('/purchases');
        } catch (err) {
            const fieldErrors = err.response?.data?.errors || {};
            setErrors(fieldErrors);
            setFormError(Object.values(fieldErrors)[0]?.[0] || err.response?.data?.message || 'Failed to create the purchase.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <div className="max-w-5xl space-y-5">
            <div className="flex items-center gap-3">
                <button
                    type="button"
                    onClick={() => navigate('/purchases')}
                    className="p-2 -ml-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800 text-gray-500 hover:text-gray-900 dark:hover:text-white transition-colors"
                    title="Back to purchases"
                >
                    <ArrowLeft className="w-5 h-5" />
                </button>
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">New Purchase</h1>
                    <p className="text-sm text-muted-foreground">Receive stock from a supplier. Stock levels update as soon as you save.</p>
                </div>
            </div>

            <form onSubmit={handleSubmit} className="space-y-5" noValidate>
                <FormError>{formError}</FormError>

                <div className="card p-5 sm:p-6">
                    <FormSection title="Purchase details" description="Who supplied the stock, when it arrived and how it was paid for.">
                        <div className="space-y-4">
                            <FormGrid cols={3}>
                                <Field label="Supplier" htmlFor={ids.supplier} error={errors.supplier_id} hint="Optional for cash drops">
                                    <SelectInput id={ids.supplier} value={form.supplier_id} onChange={set('supplier_id')} error={errors.supplier_id}>
                                        <option value="">Select a supplier</option>
                                        {suppliers.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                                    </SelectInput>
                                </Field>
                                <Field label="Purchase Date" htmlFor={ids.date} error={errors.purchase_date}>
                                    <TextInput id={ids.date} type="date" value={form.purchase_date} onChange={set('purchase_date')} error={errors.purchase_date} />
                                </Field>
                                <Field label="Payment Method" htmlFor={ids.method} error={errors.payment_method}>
                                    <SelectInput id={ids.method} value={form.payment_method} onChange={set('payment_method')} error={errors.payment_method}>
                                        {PAYMENT_METHODS.map(m => <option key={m.value} value={m.value}>{m.label}</option>)}
                                    </SelectInput>
                                </Field>
                            </FormGrid>

                            <FormGrid>
                                <Field label={`Amount Paid (${currencySymbol})`} htmlFor={ids.paid} error={errors.amount_paid} hint="Leave at zero if it is on credit">
                                    <MoneyInput id={ids.paid} value={form.amount_paid} onChange={set('amount_paid')} error={errors.amount_paid} symbol={currencySymbol} placeholder="0.00" />
                                </Field>
                                <Field label="Notes" htmlFor={ids.notes} error={errors.notes} hint="Optional">
                                    <TextInput id={ids.notes} value={form.notes} onChange={set('notes')} error={errors.notes} placeholder="Invoice number, delivery note, anything useful" />
                                </Field>
                            </FormGrid>
                        </div>
                    </FormSection>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-[1fr_280px] gap-5 items-start">
                    {/* Items */}
                    <div className="card p-5 sm:p-6">
                        <div className="flex items-center justify-between gap-3 mb-4">
                            <div>
                                <h2 className="text-sm font-semibold text-zinc-900 dark:text-white">Items received</h2>
                                <p className="text-xs text-muted-foreground mt-0.5">
                                    Type any product name — new one included — then set the quantity and what you paid for it.
                                </p>
                            </div>
                        </div>

                        <PurchaseItemRows
                            items={items}
                            products={products}
                            onChange={setItems}
                            currencySymbol={currencySymbol}
                            disabled={loading}
                        />
                    </div>

                    {/* Summary */}
                    <div className="card p-5 lg:sticky lg:top-4">
                        <h2 className="text-sm font-semibold text-zinc-900 dark:text-white mb-3 flex items-center gap-2">
                            <ShoppingCart className="w-4 h-4 text-primary" /> Summary
                        </h2>
                        <dl className="space-y-2 text-sm">
                            <div className="flex justify-between gap-3">
                                <dt className="text-muted-foreground">Subtotal</dt>
                                <dd className="font-medium">{currencySymbol}{subtotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</dd>
                            </div>
                            <div className="flex justify-between gap-3">
                                <dt className="text-muted-foreground">Paid</dt>
                                <dd className="font-medium">{currencySymbol}{amountPaid.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</dd>
                            </div>
                            <div className="flex justify-between gap-3 pt-2 border-t border-border text-base">
                                <dt className="font-semibold">Balance due</dt>
                                <dd className={`font-bold ${balance > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400'}`}>
                                    {currencySymbol}{balance.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                </dd>
                            </div>
                        </dl>
                        <p className="text-[11px] text-muted-foreground mt-2">
                            {balance > 0 ? 'The unpaid balance is carried as a supplier debt.' : 'This purchase is fully settled.'}
                        </p>
                    </div>
                </div>

                <FormActions>
                    <button type="button" onClick={() => navigate('/purchases')} className="btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" disabled={loading} className="btn-primary">
                        {loading ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                        {loading ? 'Saving...' : 'Create Purchase'}
                    </button>
                </FormActions>
            </form>
        </div>
    );
};

export default PurchaseCreate;
