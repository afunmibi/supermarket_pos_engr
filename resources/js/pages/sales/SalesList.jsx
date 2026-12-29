import React, { useState, useEffect } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import api from '../../services/api';
import DataTable, { extractRows } from '../../components/DataTable';
import { formatCurrency, formatDate } from '../../utils/helpers';
import { ShoppingCart, CreditCard, ArrowRight, Building2, AlertCircle, CheckCircle2 } from 'lucide-react';
import { useSettings } from '../../context/SettingsContext';
import { useAuth } from '../../context/AuthContext';
import ExportButtons from '../../components/ExportButtons';

const getPaymentBadgeStyle = (method = '') => {
    const m = method.toLowerCase();
    if (m === 'moniepoint') return 'bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300 border-blue-200 dark:border-blue-800';
    if (m === 'kuda') return 'bg-purple-50 text-purple-700 dark:bg-purple-950/50 dark:text-purple-300 border-purple-200 dark:border-purple-800';
    if (m === 'opay') return 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800';
    if (m === 'palmpay') return 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300 border-amber-200 dark:border-amber-800';
    if (m === 'cash') return 'bg-green-50 text-green-700 dark:bg-green-950/50 dark:text-green-300 border-green-200 dark:border-green-800';
    if (m === 'bank_transfer') return 'bg-sky-50 text-sky-700 dark:bg-sky-950/50 dark:text-sky-300 border-sky-200 dark:border-sky-800';
    if (m === 'card' || m === 'pos') return 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800';
    return 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300 border-gray-200 dark:border-gray-700';
};

