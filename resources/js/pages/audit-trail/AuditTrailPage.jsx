import React, { useCallback, useEffect, useState } from 'react';
import api from '../../services/api';
import { useToast } from '../../context/ToastContext';
import { formatDateTime, relativeTime } from '../../utils/helpers';
import {
    ClipboardList, RefreshCw, ChevronLeft, ChevronRight, Loader2,
    Plus, PencilLine, Trash2, Building2, Package, Users, Receipt, Wallet,
} from 'lucide-react';

const ACTIONS = [
    { value: 'created', label: 'Created', tone: 'bg-emerald-50 text-emerald-700 border-emerald-200', icon: Plus },
    { value: 'updated', label: 'Updated', tone: 'bg-blue-50 text-blue-700 border-blue-200', icon: PencilLine },
    { value: 'deleted', label: 'Deleted', tone: 'bg-rose-50 text-rose-700 border-rose-200', icon: Trash2 },
];

const MODULES = [
    'Sale', 'Purchase', 'Product', 'Category', 'Brand', 'Supplier', 'Customer',
    'Expense', 'User', 'Branch', 'Business', 'Setting',
];

const actionMeta = (action) => ACTIONS.find((a) => a.value === action) || ACTIONS[1];

const moduleIcon = (module) => {
    switch (module) {
        case 'Sale':
        case 'Purchase':
            return Receipt;
        case 'Product':
        case 'Category':
        case 'Brand':
            return Package;
        case 'User':
        case 'Customer':
            return Users;
        case 'Expense':
            return Wallet;
        case 'Branch':
        case 'Business':
        case 'Setting':
            return Building2;
        default:
            return ClipboardList;
    }
};

