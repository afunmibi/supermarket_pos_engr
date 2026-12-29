import React, { useCallback, useEffect, useState } from 'react';
import { CheckCircle2, Loader2, Plus, XCircle } from 'lucide-react';
import api from '../../services/api';
import ExportButtons from '../../components/ExportButtons';
import DataTable, { extractRows } from '../../components/DataTable';
import Modal from '../../components/Modal';
import { Field, FormError, TextAreaInput } from '../../components/FormField';
import { useAuth } from '../../context/AuthContext';
import { useSettings } from '../../context/SettingsContext';
import { useToast } from '../../context/ToastContext';
import { formatCurrency, formatDate } from '../../utils/helpers';
import AddStockTransferModal from './AddStockTransferModal';

const statusStyles = {
    pending_receiver: 'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300',
    completed: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
    cancelled: 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300',
};

const statusLabels = {
    pending_receiver: 'Waiting for receiver',
    completed: 'Delivered',
    cancelled: 'Cancelled',
};

const StatusBadge = ({ status }) => (
    <span className={`px-2 py-1 rounded-full text-xs font-medium ${statusStyles[status] || statusStyles.cancelled}`}>
        {statusLabels[status] || status || 'Unknown'}
    </span>
);

/**
 * Stock leaves the sending branch the moment a transfer is raised. It only
 * lands in the receiving branch once that branch confirms the delivery, so the
 * receiver — not the sender — is the one who settles the goods.
 */
