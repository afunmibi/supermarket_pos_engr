import React, { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import api from '../services/api';
import { extractRows } from './DataTable';
import { formatCurrency } from '../utils/helpers';
import { useSettings } from '../context/SettingsContext';
import { Bell, BellRing, CheckCheck, Loader2, ShoppingCart, RotateCcw, Ban } from 'lucide-react';

const POLL_INTERVAL = 15000;

const typeStyles = {
    sale_completed: { icon: ShoppingCart, className: 'bg-emerald-50 text-emerald-600 border-emerald-100' },
    sale_voided: { icon: Ban, className: 'bg-red-50 text-red-600 border-red-100' },
    sale_returned: { icon: RotateCcw, className: 'bg-amber-50 text-amber-600 border-amber-100' },
    todo_reminder: { icon: BellRing, className: 'bg-amber-50 text-amber-600 border-amber-100' },
};

const relativeTime = (iso) => {
    if (!iso) return '';
    const seconds = Math.floor((Date.now() - new Date(iso).getTime()) / 1000);
    if (seconds < 60) return 'just now';
    if (seconds < 3600) return `${Math.floor(seconds / 60)}m ago`;
    if (seconds < 86400) return `${Math.floor(seconds / 3600)}h ago`;
    return `${Math.floor(seconds / 86400)}d ago`;
};

const NotificationBell = () => {
    const navigate = useNavigate();
    const { currencySymbol } = useSettings();
    const [open, setOpen] = useState(false);
    const [items, setItems] = useState([]);
    const [unreadCount, setUnreadCount] = useState(0);
    const [loading, setLoading] = useState(false);
    const wrapperRef = useRef(null);

    const refreshCount = async () => {
        if (typeof navigator !== 'undefined' && !navigator.onLine) return;
        try {
            const res = await api.get('/notifications/unread-count');
            setUnreadCount(res.data?.data?.count ?? 0);
        } catch {
            // keep the last known count when the poll fails
        }
    };

    const loadLatest = async () => {
        setLoading(true);
        try {
            const res = await api.get('/notifications', { params: { per_page: 8 } });
            setItems(extractRows(res.data?.data));
        } catch {
            setItems([]);
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        refreshCount();
        const timer = setInterval(refreshCount, POLL_INTERVAL);
        return () => clearInterval(timer);
    }, []);

    useEffect(() => {
        if (open) loadLatest();
    }, [open]);

    useEffect(() => {
        if (!open) return;
        const handleClickAway = (event) => {
            if (wrapperRef.current && !wrapperRef.current.contains(event.target)) setOpen(false);
        };
        document.addEventListener('mousedown', handleClickAway);
        return () => document.removeEventListener('mousedown', handleClickAway);
    }, [open]);

    const openNotification = async (notification) => {
        if (!notification.is_read) {
            try {
                await api.post(`/notifications/${notification.id}/read`);
                setUnreadCount((count) => Math.max(0, count - 1));
            } catch {
                // navigating is still useful even if the read flag fails
            }
        }
        setItems((prev) => prev.map((item) => (item.id === notification.id ? { ...item, is_read: true } : item)));
        setOpen(false);
        if (notification.url) navigate(notification.url);
    };

    const markAllRead = async () => {
        try {
            await api.post('/notifications/read-all');
            setItems((prev) => prev.map((item) => ({ ...item, is_read: true })));
            setUnreadCount(0);
        } catch {
            // ignore, the next poll will resync
        }
    };

    return (
        <div className="relative" ref={wrapperRef}>
            <button
                onClick={() => setOpen((value) => !value)}
                title="Notifications and reminders"
                className="relative p-2 rounded-lg text-muted-foreground hover:bg-muted hover:text-zinc-700 transition-colors"
            >
                <Bell className="w-5 h-5" />
                {unreadCount > 0 && (
                    <span className="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-red-500 text-white text-[10px] font-bold flex items-center justify-center ring-2 ring-white">
                        {unreadCount > 99 ? '99+' : unreadCount}
                    </span>
                )}
            </button>

            {open && (
                <div className="absolute right-0 mt-2 w-[380px] max-w-[92vw] bg-white border border-border rounded-xl shadow-2xl shadow-zinc-900/10 z-50 overflow-hidden">
                    <div className="flex items-center justify-between px-4 py-3 border-b border-border">
                        <div>
                            <p className="text-sm font-semibold text-zinc-800">Activity &amp; Reminders</p>
                            <p className="text-xs text-muted-foreground">
                                {unreadCount > 0 ? `${unreadCount} unread update${unreadCount === 1 ? '' : 's'}` : 'You are all caught up'}
                            </p>
                        </div>
                        {unreadCount > 0 && (
                            <button onClick={markAllRead} className="flex items-center gap-1 text-xs font-medium text-primary hover:underline">
                                <CheckCheck className="w-3.5 h-3.5" /> Mark all read
                            </button>
                        )}
                    </div>

                    <div className="max-h-[380px] overflow-y-auto divide-y divide-border">
                        {loading && items.length === 0 && (
                            <div className="py-10 flex justify-center"><Loader2 className="w-5 h-5 animate-spin text-zinc-400" /></div>
                        )}

                        {!loading && items.length === 0 && (
                            <div className="py-10 px-4 text-center text-sm text-muted-foreground">
                                Nothing yet. Sale activity and to-do reminders will appear here.
                            </div>
                        )}

                        {items.map((item) => {
                            const style = typeStyles[item.type] || typeStyles.sale_completed;
                            const Icon = style.icon;
                            return (
                                <button
                                    key={item.id}
                                    onClick={() => openNotification(item)}
                                    className={`w-full text-left px-4 py-3 flex gap-3 transition-colors hover:bg-zinc-50 ${item.is_read ? '' : 'bg-indigo-50/40'}`}
                                >
                                    <span className={`w-9 h-9 shrink-0 rounded-lg border flex items-center justify-center ${style.className}`}>
                                        <Icon className="w-4 h-4" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="flex items-center gap-2">
                                            <span className="text-sm font-medium text-zinc-800 truncate">{item.title}</span>
                                            {!item.is_read && <span className="w-2 h-2 rounded-full bg-primary shrink-0" />}
                                        </span>
                                        <span className="block text-xs text-muted-foreground mt-0.5 line-clamp-2">{item.message}</span>
                                        <span className="flex items-center gap-2 mt-1 text-[11px] text-zinc-500">
                                            {item.type === 'todo_reminder' ? (
                                                <span className={`font-semibold ${item.is_final ? 'text-red-600' : 'text-amber-600'}`}>
                                                    {item.is_final ? 'Final alert' : 'Reminder'}
                                                </span>
                                            ) : (
                                                <span className="font-semibold text-zinc-700">{formatCurrency(item.total, currencySymbol)}</span>
                                            )}
                                            <span>•</span>
                                            <span>{relativeTime(item.created_at)}</span>
                                        </span>
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    <div className="px-4 py-2.5 border-t border-border bg-zinc-50/70">
                        <button
                            onClick={() => { setOpen(false); navigate('/notifications'); }}
                            className="w-full text-center text-xs font-semibold text-primary hover:underline"
                        >
                            View all notifications
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
};

export default NotificationBell;
