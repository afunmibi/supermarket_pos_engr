import React, { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import api from '../../services/api';
import { extractRows } from '../../components/DataTable';
import { formatCurrency, formatDateTime } from '../../utils/helpers';
import { useSettings } from '../../context/SettingsContext';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import { Bell, BellRing, CheckCheck, Loader2, RefreshCw, ShoppingCart, RotateCcw, Ban, Trash2 } from 'lucide-react';

const POLL_INTERVAL = 20000;

const typeMeta = {
    sale_completed: { label: 'Sale', icon: ShoppingCart, className: 'bg-emerald-50 text-emerald-600 border-emerald-100' },
    sale_voided: { label: 'Voided', icon: Ban, className: 'bg-red-50 text-red-600 border-red-100' },
    sale_returned: { label: 'Returned', icon: RotateCcw, className: 'bg-amber-50 text-amber-600 border-amber-100' },
    todo_reminder: { label: 'To-do', icon: BellRing, className: 'bg-amber-50 text-amber-600 border-amber-100' },
};

const NotificationsPage = () => {
    const { currencySymbol } = useSettings();
    const { hasPermission } = useAuth();
    const canViewBranches = hasPermission('branches.view');
    const { toast } = useToast();
    const navigate = useNavigate();

    const [notifications, setNotifications] = useState([]);
    const [branches, setBranches] = useState([]);
    const [unreadCount, setUnreadCount] = useState(0);
    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);
    const [filters, setFilters] = useState({ unreadOnly: false, type: '', branchId: '' });

    const cur = (value) => formatCurrency(value, currencySymbol);

    const load = useCallback(async (showSpinner = false) => {
        if (showSpinner) setLoading(true);
        setRefreshing(true);
        try {
            const res = await api.get('/notifications', {
                params: {
                    per_page: 100,
                    unread_only: filters.unreadOnly ? 1 : undefined,
                    type: filters.type || undefined,
                    branch_id: filters.branchId || undefined,
                },
            });
            setNotifications(extractRows(res.data?.data));
            setUnreadCount(res.data?.unread_count ?? 0);
        } catch {
            toast({ title: 'Error', description: 'Failed to load branch notifications', type: 'error' });
        } finally {
            setLoading(false);
            setRefreshing(false);
        }
    }, [filters, toast]);

    useEffect(() => { load(true); }, [load]);

    useEffect(() => {
        const timer = setInterval(() => load(false), POLL_INTERVAL);
        return () => clearInterval(timer);
    }, [load]);

    useEffect(() => {
        if (!canViewBranches) return;
        api.get('/branches').then((res) => {
            setBranches(Array.isArray(res.data?.data) ? res.data.data : []);
        }).catch(() => {});
    }, [canViewBranches]);

    const markAllRead = async () => {
        try {
            const res = await api.post('/notifications/read-all');
            toast({ title: 'Updated', description: res.data?.message || 'Notifications marked as read', type: 'success' });
            load(false);
        } catch {
            toast({ title: 'Error', description: 'Could not mark notifications as read', type: 'error' });
        }
    };

    const openNotification = async (notification) => {
        if (!notification.is_read) {
            try { await api.post(`/notifications/${notification.id}/read`); } catch { /* ignore */ }
        }
        if (notification.url) navigate(notification.url);
        else load(false);
    };

    const removeNotification = async (event, notification) => {
        event.stopPropagation();
        try {
            await api.delete(`/notifications/${notification.id}`);
            setNotifications((prev) => prev.filter((item) => item.id !== notification.id));
            setUnreadCount((count) => (notification.is_read ? count : Math.max(0, count - 1)));
        } catch {
            toast({ title: 'Error', description: 'Could not delete the notification', type: 'error' });
        }
    };

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight flex items-center gap-2">
                        <Bell className="w-6 h-6 text-primary" /> Branch Notifications
                    </h1>
                    <p className="text-gray-500 text-sm mt-0.5">
                        Every sale, void and return lands here in real time, along with to-do reminders that ring from three days before the date.
                        {unreadCount > 0 && <span className="ml-1 font-semibold text-primary">{unreadCount} unread.</span>}
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    <button
                        onClick={() => load(false)}
                        className="btn-secondary text-sm py-2 px-3 flex items-center gap-2"
                        disabled={refreshing}
                    >
                        <RefreshCw className={`w-4 h-4 ${refreshing ? 'animate-spin' : ''}`} /> Refresh
                    </button>
                    <button onClick={markAllRead} disabled={unreadCount === 0} className="btn-primary text-sm py-2 px-4 flex items-center gap-2 disabled:opacity-50">
                        <CheckCheck className="w-4 h-4" /> Mark all read
                    </button>
                </div>
            </div>

            <div className="card p-4 flex flex-col sm:flex-row gap-3 sm:items-center">
                <label className="flex items-center gap-2 text-sm text-zinc-700">
                    <input
                        type="checkbox"
                        checked={filters.unreadOnly}
                        onChange={(e) => setFilters((f) => ({ ...f, unreadOnly: e.target.checked }))}
                        className="rounded border-zinc-300"
                    />
                    Unread only
                </label>

                <select
                    value={filters.type}
                    onChange={(e) => setFilters((f) => ({ ...f, type: e.target.value }))}
                    className="input py-2 sm:w-48"
                >
                    <option value="">All activity</option>
                    <option value="sale_completed">Sales</option>
                    <option value="sale_voided">Voided sales</option>
                    <option value="sale_returned">Returns</option>
                    <option value="todo_reminder">To-do reminders</option>
                </select>

                {canViewBranches && (
                    <select
                        value={filters.branchId}
                        onChange={(e) => setFilters((f) => ({ ...f, branchId: e.target.value }))}
                        className="input py-2 sm:w-56"
                    >
                        <option value="">All branches</option>
                        {branches.map((branch) => (
                            <option key={branch.id} value={branch.id}>{branch.name}</option>
                        ))}
                    </select>
                )}

                <span className="text-xs text-muted-foreground sm:ml-auto">
                    Auto-refreshing every {POLL_INTERVAL / 1000}s
                </span>
            </div>

            {loading ? (
                <div className="py-20 flex justify-center"><Loader2 className="w-6 h-6 animate-spin text-zinc-400" /></div>
            ) : notifications.length === 0 ? (
                <div className="text-center py-20 px-6 border border-dashed border-border rounded-xl bg-white/60">
                    <Bell className="w-8 h-8 mx-auto mb-3 text-zinc-200" />
                    <p className="text-sm text-muted-foreground">No branch activity matches these filters yet.</p>
                </div>
            ) : (
                <div className="space-y-3">
                    {notifications.map((notification) => {
                        const meta = typeMeta[notification.type] || typeMeta.sale_completed;
                        const Icon = meta.icon;
                        return (
                            <div
                                key={notification.id}
                                onClick={() => openNotification(notification)}
                                className={`card p-4 flex gap-4 cursor-pointer transition-colors hover:border-primary/40 ${notification.is_read ? '' : 'border-l-4 border-l-primary'}`}
                            >
                                <span className={`w-11 h-11 shrink-0 rounded-xl border flex items-center justify-center ${meta.className}`}>
                                    <Icon className="w-5 h-5" />
                                </span>

                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="font-semibold text-zinc-800">{notification.title}</p>
                                        <span className="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-zinc-100 text-zinc-600">{meta.label}</span>
                                        {!notification.is_read && <span className="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-600">New</span>}
                                    </div>

                                    <p className="text-sm text-zinc-600 mt-1">{notification.message}</p>

                                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 mt-2 text-xs text-zinc-500">
                                        {notification.type === 'todo_reminder' ? (
                                            <>
                                                <span>Due: <span className="font-medium text-zinc-700">{notification.due_date ? formatDateTime(notification.due_date) : '—'}</span></span>
                                                <span className={notification.is_final ? 'font-semibold text-red-600' : 'text-amber-600'}>
                                                    {notification.is_final ? 'Final alert' : 'Reminder'}
                                                </span>
                                            </>
                                        ) : (
                                            <>
                                                <span>Branch: <span className="font-medium text-zinc-700">{notification.branch_name || '—'}</span></span>
                                                <span>Receipt: <span className="font-medium text-zinc-700">{notification.receipt_number || '—'}</span></span>
                                                <span>Items: <span className="font-medium text-zinc-700">{notification.items_count}</span></span>
                                                <span>Total: <span className="font-semibold text-zinc-800">{cur(notification.total)}</span></span>
                                                <span>Status: <span className="font-medium capitalize text-zinc-700">{(notification.payment_status || 'paid').replace('_', ' ')}</span></span>
                                            </>
                                        )}
                                        <span>{formatDateTime(notification.created_at)}</span>
                                    </div>
                                </div>

                                <button
                                    onClick={(event) => removeNotification(event, notification)}
                                    title="Delete notification"
                                    className="self-start p-2 rounded-lg text-zinc-400 hover:bg-red-50 hover:text-red-500 transition-colors"
                                >
                                    <Trash2 className="w-4 h-4" />
                                </button>
                            </div>
                        );
                    })}
                </div>
            )}
        </div>
    );
};

export default NotificationsPage;
