import React, { useEffect, useState } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import { ArrowLeft, Save, Loader2, Tags, Building2, Star } from 'lucide-react';
import api from '../../services/api';
import { useToast } from '../../context/ToastContext';
import { useSettings } from '../../context/SettingsContext';
import { MoneyInput, Field } from '../../components/FormField';

/**
 * Each outlet keeps its own price list. If wholesale or pack pricing is set for
 * an outlet, that outlet can sell it. The administrator sets prices for every
 * branch here, without touching the other outlets' stock.
 */
const BranchPrices = () => {
    const { id } = useParams();
    const navigate = useNavigate();
    const { toast } = useToast();
    const { currencySymbol } = useSettings();

    const [product, setProduct] = useState(null);
    const [outlets, setOutlets] = useState([]);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        setLoading(true);
        api.get(`/products/${id}/branch-prices`)
            .then(res => {
                const data = res.data?.data || {};
                setProduct(data.product || null);
                setOutlets((data.outlets || []).map(row => ({
                    ...row,
                    selling_price: row.selling_price ?? '',
                    wholesale_price: row.wholesale_price ?? '',
                    three_piece_price: row.three_piece_price ?? '',
                    six_piece_price: row.six_piece_price ?? '',
                    carton_price: row.carton_price ?? '',
                })));
            })
            .catch(err => setError(err.response?.data?.message || 'Could not load the outlet prices.'))
            .finally(() => setLoading(false));
    }, [id]);

    const setPrice = (productId, key, value) => {
        setOutlets(rows => rows.map(row => (
            row.product_id === productId ? { ...row, [key]: value } : row
        )));
    };

    const handleSave = async () => {
        setSaving(true);
        setError('');
        try {
            const res = await api.put(`/products/${id}/branch-prices`, {
                prices: outlets.map(row => ({
                    product_id: row.product_id,
                    selling_price: Number(row.selling_price) || 0,
                    wholesale_price: row.wholesale_price === '' ? null : Number(row.wholesale_price),
                    three_piece_price: row.three_piece_price === '' ? null : Number(row.three_piece_price),
                    six_piece_price: row.six_piece_price === '' ? null : Number(row.six_piece_price),
                    carton_price: row.carton_price === '' ? null : Number(row.carton_price),
                })),
            });
            setOutlets((res.data?.data?.outlets || []).map(row => ({
                ...row,
                selling_price: row.selling_price ?? '',
                wholesale_price: row.wholesale_price ?? '',
                three_piece_price: row.three_piece_price ?? '',
                six_piece_price: row.six_piece_price ?? '',
                carton_price: row.carton_price ?? '',
            })));
            toast({ title: 'Saved', description: 'Each outlet now sells at its own prices.', type: 'success' });
        } catch (err) {
            const first = Object.values(err.response?.data?.errors || {})[0]?.[0];
            setError(first || err.response?.data?.message || 'Could not save the outlet prices.');
        } finally {
            setSaving(false);
        }
    };

    if (loading) {
        return (
            <div className="flex items-center justify-center py-20 text-gray-500 text-sm">
                <Loader2 className="w-5 h-5 animate-spin mr-2" /> Loading outlet prices...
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
                    <h1 className="text-2xl font-bold tracking-tight flex items-center gap-2">
                        <Tags className="w-6 h-6 text-primary" /> Prices per outlet
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {product?.name || 'Product'} — set each outlet’s retail and, where available, wholesale/pack prices.
                    </p>
                </div>
            </div>

            <div className="card p-4 text-sm text-zinc-600">
                <p>
                    Set the prices this outlet can sell at. If wholesale or pack prices are entered, the outlet can sell in those units.
                    Changing a price here sets that outlet's price without touching stock.
                </p>
            </div>

            {error && (
                <div className="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{error}</div>
            )}

            <div className="card p-5 space-y-4">
                {outlets.length === 0 && (
                    <p className="text-sm text-muted-foreground">No outlet stocks this product yet.</p>
                )}

                {outlets.map(row => (
                    <div key={row.product_id} className="rounded-xl border border-border p-4">
                        <div className="flex items-center gap-2 mb-3">
                            <span className="p-2 rounded-lg bg-gradient-to-br from-sky-500 to-indigo-600 text-white">
                                <Building2 className="w-4 h-4" />
                            </span>
                            <div>
                                <p className="font-medium leading-tight flex items-center gap-1.5">
                                    {row.branch_name}
                                    {row.is_head_office && <Star className="w-3.5 h-3.5 text-amber-500 fill-amber-500" />}
                                </p>
                                <p className="text-[11px] text-muted-foreground">
                                    {row.has_carton_pricing
                                        ? `${row.is_head_office ? 'Head office' : 'Branch'} · sells piece / 3 pieces / 6 pieces / carton · ${row.pieces_per_carton || '—'} pcs per carton`
                                        : `${row.is_head_office ? 'Head office' : 'Branch'} · retail${row.wholesale_price ? ' and wholesale' : ' (wholesale optional)'}`}
                                    {typeof row.current_stock === 'number' ? ` · ${row.current_stock} in stock` : ''}
                                </p>
                            </div>
                        </div>

                        {row.has_carton_pricing || Number(row.pieces_per_carton) >= 1 ? (
                            <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                                <Field label="Retail (1 piece)">
                                    <MoneyInput
                                        value={row.selling_price}
                                        onChange={(e) => setPrice(row.product_id, 'selling_price', e.target.value)}
                                        symbol={currencySymbol}
                                        placeholder="0.00"
                                    />
                                </Field>
                                <Field label="Semi-wholesale (3 pieces)" hint={!row.is_head_office ? 'Leave blank if not sold' : undefined}>
                                    <MoneyInput
                                        value={row.three_piece_price}
                                        onChange={(e) => setPrice(row.product_id, 'three_piece_price', e.target.value)}
                                        symbol={currencySymbol}
                                        placeholder="0.00"
                                    />
                                </Field>
                                <Field label="Semi-wholesale (6 pieces)" hint={!row.is_head_office ? 'Leave blank if not sold' : undefined}>
                                    <MoneyInput
                                        value={row.six_piece_price}
                                        onChange={(e) => setPrice(row.product_id, 'six_piece_price', e.target.value)}
                                        symbol={currencySymbol}
                                        placeholder="0.00"
                                    />
                                </Field>
                                <Field label="Wholesale (1 carton)" hint={!row.is_head_office ? 'Leave blank if not sold' : undefined}>
                                    <MoneyInput
                                        value={row.carton_price}
                                        onChange={(e) => setPrice(row.product_id, 'carton_price', e.target.value)}
                                        symbol={currencySymbol}
                                        placeholder="0.00"
                                    />
                                </Field>
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <Field label="Retail price (per piece)">
                                    <MoneyInput
                                        value={row.selling_price}
                                        onChange={(e) => setPrice(row.product_id, 'selling_price', e.target.value)}
                                        symbol={currencySymbol}
                                        placeholder="0.00"
                                    />
                                </Field>
                                <Field label="Wholesale price" hint="Leave blank if this outlet does not sell wholesale">
                                    <MoneyInput
                                        value={row.wholesale_price}
                                        onChange={(e) => setPrice(row.product_id, 'wholesale_price', e.target.value)}
                                        symbol={currencySymbol}
                                        placeholder="0.00"
                                    />
                                </Field>
                            </div>
                        )}
                    </div>
                ))}

                <div className="flex justify-end gap-2 pt-1">
                    <button type="button" onClick={() => navigate('/products')} className="btn-secondary">Cancel</button>
                    <button
                        type="button"
                        onClick={handleSave}
                        disabled={saving || outlets.length === 0}
                        className="btn-primary disabled:opacity-50"
                    >
                        {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                        {saving ? 'Saving...' : 'Save prices'}
                    </button>
                </div>
            </div>
        </div>
    );
};

export default BranchPrices;