const AuditTrailPage = () => {
    const { toast } = useToast();
    const [loading, setLoading] = useState(true);
    const [logs, setLogs] = useState([]);
    const [meta, setMeta] = useState({});
    const [summary, setSummary] = useState(null);
    const [filters, setFilters] = useState({ startDate: '', endDate: '', action: '', module: '' });

    const load = useCallback(async (page = 1) => {
        setLoading(true);
        try {
            const params = { page, per_page: 25 };
            if (filters.startDate) params.start_date = filters.startDate;
            if (filters.endDate) params.end_date = filters.endDate;
            if (filters.action) params.action = filters.action;
            if (filters.module) params.module = filters.module;

            const res = await api.get('/audit-trail', { params });
            const payload = res.data || {};
            setLogs(Array.isArray(payload.data?.data) ? payload.data.data : []);
            setMeta(payload.data || {});
            setSummary(payload.summary || null);
        } catch {
            toast({ title: 'Error', description: 'Failed to load the audit trail', type: 'error' });
        } finally {
            setLoading(false);
        }
    }, [filters, toast]);

    useEffect(() => { load(1); }, [load]);

    const currentPage = meta.current_page || 1;
    const lastPage = meta.last_page || 1;
    const total = meta.total || 0;

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div className="flex items-center gap-3">
                    <div className="p-2.5 rounded-xl bg-gradient-to-br from-purple-500 to-violet-600 text-white shadow-sm">
                        <ClipboardList className="w-5 h-5" />
                    </div>
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Audit Trail</h1>
                        <p className="text-sm text-muted-foreground">
                            Every create, update and delete recorded across the business.
                        </p>
                    </div>
                </div>
                <button onClick={() => load(currentPage)} className="btn-secondary flex items-center gap-2 text-sm">
                    <RefreshCw className={`w-4 h-4 ${loading ? 'animate-spin' : ''}`} /> Refresh
                </button>
            </div>

            <div className="card p-4">
                <div className="flex flex-wrap items-end gap-3">
                    <div>
                        <label className="block text-xs font-medium text-muted-foreground mb-1">From</label>
                        <input
                            type="date"
                            className="input"
                            value={filters.startDate}
                            onChange={(e) => setFilters((f) => ({ ...f, startDate: e.target.value }))}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted-foreground mb-1">To</label>
                        <input
                            type="date"
                            className="input"
                            value={filters.endDate}
                            onChange={(e) => setFilters((f) => ({ ...f, endDate: e.target.value }))}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted-foreground mb-1">Action</label>
                        <select
                            className="input"
                            value={filters.action}
                            onChange={(e) => setFilters((f) => ({ ...f, action: e.target.value }))}
                        >
                            <option value="">All actions</option>
                            {ACTIONS.map((a) => <option key={a.value} value={a.value}>{a.label}</option>)}
                        </select>
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted-foreground mb-1">Module</label>
                        <select
                            className="input"
                            value={filters.module}
                            onChange={(e) => setFilters((f) => ({ ...f, module: e.target.value }))}
                        >
                            <option value="">All modules</option>
                            {MODULES.map((m) => <option key={m} value={m}>{m}</option>)}
                        </select>
                    </div>
                    <button
                        onClick={() => setFilters({ startDate: '', endDate: '', action: '', module: '' })}
                        className="btn-secondary text-sm"
                    >
                        Clear
                    </button>
                </div>
            </div>

            {summary && (
                <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
                    <div className="card p-4">
                        <p className="text-xs uppercase tracking-wide text-muted-foreground">Total events</p>
                        <p className="text-2xl font-bold mt-1">{summary.total ?? 0}</p>
                    </div>
                    {ACTIONS.map(({ value, label, tone, icon: Icon }) => (
                        <div key={value} className="card p-4">
                            <p className={`inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-semibold border ${tone}`}>
                                <Icon className="w-3 h-3" /> {label}
                            </p>
                            <p className="text-2xl font-bold mt-2">{summary.by_action?.[value] ?? 0}</p>
                        </div>
                    ))}
                </div>
            )}

            {loading ? (
                <div className="py-20 flex justify-center"><Loader2 className="w-6 h-6 animate-spin text-zinc-400" /></div>
            ) : logs.length === 0 ? (
                <div className="card p-10 text-center">
                    <ClipboardList className="w-10 h-10 mx-auto mb-3 text-zinc-200" />
                    <p className="text-sm text-muted-foreground">No audit events recorded for these filters yet.</p>
                </div>
            ) : (
                <div className="card overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="bg-zinc-50/80">
                                <tr className="text-left text-[11px] uppercase tracking-wider text-muted-foreground">
                                    <th className="px-4 py-3 font-semibold">When</th>
                                    <th className="px-4 py-3 font-semibold">Action</th>
                                    <th className="px-4 py-3 font-semibold">Module</th>
                                    <th className="px-4 py-3 font-semibold">Description</th>
                                    <th className="px-4 py-3 font-semibold">User</th>
                                    <th className="px-4 py-3 font-semibold">IP</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {logs.map((log) => {
                                    const meta = actionMeta(log.action);
                                    const Icon = meta.icon;
                                    const ModuleIcon = moduleIcon(log.module);

                                    return (
                                        <tr key={log.id} className="hover:bg-zinc-50/60">
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <p className="font-medium">{formatDateTime(log.created_at)}</p>
                                                <p className="text-[11px] text-muted-foreground">{relativeTime(log.created_at)}</p>
                                            </td>
                                            <td className="px-4 py-3">
                                                <span className={`inline-flex items-center gap-1.5 px-2 py-1 rounded-full text-[11px] font-semibold border ${meta.tone}`}>
                                                    <Icon className="w-3 h-3" /> {meta.label}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">
                                                <span className="inline-flex items-center gap-1.5 text-xs font-medium text-zinc-600">
                                                    <ModuleIcon className="w-3.5 h-3.5 text-zinc-400" /> {log.module}
                                                    {log.record_id != null && <span className="text-zinc-400">#{log.record_id}</span>}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-zinc-700">{log.description || '—'}</td>
                                            <td className="px-4 py-3">
                                                {log.user ? (
                                                    <div className="flex items-center gap-2">
                                                        <span className="w-6 h-6 rounded-full bg-gradient-to-br from-primary to-accent text-white text-[10px] font-semibold flex items-center justify-center">
                                                            {log.user.name?.charAt(0).toUpperCase() || 'U'}
                                                        </span>
                                                        <span className="text-xs">{log.user.name}</span>
                                                    </div>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">System</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-muted-foreground">{log.ip_address || '—'}</td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-t border-border">
                        <p className="text-xs text-muted-foreground">
                            Showing {meta.from ?? 0}–{meta.to ?? 0} of {total} events
                        </p>
                        <div className="flex items-center gap-2">
                            <button
                                onClick={() => load(currentPage - 1)}
                                disabled={currentPage <= 1}
                                className="btn-secondary text-xs py-1.5 px-2.5 disabled:opacity-40"
                            >
                                <ChevronLeft className="w-4 h-4" />
                            </button>
                            <span className="text-xs text-muted-foreground">Page {currentPage} of {lastPage}</span>
                            <button
                                onClick={() => load(currentPage + 1)}
                                disabled={currentPage >= lastPage}
                                className="btn-secondary text-xs py-1.5 px-2.5 disabled:opacity-40"
                            >
                                <ChevronRight className="w-4 h-4" />
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
};

export default AuditTrailPage;
