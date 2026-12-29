import React, { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import api from '../../services/api';
import ExportButtons from '../../components/ExportButtons';
import DataTable, { extractRows } from '../../components/DataTable';
import Modal from '../../components/Modal';
import PurchaseItemRows, { emptyPurchaseItem, toPurchasePayload } from '../../components/PurchaseItemRows';
import { FormError } from '../../components/FormField';
import { useSettings } from '../../context/SettingsContext';
import { useToast } from '../../context/ToastContext';
import { formatCurrency, formatDate } from '../../utils/helpers';
import { Plus, Eye, Loader2, Package, Receipt, Save } from 'lucide-react';

const statusClass = (status) => {
    if (status === 'completed') return 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300';
    if (status === 'partially_paid') return 'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300';

    return 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300';
};

const PurchaseList = () => {
    const { currencySymbol } = useSettings();
    const { toast } = useToast();
    const navigate = useNavigate();

    const [purchases, setPurchases] = useState([]);
    const [loading, setLoading] = useState(true);
    const [detail, setDetail] = useState(null);
    const [detailLoading, setDetailLoading] = useState(false);
    const [products, setProducts] = useState([]);
    const [adding, setAdding] = useState(false);
    const [addItems, setAddItems] = useState([emptyPurchaseItem()]);
    const [saving, setSaving] = useState(false);
    const [formError, setFormError] = useState('');

    const cur = useCallback((value) => formatCurrency(value, currencySymbol), [currencySymbol]);

    const load = useCallback(() => {
        setLoading(true);
        api.get('/purchases', { params: { per_page: 200 } })
            .then(res => setPurchases(extractRows(res.data?.data || res.data)))
            .catch(() => toast({ title: 'Error', description: 'Failed to load purchases', type: 'error' }))
            .finally(() => setLoading(false));
    }, [toast]);

    useEffect(() => { load(); }, [load]);

    const openDetail = async (row) => {
        setDetailLoading(true);
        setAdding(false);
        setAddItems([emptyPurchaseItem()]);
        setFormError('');

        try {
            const res = await api.get(`/purchases/${row.id}`);
            setDetail(res.data?.data || row);
        } catch {
            setDetail(row);
        } finally {
            setDetailLoading(false);
        }
    };

    const loadProducts = () => {
        if (products.length) return;

        api.get('/products', { params: { per_page: 100 } })
            .then(res => setProducts(extractRows(res.data?.data || res.data)))
            .catch(() => {});
    };

    const startAdding = () => {
        loadProducts();
        setAddItems([emptyPurchaseItem()]);
        setFormError('');
        setAdding(true);
    };

    const saveAddedItems = async () => {
        const lines = toPurchasePayload(addItems);

        if (!lines.length) {
            setFormError('Add at least one product with a quantity greater than zero.');
            return;
        }

        setSaving(true);
        try {
            const res = await api.post(`/purchases/${detail.id}/items`, { items: lines });
            setDetail(res.data?.data || detail);
            setAdding(false);
            setAddItems([emptyPurchaseItem()]);
            toast({ title: 'Stock received', description: 'The purchase and the stock levels were updated', type: 'success' });
            load();
        } catch (err) {
            const errors = err.response?.data?.errors || {};
            setFormError(Object.values(errors)?.[0]?.[0] || err.response?.data?.message || 'Failed to add the items.');
        } finally {
            setSaving(false);
        }
    };

    const columns = [
        { key: 'reference', label: 'Reference', render: (row) => row.reference || `#${row.id}` },
        { key: 'supplier', label: 'Supplier', render: (row) => row.supplier?.name || '-' },
        { key: 'items', label: 'Items', hideBelow: 'xl', render: (row) => `${row.items_count ?? row.items?.length ?? 0} item(s)` },
        { key: 'total', label: 'Total', render: (row) => cur(row.total) },
        {
            key: 'status',
            label: 'Status',
            render: (row) => (
                <span className={`px-2 py-1 rounded-full text-xs capitalize ${statusClass(row.status)}`}>
                    {(row.status || '').replace('_', ' ')}
                </span>
            ),
        },
        { key: 'purchase_date', label: 'Date', render: (row) => formatDate(row.purchase_date) },
        {
            key: 'actions',
            label: 'Actions',
            sticky: true,
            render: (row) => (
                <button
                    onClick={(event) => { event.stopPropagation(); openDetail(row); }}
                    title="View this purchase and add more items"
                    className="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition-colors"
                >
                    <Eye className="w-4 h-4" />
                </button>
            ),
        },
    ];

    const detailItems = detail?.items || [];

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold">Purchases</h1>
                    <p className="text-gray-500 text-sm mt-0.5">Stock received from suppliers, and what is still owed on each one</p>
                </div>
                <div className="flex items-center gap-2 w-full sm:w-auto">
                    <ExportButtons endpoint="/purchases/export" />
                    <button onClick={() => navigate('/purchases/create')} className="btn-primary flex items-center justify-center gap-2 flex-1 sm:flex-none">
                        <Plus className="w-4 h-4" /> New Purchase
                    </button>
                </div>
            </div>

            <DataTable
                columns={columns}
                data={purchases}
                loading={loading}
                searchPlaceholder="Search purchases..."
                rowsPerPage={15}
                rowClick={openDetail}
            />

            <Modal
                open={Boolean(detail)}
                onClose={() => setDetail(null)}
                title={detail?.reference ? `Purchase ${detail.reference}` : 'Purchase'}
                subtitle={detail?.supplier?.name ? `Supplied by ${detail.supplier.name}` : 'Stock received'}
                icon={Receipt}
                size="lg"
                footer={
                    <>
                        <button onClick={() => setDetail(null)} className="btn-secondary text-sm py-2 px-4">Close</button>
                        {!adding && (
                            <button onClick={startAdding} className="btn-primary text-sm py-2 px-5 flex items-center gap-2">
                                <Plus className="w-4 h-4" /> Add items
                            </button>
                        )}
                        {adding && (
                            <button onClick={saveAddedItems} disabled={saving} className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50">
                                {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                                {saving ? 'Saving...' : 'Receive items'}
                            </button>
                        )}
                    </>
                }
            >
                {detailLoading ? (
                    <div className="py-10 flex items-center justify-center"><Loader2 className="w-5 h-5 animate-spin text-muted-foreground" /></div>
                ) : detail && (
                    <div className="space-y-5 text-sm">
                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div>
                                <p className="text-xs text-muted-foreground">Date</p>
                                <p className="font-medium">{formatDate(detail.purchase_date)}</p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">Status</p>
                                <p className={`inline-block mt-0.5 px-2 py-0.5 rounded-full text-xs capitalize ${statusClass(detail.status)}`}>
                                    {(detail.status || '').replace('_', ' ')}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">Total</p>
                                <p className="font-semibold">{cur(detail.total)}</p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">Balance</p>
                                <p className={`font-semibold ${Number(detail.balance) > 0 ? 'text-amber-600' : 'text-emerald-600'}`}>{cur(detail.balance)}</p>
                            </div>
                        </div>

                        <div>
                            <h3 className="text-sm font-semibold mb-2 flex items-center gap-2">
                                <Package className="w-4 h-4 text-primary" /> Items received
                            </h3>
                            <div className="overflow-x-auto rounded-xl border border-border">
                                <table className="min-w-full divide-y divide-border">
                                    <thead className="bg-zinc-50/80">
                                        <tr>
                                            <th className="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Product</th>
                                            <th className="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Qty</th>
                                            <th className="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Unit cost</th>
                                            <th className="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border bg-white">
                                        {detailItems.length === 0 && (
                                            <tr><td colSpan={4} className="px-3 py-6 text-center text-muted-foreground">No items on this purchase yet.</td></tr>
                                        )}
                                        {detailItems.map((item) => (
                                            <tr key={item.id}>
                                                <td className="px-3 py-2">
                                                    <p className="font-medium text-zinc-900">{item.product?.name || 'Deleted product'}</p>
                                                    <p className="text-xs text-muted-foreground">{item.product?.sku || 'No SKU'}</p>
                                                </td>
                                                <td className="px-3 py-2 text-right">{item.quantity}</td>
                                                <td className="px-3 py-2 text-right">{cur(item.cost_price)}</td>
                                                <td className="px-3 py-2 text-right font-medium">{cur(item.total)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-2 rounded-xl bg-muted/40 p-3">
                            <p className="flex justify-between sm:block"><span className="text-muted-foreground">Subtotal</span> <span className="font-medium sm:block">{cur(detail.subtotal)}</span></p>
                            <p className="flex justify-between sm:block"><span className="text-muted-foreground">Paid</span> <span className="font-medium sm:block">{cur(detail.amount_paid)}</span></p>
                            <p className="flex justify-between sm:block"><span className="text-muted-foreground">Balance</span> <span className="font-semibold sm:block">{cur(detail.balance)}</span></p>
                        </div>

                        {detail.notes && (
                            <p className="text-xs text-muted-foreground">Notes: {detail.notes}</p>
                        )}

                        {adding && (
                            <div className="space-y-3 rounded-xl border border-indigo-100 bg-indigo-50/40 p-3">
                                <div>
                                    <h3 className="text-sm font-semibold">Add more items to this purchase</h3>
                                    <p className="text-xs text-muted-foreground mt-0.5">
                                        Type a product name — new ones are added to this branch — and the stock is received on this invoice.
                                    </p>
                                </div>
                                <FormError>{formError}</FormError>
                                <PurchaseItemRows
                                    items={addItems}
                                    products={products}
                                    onChange={setAddItems}
                                    currencySymbol={currencySymbol}
                                    disabled={saving}
                                />
                                <button type="button" onClick={() => setAdding(false)} className="btn-secondary text-sm">Cancel</button>
                            </div>
                        )}
                    </div>
                )}
            </Modal>
        </div>
    );
};

export default PurchaseList;