const renderPaymentBadge = (method) => {
    if (!method) return <span className="text-gray-400">—</span>;
    const label = method.replace(/_/g, ' ').toUpperCase();
    const style = getPaymentBadgeStyle(method);
    return (
        <span className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold border ${style}`}>
            <CreditCard className="w-3 h-3 shrink-0" />
            {label}
        </span>
    );
};

const SalesList = () => {
    const { currencySymbol } = useSettings();
    const { user } = useAuth();
    const navigate = useNavigate();
    const [searchParams, setSearchParams] = useSearchParams();

    const initialPaymentStatus = searchParams.get('payment_status') || '';
    const [paymentStatusFilter, setPaymentStatusFilter] = useState(initialPaymentStatus);
    const [sales, setSales] = useState([]);
    const [branches, setBranches] = useState([]);
    const [branchFilter, setBranchFilter] = useState('');
    const [loading, setLoading] = useState(true);

    const cur = (val) => formatCurrency(val, currencySymbol);

    const roleNames = user?.roles?.map((role) => role.name) || [];
    const isBusinessWide = roleNames.includes('admin') || roleNames.includes('super_admin');

    useEffect(() => {
        const urlStatus = searchParams.get('payment_status') || '';
        if (urlStatus !== paymentStatusFilter) {
            setPaymentStatusFilter(urlStatus);
        }
    }, [searchParams]);

    const handlePaymentFilterChange = (status) => {
        setPaymentStatusFilter(status);
        setSearchParams(prev => {
            const next = new URLSearchParams(prev);
            if (status) {
                next.set('payment_status', status);
            } else {
                next.delete('payment_status');
            }
            return next;
        });
    };

    useEffect(() => {
        setLoading(true);
        api.get('/sales', { 
            params: { 
                per_page: 200, 
                branch_id: branchFilter || undefined,
                payment_status: paymentStatusFilter || undefined,
            } 
        }).then(res => {
            setSales(extractRows(res.data?.data || res.data));
        }).catch(() => {}).finally(() => setLoading(false));
    }, [branchFilter, paymentStatusFilter]);

    useEffect(() => {
        if (!isBusinessWide) return;
        api.get('/branches').then(res => {
            setBranches(Array.isArray(res.data?.data) ? res.data.data : []);
        }).catch(() => {});
    }, [isBusinessWide]);

    const columns = [
        { 
            key: 'receipt_number', 
            label: 'Receipt #', 
            render: (row) => (
                <div className="flex items-center gap-2 max-w-[150px]">
                    <div className="w-7 h-7 rounded-lg bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 flex items-center justify-center font-bold text-xs shrink-0 border border-blue-100 dark:border-blue-800">
                        <ShoppingCart className="w-3.5 h-3.5" />
                    </div>
                    <span className="font-semibold text-gray-900 dark:text-white truncate" title={row.receipt_number || `#${row.id}`}>{row.receipt_number || `#${row.id}`}</span>
                </div>
            ) 
        },
        { 
            key: 'customer', 
            label: 'Customer / Debtor', 
            truncate: 170, 
            render: (row) => {
                const hasDebtor = !!row.debtor_name;
                return (
                    <div className="min-w-0">
                        <span className="font-medium text-gray-800 dark:text-gray-200 block truncate">
                            {row.customer?.name || 'Walk-in Customer'}
                        </span>
                        {hasDebtor && (
                            <span className="inline-flex items-center gap-1 text-xs font-semibold text-amber-700 dark:text-amber-400 mt-0.5 truncate" title={`Debtor: ${row.debtor_name}${row.debtor_phone ? ` (${row.debtor_phone})` : ''}`}>
                                <span className="w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0"></span>
                                <span className="truncate">Debtor: {row.debtor_name} {row.debtor_phone ? `(${row.debtor_phone})` : ''}</span>
                            </span>
                        )}
                    </div>
                );
            } 
        },
        ...(isBusinessWide ? [{
            key: 'items',
            label: 'Items Sold (Price)',
            hideBelow: 'xl',
            render: (row) => {
                const items = Array.isArray(row.items) ? row.items : [];
                if (!items.length) return <span className="text-gray-400 text-xs">—</span>;
                const summary = items.map((item) => {
                    const name = item.product?.name || item.product_name || 'Item';
                    const qty = Number(item.quantity || 0);
                    const price = Number(item.selling_price ?? item.unit_price ?? 0);
                    return `${name} x${qty} @ ${cur(price)}`;
                }).join(', ');
                const title = items.map((item) => {
                    const name = item.product?.name || item.product_name || 'Item';
                    const qty = Number(item.quantity || 0);
                    const price = Number(item.selling_price ?? item.unit_price ?? 0);
                    const line = Number(item.subtotal ?? item.total ?? (qty * price));
                    return `${name} — ${qty} × ${cur(price)} = ${cur(line)}`;
                }).join('\n');
                return (
                    <span className="block text-xs text-gray-700 dark:text-gray-300 max-w-[320px] truncate" title={title}>
                        {summary}
                    </span>
                );
            },
        }] : []),
        ...(isBusinessWide ? [{
            key: 'branch',
            label: 'Branch',
            hideBelow: 'xl',
            render: (row) => (
                <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700 max-w-[150px]">
                    <Building2 className="w-3 h-3 shrink-0" /> <span className="truncate">{row.branch?.name || 'Unassigned'}</span>
                </span>
            ),
        }] : []),
        { key: 'total', label: 'Total', render: (row) => <span className="font-bold text-gray-900 dark:text-white">{cur(row.total || row.total_amount)}</span> },
        { key: 'amount_paid', label: 'Paid', render: (row) => <span className="text-gray-700 dark:text-gray-300 font-medium">{cur(row.amount_paid ?? row.paid_amount ?? 0)}</span> },
        {
            key: 'balance',
            label: 'Balance Owed',
            render: (row) => {
                const bal = Number(row.balance || 0);
                if (bal > 0) {
                    return (
                        <span className="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                            Owes {cur(bal)}
                        </span>
                    );
                }
                return <span className="text-xs text-gray-400">Settled</span>;
            }
        },
        { 
            key: 'payment_methods', 
            label: 'Payment Method',
            hideBelow: 'lg', 
            render: (row) => {
                const methods = [];
                if (Array.isArray(row.payments) && row.payments.length > 0) {
                    row.payments.forEach(p => {
                        if (p.payment_method && !methods.includes(p.payment_method)) {
                            methods.push(p.payment_method);
                        }
                    });
                }
                if (methods.length === 0 && row.payment_method) {
                    methods.push(row.payment_method);
                }
                if (methods.length === 0) {
                    return <span className="text-gray-400 text-xs">—</span>;
                }
                return (
                    <div className="flex flex-wrap gap-1">
                        {methods.map(m => <React.Fragment key={m}>{renderPaymentBadge(m)}</React.Fragment>)}
                    </div>
                );
            } 
        },
        { 
            key: 'status', 
            label: 'Status', 
            render: (row) => {
                const bal = Number(row.balance || 0);
                const paid = Number(row.amount_paid ?? row.paid_amount ?? 0);
                const isPartial = row.payment_status === 'partial' || (bal > 0 && paid > 0);
                const isCredit = row.payment_status === 'credit' || (bal > 0 && paid === 0);

                if (isPartial) {
                    return (
                        <span className="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300">
                            Part Paid
                        </span>
                    );
                }
                if (isCredit) {
                    return (
                        <span className="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-800 dark:bg-rose-950/50 dark:text-rose-300">
                            Credit / Unpaid
                        </span>
                    );
                }

                const st = row.status || 'completed';
                const style = st === 'completed' 
                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300' 
                    : st === 'void' || st === 'cancelled'
                    ? 'bg-red-100 text-red-800 dark:bg-red-950/50 dark:text-red-300' 
                    : 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
                return (
                    <span className={`px-2.5 py-0.5 rounded-full text-xs font-semibold capitalize ${style}`}>
                        {st}
                    </span>
                );
            } 
        },
        { key: 'created_at', label: 'Date', render: (row) => formatDate(row.created_at || row.sale_date) },
        { 
            key: 'actions', 
            label: '', 
            sticky: true,
            render: (row) => (
                <button onClick={(e) => { e.stopPropagation(); navigate(`/sales/${row.id}`); }} title="View sale details" className="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-500 hover:text-gray-800 dark:hover:text-white transition-colors">
                    <ArrowRight className="w-4 h-4" />
                </button>
            ) 
        }
    ];

    const owingCount = sales.filter(s => Number(s.balance || 0) > 0).length;

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Sales History</h1>
                    <p className="text-gray-500 text-sm mt-0.5">
                        {isBusinessWide
                            ? 'Every sale across all branches, including debtors, part-payments, and cashier receipts'
                            : 'View all completed sales, part-payments, debtor balances, and receipts'}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {isBusinessWide && (
                        <select value={branchFilter} onChange={(e) => setBranchFilter(e.target.value)} className="input py-2 sm:w-56 text-sm">
                            <option value="">All branches</option>
                            {branches.map((branch) => (
                                <option key={branch.id} value={branch.id}>{branch.name}</option>
                            ))}
                        </select>
                    )}
                    <ExportButtons endpoint="/sales/export" params={{ branch_id: branchFilter || undefined, payment_status: paymentStatusFilter || undefined }} />
                </div>
            </div>

            {/* Quick Filter Tabs: All, Owing / Debtors, Fully Paid */}
            <div className="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    onClick={() => handlePaymentFilterChange('')}
                    className={`px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-all ${
                        paymentStatusFilter === ''
                            ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900 shadow-sm'
                            : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'
                    }`}
                >
                    All Sales
                </button>
                <button
                    type="button"
                    onClick={() => handlePaymentFilterChange('owing')}
                    className={`px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-all inline-flex items-center gap-1.5 ${
                        paymentStatusFilter === 'owing'
                            ? 'bg-amber-600 text-white shadow-sm'
                            : 'bg-amber-50 text-amber-900 border border-amber-200 hover:bg-amber-100 dark:bg-amber-950/40 dark:text-amber-200 dark:border-amber-800'
                    }`}
                >
                    <AlertCircle className="w-3.5 h-3.5 text-amber-500" />
                    <span>Part-Paid & Debtors (Owing)</span>
                    {paymentStatusFilter === 'owing' && sales.length > 0 && (
                        <span className="ml-1 px-1.5 py-0.2 rounded-full text-[10px] font-bold bg-white text-amber-700">
                            {sales.length}
                        </span>
                    )}
                </button>
                <button
                    type="button"
                    onClick={() => handlePaymentFilterChange('paid')}
                    className={`px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-all inline-flex items-center gap-1.5 ${
                        paymentStatusFilter === 'paid'
                            ? 'bg-emerald-600 text-white shadow-sm'
                            : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'
                    }`}
                >
                    <CheckCircle2 className="w-3.5 h-3.5 text-emerald-500" />
                    <span>Fully Paid</span>
                </button>
            </div>

            <DataTable 
                columns={columns} 
                data={sales} 
                loading={loading} 
                searchPlaceholder="Search sales by receipt #, customer name, debtor name, phone..." 
                onSearchParams={{ branch_id: branchFilter || undefined, payment_status: paymentStatusFilter || undefined }}
                onSearch={(term, cfg) => api.get('/sales', cfg)}
                rowsPerPage={15}
                rowClick={(row) => navigate(`/sales/${row.id}`)} 
            />
        </div>
    );
};

export default SalesList;