const StockTransferList = () => {
    const { user, hasPermission } = useAuth();
    const { currencySymbol } = useSettings();
    const { toast } = useToast();

    const [transfers, setTransfers] = useState([]);
    const [loading, setLoading] = useState(true);
    const [detail, setDetail] = useState(null);
    const [creating, setCreating] = useState(false);
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const [formError, setFormError] = useState('');

    const cur = useCallback((value) => formatCurrency(value, currencySymbol), [currencySymbol]);

    const load = useCallback(() => {
        setLoading(true);
        api.get('/stock-transfers')
            .then((res) => setTransfers(extractRows(res.data?.data)))
            .catch(() => toast({ title: 'Error', description: 'Failed to load stock transfers', type: 'error' }))
            .finally(() => setLoading(false));
    }, [toast]);

    useEffect(() => { load(); }, [load]);

    const openDetail = (row) => {
        setDetail(row);
        setNote('');
        setFormError('');
    };

    const isAdmin = Boolean(
        user?.roles?.some((r) => (typeof r === 'string' ? r === 'admin' : r?.name === 'admin'))
        || user?.is_admin
    );

    // Only staff at the receiving branch can sign for the delivery.
    // An admin at the *sending* branch does NOT get a Confirm button —
    // the branch_id scope always applies (same rule as the API).
    const canConfirm = Boolean(
        detail
        && detail.status === 'pending_receiver'
        && Number(user?.branch_id) === Number(detail.receiving_branch?.id)
    );

    const canCancel = Boolean(
        detail
        && detail.status === 'pending_receiver'
        && (
            (detail.created_by?.id && Number(detail.created_by.id) === Number(user?.id))
            || isAdmin
        )
    );

    const confirmDelivery = async () => {
        setBusy(true);
        setFormError('');
        try {
            await api.post(`/stock-transfers/${detail.id}/confirm`, { note: note || null });
            toast({ title: 'Delivery confirmed', description: 'The stock has been added to the receiving branch.', type: 'success' });
            setDetail(null);
            load();
        } catch (err) {
            setFormError(err.response?.data?.message || 'The delivery could not be confirmed.');
        } finally {
            setBusy(false);
        }
    };

    const cancelTransfer = async () => {
        setBusy(true);
        setFormError('');
        try {
            await api.post(`/stock-transfers/${detail.id}/cancel`);
            toast({ title: 'Transfer cancelled', description: 'The reserved stock is back with the sending branch.', type: 'success' });
            setDetail(null);
            load();
        } catch (err) {
            setFormError(err.response?.data?.message || 'The transfer could not be cancelled.');
        } finally {
            setBusy(false);
        }
    };

    const columns = [
        { key: 'reference', label: 'Reference', render: (row) => row.reference || `#${row.id}` },
        {
            key: 'route',
            label: 'Route',
            render: (row) => `${row.sending_branch?.name || 'Unknown'} → ${row.receiving_branch?.name || 'Unknown'}`,
        },
        {
            key: 'line_items',
            label: 'Items',
            hideBelow: 'lg',
            render: (row) => `${row.line_items?.length || 0} item(s)`,
        },
        { key: 'total_value', label: 'Value', render: (row) => cur(row.total_value) },
        { key: 'status', label: 'Status', render: (row) => <StatusBadge status={row.status} /> },
        { key: 'created_at', label: 'Sent', hideBelow: 'xl', render: (row) => formatDate(row.created_at) },
        {
            key: 'actions',
            label: 'Actions',
            sticky: true,
            render: (row) => (
                <button
                    onClick={(event) => { event.stopPropagation(); openDetail(row); }}
                    title={row.status === 'pending_receiver' ? 'Open to confirm or cancel this delivery' : 'View this transfer'}
                    className="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition-colors"
                >
                    <CheckCircle2 className="w-4 h-4" />
                </button>
            ),
        },
    ];

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold">Stock Transfers</h1>
                    <p className="text-gray-500 text-sm mt-0.5">
                        Stock sent between the head office and the branches, and the deliveries still waiting to be received
                    </p>
                </div>
                <div className="flex items-center gap-2 w-full sm:w-auto">
                    <ExportButtons endpoint="/stock-transfers/export" />
                    {hasPermission('inventory.adjust') && (
                        <button onClick={() => setCreating(true)} className="btn-primary flex items-center justify-center gap-2 flex-1 sm:flex-none">
                            <Plus className="w-4 h-4" /> New Transfer
                        </button>
                    )}
                </div>
            </div>

            <DataTable
                columns={columns}
                data={transfers}
                loading={loading}
                searchPlaceholder="Search transfers..."
                rowsPerPage={15}
                rowClick={openDetail}
            />

            <Modal
                open={Boolean(detail)}
                onClose={() => setDetail(null)}
                title={detail?.reference ? `Transfer ${detail.reference}` : 'Stock transfer'}
                subtitle={detail ? `${detail.sending_branch?.name || 'Unknown'} → ${detail.receiving_branch?.name || 'Unknown'}` : ''}
                size="lg"
                footer={
                    <>
                        <button onClick={() => setDetail(null)} className="btn-secondary text-sm py-2 px-4">Close</button>
                        {canCancel && (
                            <button onClick={cancelTransfer} disabled={busy} className="btn-secondary text-sm py-2 px-4 flex items-center gap-2 text-red-600 disabled:opacity-50">
                                {busy ? <Loader2 className="w-4 h-4 animate-spin" /> : <XCircle className="w-4 h-4" />}
                                Cancel transfer
                            </button>
                        )}
                        {canConfirm && (
                            <button onClick={confirmDelivery} disabled={busy} className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50">
                                {busy ? <Loader2 className="w-4 h-4 animate-spin" /> : <CheckCircle2 className="w-4 h-4" />}
                                Confirm delivery
                            </button>
                        )}
                    </>
                }
            >
                {detail && (
                    <div className="space-y-5 text-sm">
                        <FormError>{formError}</FormError>

                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div>
                                <p className="text-xs text-muted-foreground">Sent</p>
                                <p className="font-medium">{formatDate(detail.created_at)}</p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">Status</p>
                                <p className="mt-0.5"><StatusBadge status={detail.status} /></p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">Items</p>
                                <p className="font-medium">{detail.line_items?.length || 0}</p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">Value</p>
                                <p className="font-semibold">{cur(detail.total_value)}</p>
                            </div>
                        </div>

                        <div className="overflow-x-auto rounded-xl border border-border">
                            <table className="min-w-full divide-y divide-border">
                                <thead className="bg-zinc-50/80">
                                    <tr>
                                        <th className="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Product</th>
                                        <th className="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Qty</th>
                                        <th className="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Cost</th>
                                        <th className="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Total</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border bg-white">
                                    {(detail.line_items || []).length === 0 && (
                                        <tr><td colSpan={4} className="px-3 py-6 text-center text-muted-foreground">No items on this transfer.</td></tr>
                                    )}
                                    {(detail.line_items || []).map((item) => (
                                        <tr key={item.id}>
                                            <td className="px-3 py-2">
                                                <p className="font-medium text-zinc-900">{item.product_name}</p>
                                                <p className="text-xs text-muted-foreground">{item.sku}</p>
                                            </td>
                                            <td className="px-3 py-2 text-right">
                                                {item.quantity} {item.pieces_per_carton ? 'pcs' : (item.unit || '')}
                                                {item.pieces_per_carton ? (
                                                    <p className="text-[11px] text-muted-foreground">
                                                        {Number(item.pieces_per_carton) > 0
                                                            ? `${(Number(item.quantity) / Number(item.pieces_per_carton)).toFixed(2).replace(/\.00$/, '')} cartons of ${item.pieces_per_carton}`
                                                            : ''}
                                                    </p>
                                                ) : null}
                                            </td>
                                            <td className="px-3 py-2 text-right">{cur(item.cost_price)}</td>
                                            <td className="px-3 py-2 text-right font-medium">{cur(item.total_value)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {detail.notes && <p className="text-xs text-muted-foreground">Sender note: {detail.notes}</p>}

                        {canConfirm && (
                            <Field label="Receiver note" hint="Anything that arrived short or damaged can be recorded here.">
                                <TextAreaInput
                                    value={note}
                                    onChange={(event) => setNote(event.target.value)}
                                    placeholder="Optional note kept with the delivery"
                                />
                            </Field>
                        )}
                    </div>
                )}
            </Modal>

            <AddStockTransferModal
                open={creating}
                onClose={() => setCreating(false)}
                onSuccess={() => { setCreating(false); load(); }}
            />
        </div>
    );
};

export default StockTransferList;
