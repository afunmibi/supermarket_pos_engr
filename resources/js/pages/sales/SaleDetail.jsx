import React, { useState, useEffect } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import api from '../../services/api';
import { formatCurrency, formatDate } from '../../utils/helpers';
import { useSettings } from '../../context/SettingsContext';
import { ArrowLeft, Printer, ShoppingCart, User, CreditCard, AlertCircle, Calendar, Phone, FileText } from 'lucide-react';
import ReceiptModal from '../../components/ReceiptModal';
import { sellUnitDescription } from '../../utils/units';

const SaleDetail = () => {
    const { currencySymbol } = useSettings();
    const { id } = useParams();
    const navigate = useNavigate();
    const [sale, setSale] = useState(null);
    const [loading, setLoading] = useState(true);
    const [showReceiptModal, setShowReceiptModal] = useState(false);

    const cur = (val) => formatCurrency(val, currencySymbol);

    useEffect(() => {
        api.get(`/sales/${id}`).then(res => {
            setSale(res.data?.data || res.data);
        }).catch(() => {}).finally(() => setLoading(false));
    }, [id]);

    if (loading) return <div className="p-8 text-center text-gray-500">Loading sale details...</div>;
    if (!sale) return <div className="p-8 text-center text-gray-500">Sale record not found</div>;

    const receiptNo = sale.receipt_number || sale.invoice_number || `#${sale.id}`;
    const invoiceNo = sale.invoice_number || '';
    // The sale row itself has no payment method — the money lives in the
    // payments list, so the summary is built from there.
    const paymentMethods = Array.isArray(sale.payments) && sale.payments.length > 0
        ? [...new Set(sale.payments.map(p => p.payment_method).filter(Boolean))]
        : (sale.payment_method ? [sale.payment_method] : []);
    const methodLabel = paymentMethods.length > 0
        ? paymentMethods.join(', ').replace(/_/g, ' ')
        : 'CASH';
    const balance = Number(sale.balance || 0);
    const hasDebtor = Boolean(sale.debtor_name || balance > 0);

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                <div className="flex items-center gap-3">
                    <button onClick={() => navigate('/sales')} className="p-2 rounded-xl border border-gray-200 dark:border-gray-700 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors">
                        <ArrowLeft className="w-5 h-5" />
                    </button>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Receipt {receiptNo}</h1>
                        <p className="text-xs text-gray-500">Transaction record & itemized details</p>
                    </div>
                </div>
                <button onClick={() => setShowReceiptModal(true)} className="btn-primary flex items-center gap-2">
                    <Printer className="w-4 h-4" />
                    Print Thermal Receipt
                </button>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div className="card p-5 space-y-2">
                    <div className="flex items-center gap-2 text-gray-500 text-xs font-bold uppercase tracking-wider">
                        <ShoppingCart className="w-4 h-4" />
                        <span>Sale Information</span>
                    </div>
                    <div className="space-y-1.5 text-sm pt-1">
                        <div className="flex justify-between"><span className="text-gray-500">Receipt #:</span> <span className="font-semibold">{receiptNo}</span></div>
                        {invoiceNo && invoiceNo !== receiptNo && (
                            <div className="flex justify-between"><span className="text-gray-500">Invoice #:</span> <span className="font-semibold">{invoiceNo}</span></div>
                        )}
                        <div className="flex justify-between"><span className="text-gray-500">Date:</span> <span>{formatDate(sale.created_at || sale.sale_date)}</span></div>
                        <div className="flex justify-between"><span className="text-gray-500">Status:</span> <span className="px-2 py-0.5 rounded-full text-xs font-bold uppercase bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">{sale.status || 'completed'}</span></div>
                    </div>
                </div>

                <div className="card p-5 space-y-2">
                    <div className="flex items-center gap-2 text-gray-500 text-xs font-bold uppercase tracking-wider">
                        <User className="w-4 h-4" />
                        <span>Customer Details</span>
                    </div>
                    <div className="space-y-1.5 text-sm pt-1">
                        <p className="font-bold text-gray-900 dark:text-white">{sale.customer?.name || 'Walk-in Customer'}</p>
                        {sale.customer?.phone && <p className="text-xs text-gray-500">Tel: {sale.customer.phone}</p>}
                        {sale.customer?.email && <p className="text-xs text-gray-500">{sale.customer.email}</p>}
                    </div>
                </div>

                <div className="card p-5 space-y-2">
                    <div className="flex items-center gap-2 text-gray-500 text-xs font-bold uppercase tracking-wider">
                        <CreditCard className="w-4 h-4" />
                        <span>Payment Summary</span>
                    </div>
                    <div className="space-y-1.5 text-sm pt-1">
                        <div className="flex justify-between"><span className="text-gray-500">Method:</span> <span className="font-bold uppercase text-blue-600 dark:text-blue-400">{methodLabel}</span></div>
                        <div className="flex justify-between"><span className="text-gray-500">Total:</span> <span className="font-bold text-gray-900 dark:text-white">{cur(sale.total || sale.total_amount)}</span></div>
                        <div className="flex justify-between"><span className="text-gray-500">Paid:</span> <span className="font-medium text-gray-700 dark:text-gray-300">{cur(sale.amount_paid ?? sale.paid_amount ?? sale.total)}</span></div>
                        {balance > 0 && (
                            <div className="flex justify-between"><span className="text-gray-500 font-medium">Balance Due:</span> <span className="font-bold text-amber-600 dark:text-amber-400">{cur(balance)}</span></div>
                        )}
                    </div>
                </div>
            </div>

            {/* Dedicated Debtor & Part-Payment Card */}
            {hasDebtor && (
                <div className="card p-5 border-l-4 border-l-amber-500 bg-amber-50/40 dark:bg-amber-950/20 space-y-3">
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-amber-200/60 dark:border-amber-900/40 pb-2.5">
                        <div className="flex items-center gap-2 text-amber-900 dark:text-amber-300 font-bold text-sm">
                            <AlertCircle className="w-5 h-5 text-amber-600 dark:text-amber-400" />
                            <span>Debtor & Part-Payment Record</span>
                        </div>
                        {balance > 0 ? (
                            <span className="px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-900 dark:bg-amber-900/60 dark:text-amber-200 border border-amber-200 dark:border-amber-800">
                                Outstanding Debt: {cur(balance)}
                            </span>
                        ) : (
                            <span className="px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                                Debt Fully Cleared
                            </span>
                        )}
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-sm pt-1">
                        <div>
                            <p className="text-xs text-gray-500 dark:text-gray-400 font-medium">Debtor Name</p>
                            <p className="font-bold text-gray-900 dark:text-white mt-0.5">
                                {sale.debtor_name || sale.customer?.name || 'Walk-in Debtor'}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-gray-500 dark:text-gray-400 font-medium">Debtor Phone</p>
                            <p className="font-semibold text-gray-900 dark:text-white mt-0.5 flex items-center gap-1.5">
                                <Phone className="w-3.5 h-3.5 text-gray-400" />
                                {sale.debtor_phone || sale.customer?.phone || '—'}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-gray-500 dark:text-gray-400 font-medium">Promised Payment Date</p>
                            <p className="font-semibold text-gray-900 dark:text-white mt-0.5 flex items-center gap-1.5">
                                <Calendar className="w-3.5 h-3.5 text-gray-400" />
                                {sale.promised_payment_date ? formatDate(sale.promised_payment_date) : 'Not specified'}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-gray-500 dark:text-gray-400 font-medium">Credit Reason / Notes</p>
                            <p className="text-gray-800 dark:text-gray-200 mt-0.5">
                                {sale.credit_reason || '—'}
                            </p>
                        </div>
                    </div>
                </div>
            )}

            <div className="card p-6 space-y-4">
                <h3 className="font-bold text-base">Purchased Items</h3>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b border-gray-200 dark:border-gray-700 text-left text-xs uppercase tracking-wider text-gray-500 pb-2">
                                <th className="py-2.5">Product Name</th>
                                <th className="text-right py-2.5">Unit Price</th>
                                <th className="text-center py-2.5">Quantity</th>
                                <th className="text-right py-2.5">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                            {(sale.items || []).map((item, i) => (
                                <tr key={i}>
                                    <td className="py-3 font-medium text-gray-900 dark:text-white">{item.product?.name || item.product_name}</td>
                                    <td className="text-right py-3">{cur(item.unit_price || item.selling_price)}</td>
                                    <td className="text-center py-3">
                                        {Number(item.pieces_per_unit) > 1 ? sellUnitDescription(item) : item.quantity}
                                    </td>
                                    <td className="text-right py-3 font-bold text-gray-900 dark:text-white">{cur(item.subtotal || item.total || (item.unit_price * item.quantity))}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            {/* Thermal Receipt Modal */}
            {showReceiptModal && (
                <ReceiptModal
                    sale={sale}
                    onClose={() => setShowReceiptModal(false)}
                />
            )}
        </div>
    );
};

export default SaleDetail;
