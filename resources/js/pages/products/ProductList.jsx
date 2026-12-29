import React, { useState, useEffect } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import api from '../../services/api';
import DataTable, { extractRows } from '../../components/DataTable';
import Modal from '../../components/Modal';
import { Field, FormError, TextInput, NumberInput, SelectInput, TextAreaInput, MoneyInput } from '../../components/FormField';
import { formatCurrency } from '../../utils/helpers';
import { useSettings } from '../../context/SettingsContext';
import { useAuth } from '../../context/AuthContext';
import { Plus, Trash2, Edit, Package, Save, Loader2, Boxes, Tags, PackagePlus, ExternalLink, CheckCircle2, AlertCircle } from 'lucide-react';
import ConfirmDialog from '../../components/ConfirmDialog';
import { useToast } from '../../context/ToastContext';
import ExportButtons from '../../components/ExportButtons';
import { UNIT_OPTIONS, unitShort, isBulkUnit, isCartonProduct } from '../../utils/units';

const emptyForm = {
    name: '', sku: '', model: '', compatibility: '', description: '',
    category_id: '',
    cost_price: '', carton_cost_price: '', selling_price: '', wholesale_price: '', minimum_selling_price: '',
    three_piece_price: '', six_piece_price: '', carton_price: '', pieces_per_carton: '', sold_in_carton: false,
    current_stock: 0, minimum_stock: 10, unit: 'pcs',
    status: 'active', has_variations: false, track_serial_numbers: false, track_expiry: false,
};

