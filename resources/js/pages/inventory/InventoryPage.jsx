import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import api from '../../services/api';
import DataTable, { extractRows } from '../../components/DataTable';
import {
    Field, FormSection, FormGrid, FormActions, FormError,
    TextInput, NumberInput, SelectInput, TextAreaInput,
} from '../../components/FormField';
import ProductSearchInput from '../../components/ProductSearchInput';
import ExportButtons from '../../components/ExportButtons';
import { useToast } from '../../context/ToastContext';
import { useAuth } from '../../context/AuthContext';
import { formatDateTime } from '../../utils/helpers';
import {
    PackagePlus, History, Loader2, Save, Package, ArrowUp, ArrowDown, Search, Info,
} from 'lucide-react';

/**
 * Stock adjustments and the movement history.
 *
 * Two ways stock changes:
 *   • A purchase adds stock to whatever is already there (Purchases page).
 *   • An adjustment records stock that was found, lost, damaged or corrected
 *     without a supplier invoice.
 */

/** Direction, the reason behind it, and the movement type the API stores. */
const REASONS = {
    add: [
        { value: 'found', label: 'Found — stock not previously recorded' },
        { value: 'correction', label: 'Correction — stock count was wrong' },
    ],
    remove: [
        { value: 'damaged', label: 'Damaged — broken or spoiled' },
        { value: 'lost', label: 'Lost — missing or unaccounted for' },
        { value: 'correction', label: 'Correction — stock count was wrong' },
    ],
};

const MOVEMENT_LABELS = {
    purchase: 'Purchase',
    sale: 'Sale',
    return: 'Return',
    adjustment: 'Adjustment',
    transfer_in: 'Transfer in',
    transfer_out: 'Transfer out',
    damaged: 'Damaged',
    found: 'Found',
    lost: 'Lost',
    correction: 'Correction',
    opening: 'Opening',
    write_off: 'Write-off',
};

const movementTone = (type) => {
    if (['purchase', 'transfer_in', 'found', 'return'].includes(type)) {
        return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300';
    }
    if (['sale', 'transfer_out'].includes(type)) {
        return 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-300';
    }
    if (['damaged', 'lost', 'write_off'].includes(type)) {
        return 'bg-red-100 text-red-800 dark:bg-red-950/50 dark:text-red-300';
    }
    return 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
};

