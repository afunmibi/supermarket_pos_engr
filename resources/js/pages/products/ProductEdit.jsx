import React, { useState, useEffect, useId } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import { ArrowLeft, Save, Loader2, PackagePlus, CheckCircle2, AlertCircle, AlertTriangle, ArrowUpDown, Calculator, Check } from 'lucide-react';
import api from '../../services/api';
import { extractRows } from '../../components/DataTable';
import { useToast } from '../../context/ToastContext';
import { useSettings } from '../../context/SettingsContext';
import { useAuth } from '../../context/AuthContext';
import {
    Field, FormSection, FormGrid, FormActions, FormError,
    TextInput, NumberInput, SelectInput, TextAreaInput, MoneyInput,
} from '../../components/FormField';

const REASON_PRESETS = [
    { label: 'Physical count', type: 'correction', reason: 'Physical count correction' },
    { label: 'Restock / Intake', type: 'correction', reason: 'Restock / new delivery received' },
    { label: 'Damaged / Broken', type: 'damaged', reason: 'Damaged or broken stock' },
    { label: 'Missing / Lost', type: 'lost', reason: 'Missing stock written off' },
    { label: 'Found / Untracked', type: 'found', reason: 'Found unrecorded stock' },
];

const ProductEdit = () => {
    const { id } = useParams();
    const navigate = useNavigate();
    const { toast } = useToast();
    const { currencySymbol } = useSettings();
    const { hasPermission, isAdmin, user } = useAuth();
    const isMainStore = Boolean(
        user?.is_main_store
        || (user?.roles?.some((r) => (typeof r === 'string' ? r === 'admin' : r?.name === 'admin')) && !user?.branch_id)
    );
    const canAdjustStock = hasPermission('inventory.adjust') || hasPermission('products.edit') || (isAdmin ? isAdmin() : false);

    const uid = useId();
    const ids = {
        name: `${uid}-name`,
        cost: `${uid}-cost`,
        selling: `${uid}-selling`,
        wholesale: `${uid}-wholesale`,
        category: `${uid}-category`,
        stock: `${uid}-stock`,
        stockNewCount: `${uid}-stock-new-count`,
        stockChange: `${uid}-stock-change`,
        stockReason: `${uid}-stock-reason`,
        minimum: `${uid}-minimum`,
        unit: `${uid}-unit`,
        piecesCarton: `${uid}-pieces-carton`,
        cartonCost: `${uid}-carton-cost`,
        sixPiece: `${uid}-six-piece`,
        threePiece: `${uid}-three-piece`,
        cartonPrice: `${uid}-carton-price`,
        description: `${uid}-description`,
    };

    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [categories, setCategories] = useState([]);
    const [formError, setFormError] = useState('');
    const [errors, setErrors] = useState({});
    const [confirmCarton, setConfirmCarton] = useState(false);
    const [wasCarton, setWasCarton] = useState(false);
    const [originalPieces, setOriginalPieces] = useState('');
    const [form, setForm] = useState(null);

    // Stock adjustment state
    const [adjustMode, setAdjustMode] = useState('count'); // 'count' | 'delta'
    const [stockNewCount, setStockNewCount] = useState('');
    const [stockChange, setStockChange] = useState('');
    const [stockType, setStockType] = useState('correction');
    const [stockReason, setStockReason] = useState('Physical count correction');
    const [cartonPacksInput, setCartonPacksInput] = useState('');
    const [loosePiecesInput, setLoosePiecesInput] = useState('');
    const [stockSaving, setStockSaving] = useState(false);
    const [stockError, setStockError] = useState('');
    const [stockSuccess, setStockSuccess] = useState('');

    useEffect(() => {
        setLoading(true);
        api.get(`/products/${id}`).then(res => {
            const p = res.data?.data || res.data?.product || res.data;
            if (!p) return;

            const carton = Number(p.pieces_per_carton) >= 1;
            setWasCarton(carton);
            setOriginalPieces(p.pieces_per_carton ?? '');
            setForm({
                name: p.name || '',
                sku: p.sku || '',
                barcode: p.barcode || '',
                description: p.description || '',
                category_id: p.category_id || '',
                cost_price: p.cost_price ?? '',
                selling_price: p.selling_price ?? '',
                wholesale_price: p.wholesale_price ?? '',
                carton_cost_price: p.carton_cost_price ?? '',
                three_piece_price: p.three_piece_price ?? '',
                six_piece_price: p.six_piece_price ?? '',
                carton_price: p.carton_price ?? '',
                pieces_per_carton: p.pieces_per_carton ?? '',
                sold_in_carton: carton,
                current_stock: p.current_stock ?? 0,
                minimum_stock: p.minimum_stock ?? 10,
                unit: p.unit || 'pcs',
            });
        }).catch(() => {
            setFormError('Could not load this product.');
        }).finally(() => setLoading(false));

        api.get('/categories').then(res => setCategories(extractRows(res.data?.data || res.data))).catch(() => {});
    }, [id]);

    const handleChange = (e) => {
        const { name, value } = e.target;
        setForm(prev => ({ ...prev, [name]: value }));
        setErrors(prev => ({ ...prev, [name]: undefined }));
    };

    const toggleCarton = (checked) => {
        setConfirmCarton(false);
        setForm(prev => ({
            ...prev,
            sold_in_carton: checked,
            unit: checked ? 'pcs' : prev.unit,
            ...(checked ? {} : { pieces_per_carton: '', carton_cost_price: '', three_piece_price: '', six_piece_price: '', carton_price: '' }),
        }));
    };

    const ppc = Number(form?.pieces_per_carton || 0);
    const hasCartonBreakdown = Boolean(form?.sold_in_carton && ppc > 1);

    const handleCartonPacksChange = (packs) => {
        setCartonPacksInput(packs);
        const loose = Number(loosePiecesInput || 0);
        const total = (Number(packs || 0) * ppc) + loose;
        setStockNewCount(String(total));
        setStockError('');
        setStockSuccess('');
    };

    const handleLoosePiecesChange = (loose) => {
        setLoosePiecesInput(loose);
        const packs = Number(cartonPacksInput || 0);
        const total = (packs * ppc) + Number(loose || 0);
        setStockNewCount(String(total));
        setStockError('');
        setStockSuccess('');
    };

    const handleNewCountChange = (val) => {
        setStockNewCount(val);
        setStockError('');
        setStockSuccess('');
        if (hasCartonBreakdown && val !== '' && !isNaN(Number(val))) {
            const num = Math.max(0, Math.floor(Number(val)));
            setCartonPacksInput(String(Math.floor(num / ppc)));
            setLoosePiecesInput(String(num % ppc));
        }
    };

    const calculatedDelta = adjustMode === 'count'
        ? (stockNewCount !== '' && !isNaN(Number(stockNewCount)) ? (Math.floor(Number(stockNewCount)) - Number(form?.current_stock || 0)) : null)
        : (stockChange !== '' && !isNaN(Number(stockChange)) ? Math.floor(Number(stockChange)) : null);

    const projectedStock = calculatedDelta !== null ? (Number(form?.current_stock || 0) + calculatedDelta) : null;

    /**
     * Stock is adjusted through the inventory endpoint rather than the product
     * update, so every change gets a reason and an auditable movement record.
     */
    const adjustStock = async () => {
        setStockError('');
        setStockSuccess('');

        const change = calculatedDelta;

        if (change === null || isNaN(change)) {
            setStockError(adjustMode === 'count' ? 'Enter the new physical stock count.' : 'Enter a stock change quantity.');
            return;
        }

        if (change === 0) {
            setStockError(`The stock is already ${form.current_stock} ${form.unit || 'pcs'}. Enter a different count or use +/- change.`);
            return;
        }

        if (!stockReason.trim()) {
            setStockError('Give a reason for the stock adjustment so it can be audited in inventory logs.');
            return;
        }

        if (Number(form.current_stock) + change < 0) {
            setStockError(`This would take stock below zero. Current stock is ${form.current_stock}.`);
            return;
        }

        setStockSaving(true);

        try {
            const res = await api.post('/inventory/adjust', {
                product_id: Number(id),
                quantity_change: change,
                type: stockType,
                reason: stockReason.trim(),
            });

            const newStock = res.data?.data?.new_quantity ?? (Number(form.current_stock) + change);

            setForm(prev => ({ ...prev, current_stock: newStock }));
            setStockChange('');
            setStockNewCount('');
            setCartonPacksInput('');
            setLoosePiecesInput('');
            const msg = `Stock updated! ${form.name} now has ${newStock} ${form.unit || 'pcs'} in stock (${change > 0 ? `+${change}` : change} ${stockType}).`;
            setStockSuccess(msg);
            toast({
                title: 'Stock updated',
                description: msg,
                type: 'success',
            });
        } catch (err) {
            const fieldErrors = err.response?.data?.errors || {};
            setStockError(
                Object.values(fieldErrors)?.[0]?.[0]
                || err.response?.data?.message
                || 'Could not record the stock adjustment.'
            );
        } finally {
            setStockSaving(false);
        }
    };

    const cartonPieces = Number(form?.pieces_per_carton) || 0;
    const cartonCost = Number(form?.carton_cost_price) || 0;
    const pieceCost = cartonPieces > 0 ? cartonCost / cartonPieces : 0;
    const threePieceCost = pieceCost * 3;
    const sixPieceCost = pieceCost * 6;

    const save = async () => {
        setSaving(true);
        setFormError('');
        setErrors({});

        try {
            const payload = { ...form };
            delete payload.sold_in_carton;
            delete payload.current_stock;

            if (form.sold_in_carton) {
                const pieces = Number(form.pieces_per_carton);
                const cost = form.carton_cost_price !== ''
                    ? Number(form.carton_cost_price)
                    : Number(((Number(form.cost_price) || 0) * Math.max(1, pieces)).toFixed(2));

                payload.unit = 'pcs';
                payload.pieces_per_carton = pieces;
                payload.carton_cost_price = cost;
                payload.cost_price = Number((cost / Math.max(1, pieces)).toFixed(2));
                payload.three_piece_price = form.three_piece_price === '' || Number(form.three_piece_price) <= 0 ? null : Number(form.three_piece_price);
                payload.six_piece_price = form.six_piece_price === '' || Number(form.six_piece_price) <= 0 ? null : Number(form.six_piece_price);
                payload.carton_price = form.carton_price === '' || Number(form.carton_price) <= 0 ? null : Number(form.carton_price);
                payload.wholesale_price = null;
            } else {
                payload.pieces_per_carton = null;
                payload.carton_cost_price = null;
                payload.three_piece_price = null;
                payload.six_piece_price = null;
                payload.carton_price = null;
                payload.wholesale_price = form.wholesale_price === '' ? null : Number(form.wholesale_price);
            }

            await api.put(`/products/${id}`, payload);
            toast({ title: 'Success', description: `${form.name} updated`, type: 'success' });
            navigate('/products');
        } catch (err) {
            setErrors(err.response?.data?.errors || {});
            setFormError(err.response?.data?.message || 'Failed to update the product.');
        } finally {
            setSaving(false);
        }
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        setFormError('');
        setErrors({});

        const nextErrors = {};
        if (!form.name?.trim()) nextErrors.name = 'Give the product a name.';

        if (form.sold_in_carton) {
            const hasFallbackCost = form.cost_price !== '' && Number(form.cost_price) >= 0;
            if (!Number.isInteger(Number(form.pieces_per_carton)) || Number(form.pieces_per_carton) < 1) {
                nextErrors.pieces_per_carton = 'Enter how many pieces are in one carton (at least 1).';
            }
            if ((isMainStore || !hasFallbackCost) && (form.carton_cost_price === '' || Number(form.carton_cost_price) < 0)) {
                nextErrors.carton_cost_price = 'Enter the cost price for one full carton.';
            }
            if (isMainStore) {
                if (form.three_piece_price === '' || Number(form.three_piece_price) <= 0) {
                    nextErrors.three_piece_price = 'Enter the selling price for 3 pieces.';
                }
                if (form.six_piece_price === '' || Number(form.six_piece_price) <= 0) {
                    nextErrors.six_piece_price = 'Enter the selling price for 6 pieces.';
                }
                if (form.carton_price === '' || Number(form.carton_price) <= 0) {
                    nextErrors.carton_price = 'Enter the selling price for one carton.';
                }
            }
            if (form.selling_price === '' || Number(form.selling_price) <= 0) {
                nextErrors.selling_price = 'Enter the selling price for one piece.';
            }
        } else {
            if (form.cost_price === '' || Number(form.cost_price) < 0) nextErrors.cost_price = 'Enter the cost price.';
            if (form.selling_price === '' || Number(form.selling_price) < 0) nextErrors.selling_price = 'Enter the selling price.';
        }

        if (Object.keys(nextErrors).length) {
            setErrors(nextErrors);
            setFormError('Please correct the highlighted fields.');
            return;
        }

        // Changing the carton size or switching a product into carton mode is
        // a big change, so ask for one confirmation before saving.
        const needsCartonConfirmation = form.sold_in_carton
            && (!wasCarton || String(originalPieces) !== String(form.pieces_per_carton));

        if (needsCartonConfirmation && !confirmCarton) {
            setConfirmCarton(true);
            return;
        }

        save();
    };

    if (loading || !form) {
        return (
            <div className="flex items-center justify-center py-20 text-gray-500 text-sm">
                <Loader2 className="w-5 h-5 animate-spin mr-2" /> Loading product...
            </div>
        );
    }

    return (
        <div className="max-w-3xl space-y-5">
            <div className="flex items-center gap-3">
                <button
                    type="button"
                    onClick={() => navigate('/products')}
                    className="p-2 -ml-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800 text-gray-500 hover:text-gray-900 dark:hover:text-white transition-colors"
                    title="Back to products"
                >
                    <ArrowLeft className="w-5 h-5" />
                </button>
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Edit Product</h1>
                    <p className="text-sm text-muted-foreground">Update the details and pricing for {form.name}.</p>
                </div>
            </div>

            <form onSubmit={handleSubmit} className="card p-5 sm:p-6 space-y-6" noValidate>
                <FormError>{formError}</FormError>

                <FormSection title="Product" description="How the item appears on the till and in reports.">
                    <div className="space-y-4">
                        <Field label="Product Name" required htmlFor={ids.name} error={errors.name}>
                            <TextInput id={ids.name} name="name" value={form.name} onChange={handleChange} error={errors.name} />
                        </Field>

                        <Field label="Category" htmlFor={ids.category} error={errors.category_id}>
                            <SelectInput id={ids.category} name="category_id" value={form.category_id} onChange={handleChange} error={errors.category_id}>
                                <option value="">Select a category</option>
                                {categories.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </SelectInput>
                        </Field>

                        <Field label="Description" htmlFor={ids.description} error={errors.description}>
                            <TextAreaInput id={ids.description} name="description" value={form.description} onChange={handleChange} error={errors.description} rows={3} />
                        </Field>
                    </div>
                </FormSection>

                <FormSection title="Pricing" description={`Prices for this outlet, shown in ${currencySymbol}.`}>
                    {form.sold_in_carton ? (
                        <div className="space-y-4">
                            <FormGrid cols={2}>
                                <Field label="Cost Price per Carton" required={isMainStore} htmlFor={ids.cartonCost} error={errors.carton_cost_price} hint={!isMainStore && form.cost_price !== '' ? 'Optional — defaults from piece cost' : undefined}>
                                    <MoneyInput id={ids.cartonCost} name="carton_cost_price" value={form.carton_cost_price} onChange={handleChange} error={errors.carton_cost_price} symbol={currencySymbol} placeholder="0.00" />
                                </Field>
                                <Field label="Selling Price per Carton" required={isMainStore} htmlFor={ids.cartonPrice} error={errors.carton_price} hint={!isMainStore ? 'Fill to allow carton sales at this branch' : undefined}>
                                    <MoneyInput id={ids.cartonPrice} name="carton_price" value={form.carton_price} onChange={handleChange} error={errors.carton_price} symbol={currencySymbol} placeholder="0.00" />
                                </Field>
                                <Field label="Selling Price for 6 Pieces" required={isMainStore} htmlFor={ids.sixPiece} error={errors.six_piece_price} hint={!isMainStore ? 'Optional' : undefined}>
                                    <MoneyInput id={ids.sixPiece} name="six_piece_price" value={form.six_piece_price} onChange={handleChange} error={errors.six_piece_price} symbol={currencySymbol} placeholder="0.00" />
                                </Field>
                                <Field label="Selling Price for 3 Pieces" required={isMainStore} htmlFor={ids.threePiece} error={errors.three_piece_price} hint={!isMainStore ? 'Optional' : undefined}>
                                    <MoneyInput id={ids.threePiece} name="three_piece_price" value={form.three_piece_price} onChange={handleChange} error={errors.three_piece_price} symbol={currencySymbol} placeholder="0.00" />
                                </Field>
                                <Field label="Selling Price per Piece" required htmlFor={ids.selling} error={errors.selling_price}>
                                    <MoneyInput id={ids.selling} name="selling_price" value={form.selling_price} onChange={handleChange} error={errors.selling_price} symbol={currencySymbol} placeholder="0.00" />
                                </Field>
                            </FormGrid>
                            <div className="rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-xs text-sky-900">
                                <p>
                                    Calculated cost: 1 piece = <span className="font-bold">{cartonPieces > 0 ? `${currencySymbol}${pieceCost.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` : '—'}</span>
                                    {' · '}3 pieces = <span className="font-bold">{cartonPieces > 0 ? `${currencySymbol}${threePieceCost.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` : '—'}</span>
                                    {' · '}6 pieces = <span className="font-bold">{cartonPieces > 0 ? `${currencySymbol}${sixPieceCost.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` : '—'}</span>
                                </p>
                                <p className="mt-1 text-sky-700">Carton cost ÷ pieces per carton gives the piece cost; the 3-piece and 6-piece prices are the pack prices for those units.</p>
                            </div>
                        </div>
                    ) : (
                        <FormGrid cols={3}>
                            <Field label="Cost Price" required htmlFor={ids.cost} error={errors.cost_price}>
                                <MoneyInput id={ids.cost} name="cost_price" value={form.cost_price} onChange={handleChange} error={errors.cost_price} symbol={currencySymbol} />
                            </Field>
                            <Field label="Retail Price" required htmlFor={ids.selling} error={errors.selling_price} hint="Price per piece">
                                <MoneyInput id={ids.selling} name="selling_price" value={form.selling_price} onChange={handleChange} error={errors.selling_price} symbol={currencySymbol} />
                            </Field>
                            <Field label="Wholesale Price" htmlFor={ids.wholesale} error={errors.wholesale_price} hint="Bulk price at the head office">
                                <MoneyInput id={ids.wholesale} name="wholesale_price" value={form.wholesale_price} onChange={handleChange} error={errors.wholesale_price} symbol={currencySymbol} />
                            </Field>
                        </FormGrid>
                    )}
                </FormSection>

                <FormSection title="Selling units" description="A carton product sells by one piece, three pieces or a full carton.">
                    <div className="space-y-4">
                        <label className="flex items-start gap-2 cursor-pointer">
                            <input
                                type="checkbox"
                                checked={form.sold_in_carton}
                                onChange={(e) => toggleCarton(e.target.checked)}
                                className="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary focus:ring-primary"
                            />
                            <span>
                                <span className="block text-sm font-semibold text-gray-900 dark:text-white">
                                    Sold in cartons (1 piece / 3 pieces / carton)
                                </span>
                                <span className="block text-xs text-gray-500">
                                    Stock is counted in pieces. The till offers one piece, a 3-piece pack or a full carton.
                                </span>
                            </span>
                        </label>

                        {form.sold_in_carton && (
                            <>
                                <FormGrid cols={2}>
                                    <Field label="Pieces per carton" required htmlFor={ids.piecesCarton} error={errors.pieces_per_carton}>
                                        <NumberInput
                                            id={ids.piecesCarton}
                                            name="pieces_per_carton"
                                            value={form.pieces_per_carton}
                                            onChange={handleChange}
                                            error={errors.pieces_per_carton}
                                            min="1"
                                            step="1"
                                            placeholder="e.g. 12"
                                        />
                                    </Field>
                                    <div className="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-700">
                                        <p className="font-semibold uppercase tracking-wide text-gray-500">Carton size</p>
                                        <p className="mt-1">1 carton = {cartonPieces || '—'} pieces</p>
                                        <p>Stock is counted in pieces.</p>
                                    </div>
                                </FormGrid>
                                <p className="text-xs text-gray-600 dark:text-gray-400">
                                    2 cartons of {cartonPieces || 12} adds {(cartonPieces || 12) * 2} pieces to stock.
                                </p>
                            </>
                        )}

                        {confirmCarton && form.sold_in_carton && (
                            <div className="rounded-xl border-2 border-red-300 bg-red-50 p-3 space-y-2">
                                <p className="text-sm font-bold text-red-800">Confirm the carton setup before saving</p>
                                <p className="text-xs text-red-700">
                                    1 carton = {Number(form.pieces_per_carton) || 0} pieces.
                                    Carton cost = {currencySymbol}{Number(form.carton_cost_price || 0).toLocaleString()},
                                    so 1 piece costs {cartonPieces > 0 ? `${currencySymbol}${pieceCost.toLocaleString()}` : '—'},
                                    3 pieces cost {cartonPieces > 0 ? `${currencySymbol}${threePieceCost.toLocaleString()}` : '—'},
                                    6 pieces cost {cartonPieces > 0 ? `${currencySymbol}${sixPieceCost.toLocaleString()}` : '—'}.
                                </p>
                                <p className="text-xs text-red-700">
                                    Selling: 1 piece = {currencySymbol}{Number(form.selling_price || 0).toLocaleString()},
                                    3 pieces = {currencySymbol}{Number(form.three_piece_price || 0).toLocaleString()},
                                    6 pieces = {currencySymbol}{Number(form.six_piece_price || 0).toLocaleString()},
                                    1 carton = {currencySymbol}{Number(form.carton_price || 0).toLocaleString()}.
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    <button type="button" onClick={() => setConfirmCarton(false)} className="btn-secondary text-sm px-3 py-1.5">
                                        No — let me fix it
                                    </button>
                                    <button type="button" onClick={() => { setConfirmCarton(false); save(); }} className="btn-danger text-sm px-3 py-1.5">
                                        Yes — save this carton setup
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                </FormSection>

                <FormSection title="Stock & Inventory" description="View on-hand quantities, set the minimum stock alert level, or make auditable stock adjustments.">
                    {/* Stock Overview Card */}
                    <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900 shadow-sm">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <span className="text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Current On Hand</span>
                                <div className="mt-1 flex items-baseline gap-2">
                                    <span className="text-2xl font-bold text-gray-900 dark:text-white">
                                        {Number(form.current_stock || 0).toLocaleString()}
                                    </span>
                                    <span className="text-sm font-medium text-gray-500 dark:text-gray-400">
                                        {form.unit || 'pcs'}
                                    </span>
                                </div>
                                {hasCartonBreakdown && (
                                    <p className="mt-1 text-xs text-indigo-700 dark:text-indigo-300 font-medium flex items-center gap-1.5">
                                        <Layers className="w-3.5 h-3.5" />
                                        <span>
                                            {Math.floor(Number(form.current_stock || 0) / ppc)} cartons + {Number(form.current_stock || 0) % ppc} loose pcs
                                            <span className="text-gray-400 ml-1">({ppc} pcs/ctn)</span>
                                        </span>
                                    </p>
                                )}
                            </div>

                            <div>
                                {Number(form.current_stock || 0) <= 0 ? (
                                    <span className="inline-flex items-center gap-1.5 rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-800 dark:bg-red-950/60 dark:text-red-300">
                                        <AlertTriangle className="w-3.5 h-3.5" /> Out of stock
                                    </span>
                                ) : Number(form.current_stock || 0) <= Number(form.minimum_stock || 10) ? (
                                    <span className="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                                        <AlertCircle className="w-3.5 h-3.5" /> Low stock (alert ≤ {form.minimum_stock || 10})
                                    </span>
                                ) : (
                                    <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                                        <CheckCircle2 className="w-3.5 h-3.5" /> In stock
                                    </span>
                                )}
                            </div>
                        </div>

                        <div className="mt-4 pt-3 border-t border-gray-100 dark:border-gray-800">
                            <FormGrid>
                                <Field label="Minimum Stock Alert" htmlFor={ids.minimum} error={errors.minimum_stock} hint="Alert triggers when stock drops to or below this level (default: 10)">
                                    <NumberInput id={ids.minimum} name="minimum_stock" value={form.minimum_stock} onChange={handleChange} error={errors.minimum_stock} min="0" />
                                </Field>
                            </FormGrid>
                        </div>
                    </div>

                    {/* Stock Adjustment Section */}
                    {canAdjustStock ? (
                        <div className="mt-4 rounded-xl border border-emerald-300 bg-emerald-50/70 p-4 dark:border-emerald-800 dark:bg-emerald-950/30">
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-emerald-200/80 pb-3 dark:border-emerald-800/80">
                                <div className="flex items-center gap-2">
                                    <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-600 text-white shadow-sm">
                                        <PackagePlus className="h-4 w-4" />
                                    </div>
                                    <div>
                                        <h4 className="text-sm font-bold text-emerald-950 dark:text-emerald-100">Adjust Stock</h4>
                                        <p className="text-[11px] text-emerald-800/90 dark:text-emerald-300/80">
                                            Update stock counts or record damaged/missing goods. Every adjustment creates a traceable inventory movement.
                                        </p>
                                    </div>
                                </div>

                                {/* Mode Toggle */}
                                <div className="inline-flex rounded-lg bg-white p-0.5 border border-emerald-200 dark:bg-gray-900 dark:border-emerald-900 shadow-sm text-xs font-medium">
                                    <button
                                        type="button"
                                        onClick={() => { setAdjustMode('count'); setStockError(''); setStockSuccess(''); }}
                                        className={`rounded-md px-3 py-1 transition-colors ${adjustMode === 'count' ? 'bg-emerald-600 text-white font-semibold shadow-xs' : 'text-gray-600 hover:text-gray-900 dark:text-gray-300'}`}
                                    >
                                        Physical Count
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => { setAdjustMode('delta'); setStockError(''); setStockSuccess(''); }}
                                        className={`rounded-md px-3 py-1 transition-colors ${adjustMode === 'delta' ? 'bg-emerald-600 text-white font-semibold shadow-xs' : 'text-gray-600 hover:text-gray-900 dark:text-gray-300'}`}
                                    >
                                        +/- Add or Remove
                                    </button>
                                </div>
                            </div>

                            {/* Mode Inputs */}
                            <div className="mt-4 space-y-3">
                                {adjustMode === 'count' ? (
                                    <div className="space-y-3">
                                        {hasCartonBreakdown && (
                                            <div className="rounded-lg border border-indigo-200 bg-indigo-50/70 p-3 dark:border-indigo-900 dark:bg-indigo-950/20">
                                                <p className="text-xs font-semibold text-indigo-900 dark:text-indigo-200 flex items-center gap-1.5 mb-2">
                                                    <Calculator className="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400" />
                                                    Carton Count Breakdown ({ppc} pcs per carton)
                                                </p>
                                                <div className="grid grid-cols-2 gap-3 sm:grid-cols-2">
                                                    <div>
                                                        <label className="text-[11px] font-medium text-gray-700 dark:text-gray-300">Full Cartons</label>
                                                        <NumberInput
                                                            value={cartonPacksInput}
                                                            onChange={(e) => handleCartonPacksChange(e.target.value)}
                                                            placeholder="0"
                                                            min="0"
                                                            step="1"
                                                        />
                                                    </div>
                                                    <div>
                                                        <label className="text-[11px] font-medium text-gray-700 dark:text-gray-300">Loose Pieces</label>
                                                        <NumberInput
                                                            value={loosePiecesInput}
                                                            onChange={(e) => handleLoosePiecesChange(e.target.value)}
                                                            placeholder="0"
                                                            min="0"
                                                            step="1"
                                                        />
                                                    </div>
                                                </div>
                                            </div>
                                        )}

                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            <Field
                                                label="New Physical Stock Count (Total Pieces)"
                                                htmlFor={ids.stockNewCount}
                                                hint="Count currently on hand"
                                            >
                                                <NumberInput
                                                    id={ids.stockNewCount}
                                                    value={stockNewCount}
                                                    onChange={(e) => handleNewCountChange(e.target.value)}
                                                    step="1"
                                                    min="0"
                                                    placeholder={String(form.current_stock || 0)}
                                                />
                                            </Field>

                                            <div className="flex flex-col justify-end">
                                                {calculatedDelta !== null ? (
                                                    <div className={`rounded-lg p-2.5 text-xs font-medium border ${calculatedDelta > 0 ? 'bg-emerald-100/80 border-emerald-300 text-emerald-900 dark:bg-emerald-950/40 dark:border-emerald-800 dark:text-emerald-200' : calculatedDelta < 0 ? 'bg-amber-100/80 border-amber-300 text-amber-900 dark:bg-amber-950/40 dark:border-amber-800 dark:text-amber-200' : 'bg-gray-100 border-gray-300 text-gray-700 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-300'}`}>
                                                        <span className="font-bold">
                                                            {calculatedDelta > 0 ? `+${calculatedDelta}` : calculatedDelta} {form.unit || 'pcs'}
                                                        </span>
                                                        <span className="ml-1 text-[11px]">
                                                            {calculatedDelta > 0 ? '(will be added to inventory)' : calculatedDelta < 0 ? '(will be deducted from inventory)' : '(matches current stock)'}
                                                        </span>
                                                    </div>
                                                ) : (
                                                    <p className="text-xs text-gray-500 dark:text-gray-400">
                                                        Enter what is currently physically counted on the shelf.
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                ) : (
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <Field
                                            label="Stock Change (+/-)"
                                            htmlFor={ids.stockChange}
                                            hint="Positive to add (e.g. 10), negative to remove (e.g. -3)"
                                        >
                                            <NumberInput
                                                id={ids.stockChange}
                                                value={stockChange}
                                                onChange={(e) => { setStockChange(e.target.value); setStockError(''); setStockSuccess(''); }}
                                                step="1"
                                                placeholder="e.g. +10 or -3"
                                            />
                                        </Field>

                                        <div className="flex flex-col justify-end">
                                            {projectedStock !== null ? (
                                                <div className={`rounded-lg p-2.5 text-xs font-medium border ${projectedStock >= 0 ? 'bg-emerald-100/80 border-emerald-300 text-emerald-900 dark:bg-emerald-950/40 dark:border-emerald-800 dark:text-emerald-200' : 'bg-red-100/80 border-red-300 text-red-900 dark:bg-red-950/40 dark:border-red-800 dark:text-red-200'}`}>
                                                    <span className="font-bold">Resulting Stock: {projectedStock} {form.unit || 'pcs'}</span>
                                                    <span className="ml-1 text-[11px]">
                                                        ({calculatedDelta > 0 ? `+${calculatedDelta}` : calculatedDelta} change)
                                                    </span>
                                                </div>
                                            ) : (
                                                <p className="text-xs text-gray-500 dark:text-gray-400">
                                                    Enter quantity to add (+) or subtract (-).
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                )}

                                {/* Reason & Type Selection */}
                                <div className="space-y-2 pt-2">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span className="text-[11px] font-semibold text-gray-700 dark:text-gray-300 mr-1">Quick Reasons:</span>
                                        {REASON_PRESETS.map((p) => {
                                            const isSelected = stockType === p.type && stockReason === p.reason;
                                            return (
                                                <button
                                                    key={p.label}
                                                    type="button"
                                                    onClick={() => {
                                                        setStockType(p.type);
                                                        setStockReason(p.reason);
                                                        setStockError('');
                                                    }}
                                                    className={`rounded-full px-2.5 py-0.5 text-[11px] font-medium transition-colors border ${isSelected ? 'bg-emerald-700 text-white border-emerald-800 shadow-xs' : 'bg-white text-gray-700 border-gray-300 hover:bg-emerald-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-700'}`}
                                                >
                                                    {p.label}
                                                </button>
                                            );
                                        })}
                                    </div>

                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-[140px_1fr_auto] sm:items-end">
                                        <Field label="Adjustment Type" hint="Category in log">
                                            <SelectInput value={stockType} onChange={(e) => setStockType(e.target.value)}>
                                                <option value="correction">Correction</option>
                                                <option value="damaged">Damaged</option>
                                                <option value="lost">Lost / Missing</option>
                                                <option value="found">Found / Excess</option>
                                            </SelectInput>
                                        </Field>

                                        <Field label="Reason Note" required htmlFor={ids.stockReason} hint="Audit description">
                                            <TextInput
                                                id={ids.stockReason}
                                                value={stockReason}
                                                onChange={(e) => { setStockReason(e.target.value); setStockError(''); }}
                                                placeholder="e.g. Physical count correction"
                                            />
                                        </Field>

                                        <button
                                            type="button"
                                            onClick={adjustStock}
                                            disabled={stockSaving || calculatedDelta === null || calculatedDelta === 0}
                                            className="btn-primary flex items-center justify-center gap-2 whitespace-nowrap disabled:opacity-50 h-10 px-4"
                                        >
                                            {stockSaving ? <Loader2 className="h-4 w-4 animate-spin" /> : <PackagePlus className="h-4 w-4" />}
                                            {stockSaving ? 'Adjusting...' : 'Apply Stock Adjustment'}
                                        </button>
                                    </div>
                                </div>
                            </div>

                            {stockError && (
                                <div className="mt-3 flex items-center gap-2 rounded-lg border border-red-200 bg-red-50 p-2.5 text-xs font-medium text-red-800 dark:border-red-900/50 dark:bg-red-950/30 dark:text-red-300" role="alert">
                                    <AlertCircle className="h-4 w-4 shrink-0 text-red-600 dark:text-red-400" />
                                    <span>{stockError}</span>
                                </div>
                            )}

                            {stockSuccess && (
                                <div className="mt-3 flex items-center gap-2 rounded-lg border border-emerald-300 bg-emerald-100/90 p-2.5 text-xs font-semibold text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200" role="status">
                                    <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-700 dark:text-emerald-400" />
                                    <span>{stockSuccess}</span>
                                </div>
                            )}
                        </div>
                    ) : (
                        <p className="mt-4 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-600 dark:border-gray-700 dark:bg-gray-800/60 dark:text-gray-300">
                            You can edit the product, but stock adjustments need the inventory permission. Ask an administrator to adjust stock if it is wrong.
                        </p>
                    )}
                </FormSection>

                <FormActions>
                    <button type="button" onClick={() => navigate('/products')} className="btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" disabled={saving} className="btn-primary">
                        {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                        {saving ? 'Saving...' : 'Update Product'}
                    </button>
                </FormActions>
            </form>
        </div>
    );
};

export default ProductEdit;