const ProductList = () => {
    const { currencySymbol } = useSettings();
    const { hasPermission, user } = useAuth();
    const isMainStore = Boolean(
        user?.is_main_store
        || (user?.roles?.some((r) => (typeof r === 'string' ? r === 'admin' : r?.name === 'admin')) && !user?.branch_id)
    );
    const canCreate = hasPermission('products.create');
    const canEdit = hasPermission('products.edit');
    const canDelete = hasPermission('products.delete');
    const canAdjustStock = hasPermission('inventory.adjust') || hasPermission('products.edit');
    const canSetBranchPrices = hasPermission('branches.manage');
    const navigate = useNavigate();
    const [searchParams, setSearchParams] = useSearchParams();
    // The dashboard stock alert cards link here with a stock filter applied.
    const stockStatus = searchParams.get('stock_status') || '';
    const [products, setProducts] = useState([]);
    const [categories, setCategories] = useState([]);
    const [loading, setLoading] = useState(true);
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [deleteId, setDeleteId] = useState(null);
    const [form, setForm] = useState(emptyForm);
    const [showDescription, setShowDescription] = useState(false);
    const [saving, setSaving] = useState(false);
    const [formError, setFormError] = useState('');
    const [errors, setErrors] = useState({});
    const [confirmBulkUnit, setConfirmBulkUnit] = useState(false);
    const [confirmCarton, setConfirmCarton] = useState(false);
    const [quickAdjustOpen, setQuickAdjustOpen] = useState(false);
    const [adjustChange, setAdjustChange] = useState('');
    const [adjustType, setAdjustType] = useState('correction');
    const [adjustReason, setAdjustReason] = useState('Physical count correction');
    const [adjustSaving, setAdjustSaving] = useState(false);
    const [adjustError, setAdjustError] = useState('');
    const [adjustSuccess, setAdjustSuccess] = useState('');
    const { toast } = useToast();

    const cur = (v) => formatCurrency(v, currencySymbol);

    const load = () => {
        setLoading(true);
        api.get('/products', { params: { per_page: 200, stock_status: stockStatus || undefined } }).then(res => {
            setProducts(extractRows(res.data?.data || res.data));
        }).catch(() => {}).finally(() => setLoading(false));
    };

    const loadOptions = () => {
        // These lists only feed the add/edit form, so they are only needed by
        // users who can actually create or edit a product.
        api.get('/categories', { params: { per_page: 100 } }).then(res => setCategories(extractRows(res.data?.data || res.data))).catch(() => {});
    };

    useEffect(() => { load(); }, [stockStatus]);
    useEffect(() => {
        if (canCreate || canEdit) loadOptions();
    }, [canCreate, canEdit]);

    const openAdd = () => {
        setEditing(null);
        setForm(emptyForm);
        setShowDescription(false);
        setConfirmBulkUnit(false);
        setConfirmCarton(false);
        setErrors({});
        setFormError('');
        setQuickAdjustOpen(false);
        setAdjustError('');
        setAdjustSuccess('');
        setShowModal(true);
    };

    const openEdit = (row) => {
        setEditing(row);
        setForm({
            name: row.name || '', sku: row.sku || '', model: row.model || '', compatibility: row.compatibility || '', description: row.description || '',
            category_id: row.category_id || '',
            cost_price: row.cost_price ?? '', carton_cost_price: row.carton_cost_price ?? '', selling_price: row.selling_price ?? '', wholesale_price: row.wholesale_price ?? '', minimum_selling_price: row.minimum_selling_price ?? '',
            three_piece_price: row.three_piece_price ?? '', six_piece_price: row.six_piece_price ?? '', carton_price: row.carton_price ?? '', pieces_per_carton: row.pieces_per_carton ?? '',
            sold_in_carton: isCartonProduct(row),
            current_stock: row.current_stock ?? 0, minimum_stock: row.minimum_stock ?? 10, unit: row.unit || 'pcs',
            status: row.status || 'active', has_variations: !!row.has_variations, track_serial_numbers: !!row.track_serial_numbers, track_expiry: !!row.track_expiry,
        });
        setShowDescription(!!row.description);
        setConfirmBulkUnit(false);
        setConfirmCarton(false);
        setErrors({});
        setFormError('');
        setQuickAdjustOpen(false);
        setAdjustChange('');
        setAdjustReason('Physical count correction');
        setAdjustType('correction');
        setAdjustError('');
        setAdjustSuccess('');
        setShowModal(true);
    };

    const handleQuickAdjust = async () => {
        if (!editing) return;
        setAdjustError('');
        setAdjustSuccess('');

        const change = Number(adjustChange);
        if (!adjustChange || !Number.isInteger(change) || change === 0) {
            setAdjustError('Enter a whole number (+ to add, - to remove).');
            return;
        }

        if (!adjustReason.trim()) {
            setAdjustError('Enter an adjustment reason for inventory logs.');
            return;
        }

        if (Number(form.current_stock) + change < 0) {
            setAdjustError(`Cannot reduce below zero. Current stock is ${form.current_stock}.`);
            return;
        }

        setAdjustSaving(true);
        try {
            const res = await api.post('/inventory/adjust', {
                product_id: editing.id,
                quantity_change: change,
                type: adjustType,
                reason: adjustReason.trim(),
            });

            const newStock = res.data?.data?.new_quantity ?? (Number(form.current_stock) + change);
            setForm(prev => ({ ...prev, current_stock: newStock }));
            setAdjustChange('');
            setAdjustSuccess(`Stock updated to ${newStock} ${form.unit || 'pcs'}`);
            toast({
                title: 'Stock adjusted',
                description: `${editing.name} is now ${newStock} ${form.unit || 'pcs'}`,
                type: 'success',
            });
            load();
        } catch (err) {
            const msg = err.response?.data?.message || Object.values(err.response?.data?.errors || {})?.[0]?.[0] || 'Adjustment failed.';
            setAdjustError(msg);
        } finally {
            setAdjustSaving(false);
        }
    };

    const set = (key) => (e) => setForm(f => ({ ...f, [key]: e.target.type === 'checkbox' ? e.target.checked : e.target.value }));

    const toggleCarton = (checked) => {
        setForm(f => ({
            ...f,
            sold_in_carton: checked,
            unit: checked ? 'pcs' : f.unit,
            ...(checked ? {} : { pieces_per_carton: '', three_piece_price: '', six_piece_price: '', carton_price: '', carton_cost_price: '' }),
        }));
        setConfirmBulkUnit(false);
        setConfirmCarton(false);
    };

    // The administrator types the carton cost and the carton size; the piece
    // and 3-piece costs are derived from them and update as the fields change.
    const cartonPieces = Number(form.pieces_per_carton) || 0;
    const cartonCost = Number(form.carton_cost_price) || 0;
    const pieceCost = cartonPieces > 0 ? cartonCost / cartonPieces : 0;
    const threePieceCost = pieceCost * 3;
    const sixPieceCost = pieceCost * 6;

    /**
     * What a price earns over the cost, shown as the price is typed so the
     * margin is visible before the product is saved.
     */
    const marginOf = (price, costOverride) => {
        const cost = costOverride ?? (form.sold_in_carton ? pieceCost : Number(form.cost_price));
        const value = Number(price);

        if (!cost || !value || value <= 0) return null;

        const amount = value - cost;
        return `${cur(amount)} (${Math.round((amount / cost) * 100)}%)`;
    };

    const handleSave = () => {
        setFormError('');
        setErrors({});

        const nextErrors = {};
        if (!form.name.trim()) nextErrors.name = 'Give the product a name.';
        if (!form.sold_in_carton && (form.cost_price === '' || Number(form.cost_price) < 0)) {
            nextErrors.cost_price = 'Enter the cost price.';
        }
        if (form.selling_price === '' || Number(form.selling_price) < 0) nextErrors.selling_price = 'Enter the selling price.';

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
        }

        if (Object.keys(nextErrors).length) {
            setErrors(nextErrors);
            setFormError('Please correct the highlighted fields.');
            return;
        }

        // A carton product changes how stock is counted, so the person saving
        // it confirms the size and all three prices first. Editing an existing
        // carton product only changes prices, so it does not ask again.
        const needsCartonConfirmation = form.sold_in_carton
            && (!editing || !isCartonProduct(editing));

        if (needsCartonConfirmation && !confirmCarton) {
            setConfirmCarton(true);
            return;
        }

        // A brand-new product priced per carton/pack/crate is the classic way
        // money quietly leaves the till, so the cashier must confirm the unit
        // once before it can be saved.
        if (!form.sold_in_carton && !editing && isBulkUnit(form.unit) && !confirmBulkUnit) {
            setConfirmBulkUnit(true);
            return;
        }

        performSave();
    };

    const performSave = async () => {
        setSaving(true);
        const payload = { ...form };
        delete payload.sold_in_carton;

        if (form.sold_in_carton) {
            const pieces = Number(form.pieces_per_carton);
            const resolvedCartonCost = form.carton_cost_price !== ''
                ? Number(form.carton_cost_price)
                : Number(((Number(form.cost_price) || 0) * Math.max(1, pieces)).toFixed(2));
            payload.unit = 'pcs';
            payload.pieces_per_carton = pieces;
            payload.carton_cost_price = resolvedCartonCost;
            // The backend derives this again; sending it keeps older clients
            // and reports that read the per-piece cost consistent.
            payload.cost_price = Number((resolvedCartonCost / Math.max(1, pieces)).toFixed(2));
            payload.three_piece_price = form.three_piece_price === '' || Number(form.three_piece_price) <= 0 ? null : Number(form.three_piece_price);
            payload.six_piece_price = form.six_piece_price === '' || Number(form.six_piece_price) <= 0 ? null : Number(form.six_piece_price);
            payload.carton_price = form.carton_price === '' || Number(form.carton_price) <= 0 ? null : Number(form.carton_price);
        } else {
            payload.pieces_per_carton = form.pieces_per_carton ? Number(form.pieces_per_carton) : null;
            payload.carton_cost_price = null;
            payload.three_piece_price = null;
            payload.six_piece_price = null;
            payload.carton_price = null;
        }

        if (editing) {
            delete payload.current_stock;
        }
        try {
            if (editing) await api.put(`/products/${editing.id}`, payload);
            else await api.post('/products', payload);
            toast({ title: 'Success', description: editing ? 'Product updated' : 'Product created', type: 'success' });
            setShowModal(false);
            setErrors({});
            setFormError('');
            setConfirmBulkUnit(false);
            setConfirmCarton(false);
            load();
        } catch (err) {
            const e = err.response?.data?.errors || {};
            setErrors(e);
            setFormError(Object.values(e)[0]?.[0] || err.response?.data?.message || 'Failed to save the product.');
        }
        setSaving(false);
    };

    const handleDelete = async () => {
        try { await api.delete(`/products/${deleteId}`); toast({ title: 'Deleted', type: 'success' }); load(); }
        catch (err) { toast({ title: 'Error', description: err.response?.data?.message || 'Delete failed', type: 'error' }); }
        setDeleteId(null);
    };

    const columns = [
        { key: 'name', label: 'Product Name', truncate: 180, render: (row) => (
            <div className="min-w-0">
                <p className="font-medium text-gray-900 dark:text-white truncate">{row.name}</p>
                <p className="text-xs text-gray-500">{row.sku || 'No SKU'}</p>
            </div>
        )},
        { key: 'category', label: 'Category', truncate: 110, render: (row) => row.category?.name || '-' },
        { key: 'brand', label: 'Brand', truncate: 120, hideBelow: 'lg', render: (row) => row.brand?.name || '-' },
        { key: 'description', label: 'Description', truncate: 220, hideBelow: 'xl', render: (row) => row.description || '—' },
        { key: 'selling_price', label: 'Prices', render: (row) => {
            if (isCartonProduct(row)) {
                const packParts = [
                    Number(row.three_piece_price) > 0 ? `3 pcs ${cur(row.three_piece_price)}` : null,
                    Number(row.six_piece_price) > 0 ? `6 pcs ${cur(row.six_piece_price)}` : null,
                ].filter(Boolean);

                return (
                    <div className="leading-tight">
                        <p className="font-medium">{cur(row.selling_price)} <span className="text-[10px] text-gray-500">/ pc</span></p>
                        {packParts.length > 0 && (
                            <p className="text-xs text-gray-500">{packParts.join(' · ')}</p>
                        )}
                        {Number(row.carton_price) > 0 && (
                            <p className="text-xs text-gray-500">Carton {cur(row.carton_price)}</p>
                        )}
                        {row.carton_cost_price != null && (
                            <p className="text-[10px] text-gray-400">Carton cost {cur(row.carton_cost_price)}</p>
                        )}
                    </div>
                );
            }

            return (
                <div className="leading-tight">
                    <p className="font-medium">{cur(row.selling_price)}</p>
                    <p className="text-xs text-gray-500">
                        {Number(row.wholesale_price) > 0 ? `Wholesale ${cur(row.wholesale_price)}` : 'No wholesale price'}
                    </p>
                </div>
            );
        }},
        { key: 'current_stock', label: 'Stock', render: (row) => {
            const s = row.current_stock ?? 0;
            const min = row.minimum_stock ?? 0;
            const cls = s <= 0 ? 'text-red-600 font-semibold' : (min > 0 && s <= min ? 'text-amber-600 font-semibold' : 'text-gray-700 dark:text-gray-300');

            if (isCartonProduct(row)) {
                const cartons = Math.floor(s / Number(row.pieces_per_carton || 1));
                return (
                    <span className={`text-sm ${cls}`}>
                        {s} pcs <span className="text-xs font-normal text-gray-500">({cartons} cartons)</span>
                    </span>
                );
            }

            return <span className={`text-sm ${cls}`}>{s} {row.unit || 'pcs'}</span>;
        }},
        { key: 'status', label: 'Status', render: (row) => (
            <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${row.status === 'active' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400'}`}>{row.status}</span>
        )},
        { key: 'actions', label: 'Actions', sticky: true, render: (row) => (
            <div className="flex gap-1">
                {canAdjustStock && (
                    <button
                        onClick={() => navigate(`/inventory?product=${row.id}`)}
                        title="Add or remove stock for this product"
                        className="p-1.5 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-950/30 text-emerald-600 dark:text-emerald-400 transition-colors"
                    >
                        <Boxes className="w-4 h-4" />
                    </button>
                )}
                {canSetBranchPrices && (
                    <button
                        onClick={() => navigate(`/products/${row.id}/branch-prices`)}
                        title="Set prices for every branch"
                        className="p-1.5 rounded-lg hover:bg-indigo-50 dark:hover:bg-indigo-950/30 text-indigo-600 dark:text-indigo-400 transition-colors"
                    >
                        <Tags className="w-4 h-4" />
                    </button>
                )}
                {canEdit && (
                    <button onClick={() => openEdit(row)} title="Edit product" className="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition-colors"><Edit className="w-4 h-4" /></button>
                )}
                {canDelete && (
                    <button onClick={() => setDeleteId(row.id)} title="Delete product" className="p-1.5 rounded-lg hover:bg-red-50 dark:hover:bg-red-950/30 text-red-500 transition-colors"><Trash2 className="w-4 h-4" /></button>
                )}
            </div>
        )},
    ];

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div className="min-w-0">
                    <h1 className="text-xl sm:text-2xl font-bold tracking-tight">Products</h1>
                    <p className="text-gray-500 text-sm mt-0.5">Manage inventory items and pricing</p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <ExportButtons endpoint="/products/export" params={{ stock_status: stockStatus || undefined }} />
                    {canCreate && (
                        <button onClick={openAdd} className="btn-primary flex items-center gap-2 text-sm shadow-sm"><Plus className="w-4 h-4" /> Add Product</button>
                    )}
                </div>
            </div>

            {stockStatus && (
                <div className="flex items-center gap-2 text-sm">
                    <span className="px-2.5 py-1 rounded-full bg-amber-100 text-amber-700 font-medium">
                        {stockStatus === 'out_of_stock' ? 'Showing out of stock products' : stockStatus === 'low_stock' ? 'Showing low stock products' : `Showing ${stockStatus.replace(/_/g, ' ')} products`}
                    </span>
                    <button onClick={() => setSearchParams({})} className="text-primary hover:underline">Show all products</button>
                </div>
            )}

            <DataTable
                columns={columns}
                data={products}
                loading={loading}
                searchPlaceholder="Search by name, SKU or barcode..."
                onSearch={(term, cfg) => api.get('/products', cfg)}
                onSearchParams={stockStatus ? { stock_status: stockStatus } : undefined}
                rowsPerPage={15}
            />

            {/* Compact product form: everything needed to save fits on one screen. */}
            <Modal
                open={showModal}
                onClose={() => setShowModal(false)}
                title={editing ? 'Edit Product' : 'Add Product'}
                subtitle={editing ? `Update ${editing.name}` : 'Name, price and stock — all on one screen.'}
                size="xl"
                icon={Package}
                footer={
                    <>
                        <button onClick={() => setShowModal(false)} className="btn-secondary text-sm py-2 px-4">Cancel</button>
                        <button onClick={handleSave} disabled={saving} className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50 shadow-sm">
                            {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                            {saving ? 'Saving...' : (editing ? 'Update Product' : 'Save Product')}
                        </button>
                    </>
                }
            >
                <div className="space-y-3 text-sm">
                    <FormError>{formError}</FormError>

                    <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <Field label="Product Name" required error={errors.name} className="sm:col-span-2">
                            <TextInput value={form.name} onChange={set('name')} error={errors.name} placeholder="e.g. Heineken 60cl Bottle" />
                        </Field>
                        <Field label="SKU / Barcode" hint="Auto if empty">
                            <TextInput value={form.sku} onChange={set('sku')} placeholder="CHG-20W" />
                        </Field>
                        <Field label="Category" error={errors.category_id}>
                            <SelectInput value={form.category_id} onChange={set('category_id')} error={errors.category_id}>
                                <option value="">Select</option>
                                {categories.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </SelectInput>
                        </Field>
                    </div>

                    <label className="flex items-center justify-between gap-3 rounded-xl border border-border bg-zinc-50/70 px-3 py-2 cursor-pointer">
                        <span className="min-w-0">
                            <span className="block text-[12.5px] font-semibold text-gray-900 dark:text-white">
                                Sold in cartons / packs?
                            </span>
                            <span className="block text-[11px] text-gray-500">
                                {isMainStore
                                    ? 'Set a price for a full carton, 6 pieces, 3 pieces and 1 piece.'
                                    : 'Enable carton or pack sales for this branch. Any unit you price here becomes available to your cashiers.'}
                            </span>
                        </span>
                        <input
                            type="checkbox"
                            checked={form.sold_in_carton}
                            onChange={(e) => toggleCarton(e.target.checked)}
                            className="h-4 w-4 shrink-0 rounded border-gray-300 text-primary focus:ring-primary"
                        />
                    </label>

                    {form.sold_in_carton ? (
                        <div className="space-y-3">
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <Field label="Pieces per carton" required error={errors.pieces_per_carton}>
                                    <NumberInput min="1" step="1" value={form.pieces_per_carton} onChange={set('pieces_per_carton')} error={errors.pieces_per_carton} placeholder="e.g. 12" />
                                </Field>
                                <Field label="Carton cost" required={isMainStore} error={errors.carton_cost_price} hint={!isMainStore && form.cost_price !== '' ? 'Optional — defaults from piece cost' : undefined}>
                                    <MoneyInput value={form.carton_cost_price} onChange={set('carton_cost_price')} error={errors.carton_cost_price} symbol={currencySymbol} placeholder="0.00" />
                                </Field>
                                <div className="rounded-xl border border-sky-200 bg-sky-50 px-3 py-2">
                                    <p className="text-[10px] font-bold uppercase tracking-wide text-sky-800">Calculated cost</p>
                                    <div className="mt-1 grid grid-cols-3 gap-1 text-center">
                                        {[
                                            ['1 pc', pieceCost],
                                            ['3 pcs', threePieceCost],
                                            ['6 pcs', sixPieceCost],
                                        ].map(([label, value]) => (
                                            <div key={label}>
                                                <p className="text-[10px] text-sky-700">{label}</p>
                                                <p className="text-[11.5px] font-bold text-sky-950">{cartonPieces > 0 ? cur(value) : '—'}</p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            </div>

                            <div>
                                <div className="mb-1.5 flex items-center justify-between gap-2">
                                    <p className="text-[10.5px] font-bold uppercase tracking-wide text-gray-500">
                                        {isMainStore ? 'Selling price for every unit' : 'Selling prices (cashiers can sell any priced unit)'}
                                    </p>
                                    <p className="text-[10.5px] text-gray-500">Stock is counted in pieces</p>
                                </div>
                                <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                    {[
                                        { key: 'carton_price', label: '1 carton', hint: `${cartonPieces || '—'} pcs`, cost: cartonCost, required: isMainStore },
                                        { key: 'six_piece_price', label: '6 pieces', hint: isMainStore ? '6 pcs' : 'optional', cost: sixPieceCost, required: isMainStore },
                                        { key: 'three_piece_price', label: '3 pieces', hint: isMainStore ? '3 pcs' : 'optional', cost: threePieceCost, required: isMainStore },
                                        { key: 'selling_price', label: '1 piece', hint: 'retail', cost: pieceCost, required: true },
                                    ].map((tier) => (
                                        <div key={tier.key} className="rounded-xl border border-border bg-white p-2.5">
                                            <Field
                                                label={tier.label}
                                                required={tier.required}
                                                error={errors[tier.key]}
                                                hint={marginOf(form[tier.key], tier.cost)
                                                    ? `Margin ${marginOf(form[tier.key], tier.cost)}`
                                                    : `Cost ${cartonPieces > 0 ? cur(tier.cost) : '—'} · ${tier.hint}`}
                                            >
                                                <MoneyInput
                                                    value={form[tier.key]}
                                                    onChange={set(tier.key)}
                                                    error={errors[tier.key]}
                                                    symbol={currencySymbol}
                                                    placeholder="0.00"
                                                />
                                            </Field>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <Field label="Cost price" required error={errors.cost_price}>
                                <MoneyInput value={form.cost_price} onChange={set('cost_price')} error={errors.cost_price} symbol={currencySymbol} placeholder="0.00" />
                            </Field>
                            <Field
                                label="Retail price"
                                required
                                error={errors.selling_price}
                                hint={marginOf(form.selling_price) ? `Margin ${marginOf(form.selling_price)}` : 'Price per piece'}
                            >
                                <MoneyInput value={form.selling_price} onChange={set('selling_price')} error={errors.selling_price} symbol={currencySymbol} placeholder="0.00" />
                            </Field>
                            <Field label="Wholesale price" error={errors.wholesale_price} hint={marginOf(form.wholesale_price) ? `Wholesale margin ${marginOf(form.wholesale_price)}` : 'Optional bulk price'}>
                                <MoneyInput value={form.wholesale_price} onChange={set('wholesale_price')} error={errors.wholesale_price} symbol={currencySymbol} placeholder="0.00" />
                            </Field>
                        </div>
                    )}

                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <Field label={form.sold_in_carton ? 'Initial stock (pieces)' : 'Initial stock'} hint={editing ? 'Locked' : 'Starting qty'}>
                            <NumberInput min="0" value={form.current_stock} onChange={set('current_stock')} disabled={editing} />
                        </Field>
                        <Field label="Minimum stock" hint="Alert below this">
                            <NumberInput min="0" value={form.minimum_stock} onChange={set('minimum_stock')} />
                        </Field>
                        {form.sold_in_carton ? (
                            <Field label="Unit" hint="Carton products stock pieces">
                                <TextInput value="Pieces (pcs)" disabled />
                            </Field>
                        ) : (
                            <Field label="Unit" hint={isBulkUnit(form.unit) ? 'Prices apply to the WHOLE group' : 'Sold per'}>
                                <SelectInput value={form.unit} onChange={set('unit')}>
                                    {UNIT_OPTIONS.map((u) => (
                                        <option key={u.value} value={u.value}>{u.label}</option>
                                    ))}
                                </SelectInput>
                            </Field>
                        )}
                        <Field label="Status">
                            <SelectInput value={form.status} onChange={set('status')}>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </SelectInput>
                        </Field>
                    </div>

                    {editing && canAdjustStock && (
                        <div className="rounded-xl border border-emerald-300 bg-emerald-50/70 p-3.5 dark:border-emerald-900/60 dark:bg-emerald-950/20">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <PackagePlus className="h-4 w-4 text-emerald-700 dark:text-emerald-400" />
                                    <div>
                                        <span className="text-xs font-bold text-emerald-950 dark:text-emerald-100">
                                            Stock on Hand: {form.current_stock} {form.unit || 'pcs'}
                                        </span>
                                        <span className="text-[11px] text-emerald-800/80 dark:text-emerald-300/80 ml-2">
                                            (Audit-logged stock adjustment)
                                        </span>
                                    </div>
                                </div>
                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => setQuickAdjustOpen(prev => !prev)}
                                        className="rounded-lg bg-emerald-700 px-2.5 py-1 text-xs font-semibold text-white shadow-xs hover:bg-emerald-800 transition-colors"
                                    >
                                        {quickAdjustOpen ? 'Hide Adjuster' : 'Adjust Stock'}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => navigate(`/products/${editing.id}/edit`)}
                                        className="inline-flex items-center gap-1 text-xs font-medium text-emerald-800 underline hover:text-emerald-950 dark:text-emerald-300"
                                        title="Open full product edit page with carton breakdown calculator"
                                    >
                                        Full Page <ExternalLink className="h-3 w-3" />
                                    </button>
                                </div>
                            </div>

                            {quickAdjustOpen && (
                                <div className="mt-3 pt-3 border-t border-emerald-200/80 dark:border-emerald-900/60 space-y-3">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span className="text-[10.5px] font-semibold text-gray-700 dark:text-gray-300 mr-1">Quick Reasons:</span>
                                        {[
                                            { label: 'Physical count', type: 'correction', reason: 'Physical count correction' },
                                            { label: 'Restock', type: 'correction', reason: 'Restock / new delivery' },
                                            { label: 'Damaged', type: 'damaged', reason: 'Damaged goods write-off' },
                                            { label: 'Missing', type: 'lost', reason: 'Missing stock' },
                                            { label: 'Found', type: 'found', reason: 'Found stock' },
                                        ].map(r => (
                                            <button
                                                key={r.label}
                                                type="button"
                                                onClick={() => { setAdjustType(r.type); setAdjustReason(r.reason); }}
                                                className={`rounded-full px-2 py-0.5 text-[10.5px] font-medium border ${adjustType === r.type && adjustReason === r.reason ? 'bg-emerald-700 text-white border-emerald-800' : 'bg-white text-gray-700 border-gray-300 hover:bg-emerald-50 dark:bg-gray-800 dark:text-gray-200'}`}
                                            >
                                                {r.label}
                                            </button>
                                        ))}
                                    </div>

                                    <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-[130px_1fr_auto] sm:items-end">
                                        <Field
                                            label="Change (+/-)"
                                            hint={adjustChange && Number(adjustChange) !== 0 ? `New: ${Number(form.current_stock) + Number(adjustChange)} ${form.unit || 'pcs'}` : 'e.g. +10 or -3'}
                                        >
                                            <NumberInput
                                                value={adjustChange}
                                                onChange={(e) => { setAdjustChange(e.target.value); setAdjustError(''); setAdjustSuccess(''); }}
                                                placeholder="0"
                                                step="1"
                                            />
                                        </Field>
                                        <Field label="Reason Note" hint="Audit log reason">
                                            <TextInput
                                                value={adjustReason}
                                                onChange={(e) => { setAdjustReason(e.target.value); setAdjustError(''); }}
                                                placeholder="e.g. Stock count correction"
                                            />
                                        </Field>
                                        <button
                                            type="button"
                                            onClick={handleQuickAdjust}
                                            disabled={adjustSaving || !adjustChange || Number(adjustChange) === 0}
                                            className="btn-primary flex items-center justify-center gap-1.5 whitespace-nowrap disabled:opacity-50 h-9 px-3 text-xs"
                                        >
                                            {adjustSaving ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <PackagePlus className="h-3.5 w-3.5" />}
                                            {adjustSaving ? 'Applying...' : 'Apply Stock'}
                                        </button>
                                    </div>

                                    {adjustError && (
                                        <div className="flex items-center gap-1.5 text-xs font-medium text-red-700 dark:text-red-400">
                                            <AlertCircle className="h-3.5 w-3.5 shrink-0" />
                                            <span>{adjustError}</span>
                                        </div>
                                    )}
                                    {adjustSuccess && (
                                        <div className="flex items-center gap-1.5 text-xs font-semibold text-emerald-800 dark:text-emerald-300">
                                            <CheckCircle2 className="h-3.5 w-3.5 shrink-0" />
                                            <span>{adjustSuccess}</span>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    )}

                    {!form.sold_in_carton && isBulkUnit(form.unit) && (
                        <p className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] font-medium text-amber-900">
                            This product is sold by the <span className="font-bold uppercase">{unitShort(form.unit)}</span>, so every price above means <span className="font-bold">per {unitShort(form.unit)}</span>, not per bottle or can.
                        </p>
                    )}

                    {!form.sold_in_carton && confirmBulkUnit && (
                        <div className="rounded-xl border-2 border-red-300 bg-red-50 p-3 space-y-2">
                            <p className="text-[12px] font-bold text-red-800">
                                Is the price really per {unitShort(form.unit).toUpperCase()}, not per bottle or can?
                            </p>
                            <p className="text-[11px] text-red-700">
                                Stock and every price will be recorded as ONE {unitShort(form.unit)}. If you meant a single unit, cancel and choose "Piece / Bottle / Can (each)".
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <button type="button" onClick={() => { setConfirmBulkUnit(false); performSave(); }} className="btn-danger text-sm px-3 py-1.5">
                                    Yes — priced per {unitShort(form.unit)}
                                </button>
                                <button type="button" onClick={() => setConfirmBulkUnit(false)} className="btn-secondary text-sm px-3 py-1.5">
                                    No — let me fix it
                                </button>
                            </div>
                        </div>
                    )}

                    {confirmCarton && form.sold_in_carton && (
                        <div className="rounded-xl border-2 border-red-300 bg-red-50 p-3 space-y-2">
                            <p className="text-[12px] font-bold text-red-800">Confirm the carton setup before saving</p>
                            <p className="text-[11px] text-red-700">
                                1 carton = {Number(form.pieces_per_carton) || 0} pieces. Carton cost {cur(form.carton_cost_price)}.
                                Selling: 1 piece {cur(form.selling_price)}, 3 pieces {cur(form.three_piece_price)}, 6 pieces {cur(form.six_piece_price)}, 1 carton {cur(form.carton_price)}.
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <button type="button" onClick={() => { setConfirmCarton(false); performSave(); }} className="btn-danger text-sm px-3 py-1.5">
                                    Yes — save this carton setup
                                </button>
                                <button type="button" onClick={() => setConfirmCarton(false)} className="btn-secondary text-sm px-3 py-1.5">
                                    No — let me fix it
                                </button>
                            </div>
                        </div>
                    )}

                    {showDescription ? (
                        <Field label="Description" error={errors.description} hint="Optional. Appears on the product list and receipt.">
                            <TextAreaInput value={form.description} onChange={set('description')} error={errors.description} rows={2} placeholder="e.g. Smooth Nigerian pale lager in a 60cl returnable bottle" />
                        </Field>
                    ) : (
                        <button
                            type="button"
                            onClick={() => setShowDescription(true)}
                            className="text-[12px] font-medium text-primary hover:underline self-start"
                        >
                            + Add a description (optional)
                        </button>
                    )}
                </div>
            </Modal>


            <ConfirmDialog isOpen={!!deleteId} onClose={() => setDeleteId(null)} onConfirm={handleDelete} title="Delete Product" message="Are you sure you want to delete this product?" confirmText="Delete" />
        </div>
    );
};

export default ProductList;