const InventoryPage = () => {
    const { toast } = useToast();
    const { hasPermission } = useAuth();
    const [searchParams, setSearchParams] = useSearchParams();

    const canAdjust = hasPermission('inventory.adjust');
    const canViewHistory = hasPermission('inventory.view_history');

    const [tab, setTab] = useState('adjust');
    const [products, setProducts] = useState([]);
    const [loadingProducts, setLoadingProducts] = useState(true);
    const [saving, setSaving] = useState(false);
    const [formError, setFormError] = useState('');
    const [errors, setErrors] = useState({});

    const [productId, setProductId] = useState('');
    const [quantity, setQuantity] = useState('');
    // The product the user arrived with, e.g. from the products list.
    const linkedProductId = searchParams.get('product');

    const loadProducts = useCallback(async () => {
        setLoadingProducts(true);
        try {
            const res = await api.get('/products', { params: { per_page: 200 } });
            setProducts(extractRows(res.data?.data || res.data));
        } catch {
            toast({ title: 'Error', description: 'Failed to load products', type: 'error' });
        } finally {
            setLoadingProducts(false);
        }
    }, [toast]);

    useEffect(() => { loadProducts(); }, [loadProducts]);

    useEffect(() => {
        if (linkedProductId) {
            setProductId(linkedProductId);
            setSearchParams({}, { replace: true });
        }
    }, [linkedProductId, setSearchParams]);

    const selectedProduct = useMemo(
        () => products.find(p => String(p.id) === String(productId)) || null,
        [products, productId],
    );

    const amount = parseFloat(quantity) || 0;
    const change = amount;
    const resultingStock = selectedProduct ? (selectedProduct.current_stock || 0) + change : 0;

    const productOptions = useMemo(
        () => products.map(p => ({
            id: p.id,
            name: p.name,
            sku: p.sku,
            stock: p.current_stock ?? 0,
            unit: p.unit || 'pcs',
        })),
        [products],
    );

    const handleSubmit = async (e) => {
        e.preventDefault();
        setFormError('');
        setErrors({});

        const nextErrors = {};
        if (!productId) nextErrors.product_id = 'Choose the product to adjust.';
        if (!quantity || !Number.isFinite(amount) || amount === 0) nextErrors.quantity = 'Enter a quantity greater than zero.';
        if (selectedProduct && resultingStock < 0) nextErrors.quantity = 'That would take the stock below zero.';

        if (Object.keys(nextErrors).length) {
            setErrors(nextErrors);
            setFormError('Please correct the highlighted fields.');
            return;
        }

        const direction = amount >= 0 ? 'add' : 'remove';
        const type = direction === 'add' ? 'found' : 'lost';
        const quantityChange = Math.abs(amount);

        setSaving(true);
        try {
            await api.post('/inventory/adjust', {
                product_id: Number(productId),
                quantity_change: direction === 'add' ? quantityChange : -quantityChange,
                type,
                reason: direction === 'add' ? 'Manual stock adjustment (added).' : 'Manual stock adjustment (removed).',
            });

            toast({
                title: 'Stock updated',
                description: `${selectedProduct.name} is now ${resultingStock} ${selectedProduct.unit || 'pcs'}.`,
                type: 'success',
            });

            setQuantity('');
            setErrors({});
            setFormError('');
            loadProducts();
        } catch (err) {
            const fieldErrors = err.response?.data?.errors || {};
            setErrors(fieldErrors);
            setFormError(Object.values(fieldErrors)[0]?.[0] || err.response?.data?.message || 'Could not record the adjustment.');
        } finally {
            setSaving(false);
        }
    };

    return (
        <div className="space-y-5">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight flex items-center gap-2">
                        <Package className="w-6 h-6 text-primary" /> Inventory
                    </h1>
                    <p className="text-gray-500 text-sm mt-0.5">
                        Add or remove stock by hand, and see every change made to it.
                    </p>
                </div>
                {tab === 'history' && canViewHistory && (
                    <ExportButtons endpoint="/inventory/movements/export" />
                )}
            </div>

            <div className="flex gap-2 border-b border-gray-200 dark:border-gray-700">
                {[
                    { key: 'adjust', label: 'Adjust stock', icon: PackagePlus, show: canAdjust },
                    { key: 'history', label: 'Stock history', icon: History, show: canViewHistory },
                ].filter(t => t.show).map(tabDef => {
                    const Icon = tabDef.icon;

                    return (
                        <button
                            key={tabDef.key}
                            onClick={() => setTab(tabDef.key)}
                            className={`flex items-center gap-2 px-4 py-2 text-sm font-semibold border-b-2 transition-colors ${
                                tab === tabDef.key
                                    ? 'border-primary text-primary'
                                    : 'border-transparent text-gray-500 hover:text-gray-800 dark:hover:text-gray-200'
                            }`}
                        >
                            <Icon className="w-4 h-4" /> {tabDef.label}
                        </button>
                    );
                })}
            </div>

            {tab === 'adjust' && canAdjust && (
                <div className="grid grid-cols-1 lg:grid-cols-[1fr_320px] gap-5 items-start">
                    <form onSubmit={handleSubmit} className="card p-5 sm:p-6 space-y-5" noValidate>
                        <FormError>{formError}</FormError>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-5 items-start">
                        <FormSection title="Which product?" description="Pick the item whose stock is changing.">
                        <Field label="Product" required error={errors.product_id}>
                            <ProductSearchInput
                                value={productId}
                                options={productOptions}
                                placeholder="Type to search products..."
                                onValueChange={(v) => {
                                    if (!v || !String(v).match(/^\d+$/)) {
                                        setProductId('');
                                    }
                                }}
                                onProductSelect={(product) => {
                                    if (product) {
                                        setProductId(String(product.id));
                                    } else {
                                        setProductId('');
                                    }
                                    setErrors(prev => ({ ...prev, product_id: undefined }));
                                }}
                            />
                        </Field>

                            {selectedProduct && (
                                <div className="mt-3 flex flex-wrap items-center gap-x-6 gap-y-1 rounded-lg bg-muted/60 px-3.5 py-2.5 text-sm">
                                    <span className="text-muted-foreground">Currently in stock</span>
                                    <span className="font-bold text-gray-900 dark:text-white">
                                        {selectedProduct.current_stock} {selectedProduct.unit || 'pcs'}
                                    </span>
                                    <span className="text-muted-foreground">Branch</span>
                                    <span className="font-medium text-gray-800 dark:text-gray-200">
                                        {selectedProduct.branch?.name || 'This branch'}
                                    </span>
                                </div>
                            )}
                        </FormSection>

                        <FormSection title="Quantity" description="Use a positive value to add stock or a negative value to remove stock.">
                            <div className="space-y-4">
                                <Field
                                    label="Qty"
                                    required
                                    error={errors.quantity}
                                    hint={selectedProduct ? `Result will be ${resultingStock} ${selectedProduct.unit || 'pcs'}` : undefined}
                                >
                                    <NumberInput
                                        value={quantity}
                                        onChange={(e) => setQuantity(e.target.value)}
                                        error={errors.quantity}
                                        placeholder="e.g. 12 or -12"
                                    />
                                </Field>
                            </div>
                        </FormSection>
                        </div>

                        <FormActions>
                            <button type="button" onClick={() => { setQuantity(''); setProductId(''); setErrors({}); setFormError(''); }} className="btn-secondary">
                                Clear
                            </button>
                            <button type="submit" disabled={saving || loadingProducts} className="btn-primary">
                                {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                                {saving ? 'Saving...' : 'Save'}
                            </button>
                        </FormActions>
                    </form>

                    {/* Live preview */}
                    <div className="card p-5 lg:sticky lg:top-4">
                        <h2 className="text-sm font-semibold text-zinc-900 dark:text-white mb-3 flex items-center gap-2">
                            <Info className="w-4 h-4 text-primary" /> Effect on stock
                        </h2>

                        {selectedProduct ? (
                            <div className="space-y-3">
                                <div className="flex items-center justify-between gap-3">
                                    <span className="text-sm text-muted-foreground">Before</span>
                                    <span className="text-lg font-semibold text-gray-700 dark:text-gray-300">
                                        {selectedProduct.current_stock}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between gap-3">
                                    <span className="text-sm text-muted-foreground">Change</span>
                                    <span className={`text-lg font-bold ${change > 0 ? 'text-emerald-600 dark:text-emerald-400' : change < 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-500'}`}>
                                        {change > 0 ? '+' : ''}{change}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between gap-3 pt-3 border-t border-border">
                                    <span className="text-sm font-medium">After</span>
                                    <span className={`text-2xl font-bold ${resultingStock < 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white'}`}>
                                        {resultingStock}
                                    </span>
                                </div>
                                {resultingStock < 0 && (
                                    <p className="text-xs text-red-600 dark:text-red-400">Stock cannot go below zero.</p>
                                )}
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">Choose a product to see how the stock will change.</p>
                        )}

                        <div className="mt-4 pt-4 border-t border-border">
                            <p className="text-xs text-muted-foreground">
                                Bought stock from a supplier? Record it as a{' '}
                                <span className="font-medium text-gray-700 dark:text-gray-300">Purchase</span> instead — it adds to
                                the quantity you already have and keeps the cost price up to date.
                            </p>
                        </div>
                    </div>
                </div>
            )}

            {tab === 'history' && canViewHistory && (
                <StockHistory
                    onAdjust={(id) => { setTab('adjust'); setProductId(String(id)); }}
                />
            )}
        </div>
    );
};

/**
 * Every change made to stock, newest first.
 */
const StockHistory = ({ onAdjust }) => {
    const { toast } = useToast();
    const [movements, setMovements] = useState([]);
    const [loading, setLoading] = useState(true);

    const load = useCallback(async (params = {}) => {
        setLoading(true);
        try {
            const res = await api.get('/inventory/movements', { params: { per_page: 1000, ...params } });
            setMovements(extractRows(res.data?.data || res.data));
        } catch {
            toast({ title: 'Error', description: 'Failed to load stock history', type: 'error' });
        } finally {
            setLoading(false);
        }
    }, [toast]);

    useEffect(() => { load(); }, [load]);

    const columns = [
        {
            key: 'created_at',
            label: 'When',
            render: (row) => (
                <div className="min-w-0">
                    <p className="text-gray-800 dark:text-gray-200">{formatDateTime(row.movement_date || row.created_at)}</p>
                    <p className="text-xs text-gray-500 truncate">{row.user?.name || 'System'}</p>
                </div>
            ),
        },
        {
            key: 'product',
            label: 'Product',
            truncate: 170,
            render: (row) => (
                <div className="min-w-0">
                    <p className="font-medium text-gray-900 dark:text-white truncate">{row.product?.name || 'Deleted product'}</p>
                    <p className="text-xs text-gray-500">{row.product?.sku || '—'}</p>
                </div>
            ),
        },
        {
            key: 'type',
            label: 'Reason',
            render: (row) => (
                <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold ${movementTone(row.type)}`}>
                    {MOVEMENT_LABELS[row.type] || row.type}
                </span>
            ),
        },
        {
            key: 'quantity',
            label: 'Change',
            render: (row) => {
                const qty = Number(row.quantity) || 0;
                const isUp = qty >= 0;

                return (
                    <span className={`inline-flex items-center gap-1 font-semibold ${isUp ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'}`}>
                        {isUp ? <ArrowUp className="w-3.5 h-3.5" /> : <ArrowDown className="w-3.5 h-3.5" />}
                        {isUp ? '+' : ''}{qty}
                    </span>
                );
            },
        },
        {
            key: 'new_stock',
            label: 'Stock after',
            render: (row) => <span className="font-semibold text-gray-900 dark:text-white">{row.new_stock}</span>,
        },
        {
            key: 'reason',
            label: 'Note',
            truncate: 220,
            hideBelow: 'lg',
            render: (row) => <span className="text-gray-600 dark:text-gray-400">{row.reason || '—'}</span>,
        },
    ];

    return (
        <DataTable
            columns={columns}
            data={movements}
            loading={loading}
            rowsPerPage={15}
            searchPlaceholder="Search movements by product or SKU..."
            onSearch={(term, cfg) => api.get('/inventory/movements', cfg)}
            emptyStateProps={{ description: 'No stock movements recorded yet.' }}
        />
    );
};

export default InventoryPage;
