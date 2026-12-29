import React, { useState, useEffect, useId } from 'react';
import { useNavigate } from 'react-router-dom';
import { ArrowLeft, Save, Loader2, Package, Tag, Boxes } from 'lucide-react';
import api from '../../services/api';
import { extractRows } from '../../components/DataTable';
import { useToast } from '../../context/ToastContext';
import { useSettings } from '../../context/SettingsContext';
import { useAuth } from '../../context/AuthContext';
import {
    Field, FormSection, FormGrid, FormActions, FormError,
    TextInput, NumberInput, SelectInput, TextAreaInput, MoneyInput,
} from '../../components/FormField';

const ProductForm = () => {
    const navigate = useNavigate();
    const { toast } = useToast();
    const { currencySymbol } = useSettings();
    const { user } = useAuth();
    const isMainStore = Boolean(
        user?.is_main_store
        || (user?.roles?.some((r) => (typeof r === 'string' ? r === 'admin' : r?.name === 'admin')) && !user?.branch_id)
    );

    const uid = useId();
    const ids = {
        name: `${uid}-name`,
        sku: `${uid}-sku`,
        barcode: `${uid}-barcode`,
        category: `${uid}-category`,
        cost: `${uid}-cost`,
        selling: `${uid}-selling`,
        wholesale: `${uid}-wholesale`,
        stock: `${uid}-stock`,
        minimum: `${uid}-minimum`,
        unit: `${uid}-unit`,
        piecesCarton: `${uid}-pieces-carton`,
        cartonCost: `${uid}-carton-cost`,
        sixPiece: `${uid}-six-piece`,
        threePiece: `${uid}-three-piece`,
        cartonPrice: `${uid}-carton-price`,
        description: `${uid}-description`,
    };

    const [loading, setLoading] = useState(false);
    const [categories, setCategories] = useState([]);
    const [formError, setFormError] = useState('');
    const [errors, setErrors] = useState({});
    const [confirmCarton, setConfirmCarton] = useState(false);
    const [form, setForm] = useState({
        name: '', sku: '', barcode: '', description: '', category_id: '',
        cost_price: '', selling_price: '', wholesale_price: '',
        carton_cost_price: '', three_piece_price: '', six_piece_price: '', carton_price: '', pieces_per_carton: '', sold_in_carton: false,
        current_stock: 0, minimum_stock: 10, unit: 'pcs',
    });

    useEffect(() => {
        api.get('/categories').then(res => {
            setCategories(extractRows(res.data?.data || res.data));
        }).catch(() => {});
    }, []);

    const handleChange = (e) => {
        const { name, value, type, checked } = e.target;
        setForm(prev => ({ ...prev, [name]: type === 'checkbox' ? checked : value }));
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

    const handleSubmit = async (e) => {
        e.preventDefault();
        setFormError('');
        setErrors({});

        // The form knows which fields are required, so the person filling it
        // in gets told straight away instead of after a round trip.
        const nextErrors = {};
        if (!form.name.trim()) nextErrors.name = 'Give the product a name.';

        if (form.sold_in_carton) {
            if (!Number.isInteger(Number(form.pieces_per_carton)) || Number(form.pieces_per_carton) < 1) {
                nextErrors.pieces_per_carton = 'Enter how many pieces are in one carton (at least 1).';
            }
            if (form.carton_cost_price === '' || Number(form.carton_cost_price) < 0) {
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

        // Changing how stock is counted must be a deliberate choice: a carton
        // product stores pieces, and the till then sells piece/pack/carton.
        if (form.sold_in_carton && !confirmCarton) {
            setConfirmCarton(true);
            setFormError('');
            return;
        }

        setLoading(true);
        try {
            const payload = { ...form };
            delete payload.sold_in_carton;

            if (form.sold_in_carton) {
                const pieces = Number(form.pieces_per_carton);
                const cartonCost = Number(form.carton_cost_price);

                payload.unit = 'pcs';
                payload.pieces_per_carton = pieces;
                payload.carton_cost_price = cartonCost;
                // The backend derives the piece cost again; sending it keeps
                // older reports and clients that read cost_price consistent.
                payload.cost_price = Number((cartonCost / Math.max(1, pieces)).toFixed(2));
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

            await api.post('/products', payload);
            toast({ title: 'Success', description: `${form.name} added to the catalogue`, type: 'success' });
            navigate('/products');
        } catch (err) {
            const fieldErrors = err.response?.data?.errors || {};
            setErrors(fieldErrors);
            setFormError(err.response?.data?.message || 'Failed to add the product.');
        } finally {
            setLoading(false);
        }
    };

    const cartonPieces = Number(form.pieces_per_carton) || 0;
    const cartonCost = Number(form.carton_cost_price) || 0;
    const pieceCost = cartonPieces > 0 ? cartonCost / cartonPieces : 0;
    const threePieceCost = pieceCost * 3;
    const sixPieceCost = pieceCost * 6;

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
                    <h1 className="text-2xl font-bold tracking-tight">Add Product</h1>
                    <p className="text-sm text-muted-foreground">Give the item its details, pricing and opening stock.</p>
                </div>
            </div>

            <form onSubmit={handleSubmit} className="card p-5 sm:p-6 space-y-6" noValidate>
                <FormError>{formError}</FormError>

                <FormSection title="Product" description="How the item appears on the till and in reports.">
                    <div className="space-y-4">
                        <Field label="Product Name" required htmlFor={ids.name} error={errors.name} hint="For example: 33 Export Lager 60cl Bottle">
                            <TextInput
                                id={ids.name}
                                name="name"
                                value={form.name}
                                onChange={handleChange}
                                error={errors.name}
                                placeholder="e.g. 33 Export Lager 60cl Bottle"
                                autoFocus
                            />
                        </Field>

                        <FormGrid>
                            <Field label="SKU" htmlFor={ids.sku} error={errors.sku} hint="Left blank, one is generated from the name">
                                <TextInput id={ids.sku} name="sku" value={form.sku} onChange={handleChange} error={errors.sku} placeholder="Auto-generated" />
                            </Field>
                            <Field label="Barcode" htmlFor={ids.barcode} error={errors.barcode} hint="Scan or type the barcode from the pack">
                                <TextInput id={ids.barcode} name="barcode" value={form.barcode} onChange={handleChange} error={errors.barcode} placeholder="Optional" />
                            </Field>
                        </FormGrid>

                        <Field label="Category" htmlFor={ids.category} error={errors.category_id}>
                            <SelectInput id={ids.category} name="category_id" value={form.category_id} onChange={handleChange} error={errors.category_id}>
                                <option value="">Select a category</option>
                                {categories.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </SelectInput>
                        </Field>

                        <Field label="Description" htmlFor={ids.description} error={errors.description} hint="Optional notes about the item">
                            <TextAreaInput id={ids.description} name="description" value={form.description} onChange={handleChange} error={errors.description} rows={3} placeholder="Anything staff should know about this product" />
                        </Field>
                    </div>
                </FormSection>

                <FormSection title="Pricing" description={`Prices are shown in ${currencySymbol}.`}>
                    {form.sold_in_carton ? (
                        <div className="space-y-4">
                            <FormGrid cols={2}>
                                <Field label="Cost Price per Carton" required htmlFor={ids.cartonCost} error={errors.carton_cost_price}>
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
                                <MoneyInput id={ids.cost} name="cost_price" value={form.cost_price} onChange={handleChange} error={errors.cost_price} symbol={currencySymbol} placeholder="0.00" />
                            </Field>
                            <Field label="Selling Price" required htmlFor={ids.selling} error={errors.selling_price}>
                                <MoneyInput id={ids.selling} name="selling_price" value={form.selling_price} onChange={handleChange} error={errors.selling_price} symbol={currencySymbol} placeholder="0.00" />
                            </Field>
                            <Field label="Wholesale Price" htmlFor={ids.wholesale} error={errors.wholesale_price} hint="Optional">
                                <MoneyInput id={ids.wholesale} name="wholesale_price" value={form.wholesale_price} onChange={handleChange} error={errors.wholesale_price} symbol={currencySymbol} placeholder="0.00" />
                            </Field>
                        </FormGrid>
                    )}
                </FormSection>

                <FormSection title="Selling units" description="A carton product sells by one piece, three pieces, six pieces or a full carton.">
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
                                        <p>Stock is entered and stored in pieces.</p>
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
                                    1 piece = {currencySymbol}{Number(form.selling_price || 0).toLocaleString()},
                                    3 pieces = {currencySymbol}{Number(form.three_piece_price || 0).toLocaleString()},
                                    6 pieces = {currencySymbol}{Number(form.six_piece_price || 0).toLocaleString()},
                                    1 carton = {currencySymbol}{Number(form.carton_price || 0).toLocaleString()}.
                                    Stock will be counted in pieces, and the till will ask the cashier to choose 1 piece, 3 pieces, 6 pieces or carton.
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    <button type="button" onClick={() => setConfirmCarton(false)} className="btn-secondary text-sm px-3 py-1.5">
                                        No — let me fix it
                                    </button>
                                    <button type="button" onClick={() => handleSubmit({ preventDefault: () => {} })} className="btn-danger text-sm px-3 py-1.5">
                                        Yes — save this carton setup
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                </FormSection>

                <FormSection title="Stock" description="Set the opening quantity and the level that triggers a low-stock alert.">
                    <FormGrid cols={3}>
                        <Field label={form.sold_in_carton ? 'Initial Stock (pieces)' : 'Initial Stock'} htmlFor={ids.stock} error={errors.current_stock} hint={form.sold_in_carton ? 'Starting pieces' : 'Starting quantity'}>
                            <NumberInput id={ids.stock} name="current_stock" value={form.current_stock} onChange={handleChange} error={errors.current_stock} min="0" />
                        </Field>
                        <Field label="Minimum Stock" htmlFor={ids.minimum} error={errors.minimum_stock} hint="Alert below this">
                            <NumberInput id={ids.minimum} name="minimum_stock" value={form.minimum_stock} onChange={handleChange} error={errors.minimum_stock} min="0" />
                        </Field>
                        <Field label="Unit" htmlFor={ids.unit} error={errors.unit} hint={form.sold_in_carton ? 'Carton products always stock pieces' : 'Sold per'}>
                            <SelectInput id={ids.unit} name="unit" value={form.unit} onChange={handleChange} error={errors.unit} disabled={form.sold_in_carton}>
                                {['pcs', 'bottle', 'crate', 'carton', 'bag', 'kg', 'litre', 'box'].map(u => (
                                    <option key={u} value={u}>{u.charAt(0).toUpperCase() + u.slice(1)}</option>
                                ))}
                            </SelectInput>
                        </Field>
                    </FormGrid>
                </FormSection>

                <FormActions>
                    <button type="button" onClick={() => navigate('/products')} className="btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" disabled={loading} className="btn-primary">
                        {loading ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                        {loading ? 'Saving...' : 'Save Product'}
                    </button>
                </FormActions>
            </form>
        </div>
    );
};

export default ProductForm;
