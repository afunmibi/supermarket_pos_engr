import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import api from '../../services/api';
import { relativeTime, formatDateTime } from '../../utils/helpers';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import {
    MessagesSquare, Send, Building2, Loader2, RefreshCw, Bell, Inbox, User,
} from 'lucide-react';

const POLL_INTERVAL = 5000;

/**
 * Head office to branch office chat.
 *
 * Every branch office shares one conversation with the head office. Head
 * office staff can work in any of them; branch staff only ever see their own
 * branch's conversation.
 */
const ChatPage = () => {
    const { user } = useAuth();
    const { toast } = useToast();

    const [conversations, setConversations] = useState([]);
    const [activeBranch, setActiveBranch] = useState(null);
    const [messages, setMessages] = useState([]);
    const [body, setBody] = useState('');
    const [loading, setLoading] = useState(true);
    const [loadingMessages, setLoadingMessages] = useState(false);
    const [sending, setSending] = useState(false);
    const [refreshing, setRefreshing] = useState(false);

    const threadRef = useRef(null);
    const lastMessageId = useRef(0);

    const loadConversations = useCallback(async (silent = false) => {
        if (! silent) setRefreshing(true);

        try {
            const res = await api.get('/chat/conversations');
            const list = Array.isArray(res.data?.data) ? res.data.data : [];
            setConversations(list);

            // Open the first conversation on arrival, but never steal the
            // conversation the user is already reading.
            setActiveBranch((current) => {
                if (current && list.some((c) => c.branch_id === current)) return current;
                return list.length ? list[0].branch_id : null;
            });
        } catch {
            if (! silent) {
                toast({ title: 'Error', description: 'Failed to load conversations', type: 'error' });
            }
        } finally {
            setLoading(false);
            setRefreshing(false);
        }
    }, [toast]);

    const loadMessages = useCallback(async (branchId, silent = false) => {
        if (! branchId) {
            setMessages([]);
            return;
        }

        if (! silent) setLoadingMessages(true);

        try {
            const res = await api.get('/chat/messages', { params: { branch_id: branchId } });
            const list = Array.isArray(res.data?.data?.messages) ? res.data.data.messages : [];
            setMessages(list);

            const newest = list.length ? list[list.length - 1].id : 0;
            const isNew = newest > lastMessageId.current;
            lastMessageId.current = newest;

            // A conversation that gains messages while it is open is read.
            if (isNew) {
                api.post('/chat/read', { branch_id: branchId }).catch(() => {});
                loadConversations(true);
            }
        } catch {
            if (! silent) {
                toast({ title: 'Error', description: 'Failed to load messages', type: 'error' });
            }
        } finally {
            setLoadingMessages(false);
        }
    }, [toast, loadConversations]);

    useEffect(() => { loadConversations(); }, [loadConversations]);

    useEffect(() => {
        lastMessageId.current = 0;
        loadMessages(activeBranch);
    }, [activeBranch, loadMessages]);

    // Keep the thread fresh while the page is open.
    useEffect(() => {
        const timer = setInterval(() => {
            loadConversations(true);
            loadMessages(activeBranch, true);
        }, POLL_INTERVAL);

        return () => clearInterval(timer);
    }, [activeBranch, loadConversations, loadMessages]);

    // Stick to the newest message as the thread grows.
    useEffect(() => {
        const el = threadRef.current;
        if (el) el.scrollTop = el.scrollHeight;
    }, [messages.length, activeBranch]);

    const activeConversation = useMemo(
        () => conversations.find((c) => c.branch_id === activeBranch) || null,
        [conversations, activeBranch],
    );

    const totalUnread = useMemo(
        () => conversations.reduce((sum, c) => sum + (c.unread || 0), 0),
        [conversations],
    );

    const handleSend = async (event) => {
        event.preventDefault();

        const text = body.trim();
        if (! text || ! activeBranch) return;

        setSending(true);

        try {
            const res = await api.post('/chat/messages', {
                branch_id: activeBranch,
                body: text,
            });

            if (res.data?.data) {
                setMessages((prev) => [...prev, res.data.data]);
                lastMessageId.current = Math.max(lastMessageId.current, res.data.data.id);
            }

            setBody('');
            loadConversations(true);
        } catch (err) {
            const errors = err.response?.data?.errors || {};
            toast({
                title: 'Message not sent',
                description: Object.values(errors)[0]?.[0] || err.response?.data?.message || 'Could not send the message',
                type: 'error',
            });
        } finally {
            setSending(false);
        }
    };

    const isHeadOffice = user?.is_main_store;

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight flex items-center gap-2">
                        <MessagesSquare className="w-6 h-6 text-primary" /> Chat
                    </h1>
                    <p className="text-gray-500 text-sm mt-0.5">
                        {isHeadOffice
                            ? 'Talk to each branch office and keep every outlet in step'
                            : 'Your conversation with the head office'}
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    {totalUnread > 0 && (
                        <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-primary/10 text-primary">
                            <Bell className="w-3.5 h-3.5" /> {totalUnread} unread
                        </span>
                    )}
                    <button
                        onClick={() => { loadConversations(); loadMessages(activeBranch); }}
                        title="Refresh"
                        className="btn-secondary flex items-center justify-center gap-2 text-sm"
                    >
                        <RefreshCw className={`w-4 h-4 ${refreshing ? 'animate-spin' : ''}`} />
                    </button>
                </div>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-[300px_1fr] gap-4 items-start">
                {/* Conversations */}
                <div className="card p-0 overflow-hidden">
                    <div className="px-4 py-3 border-b border-border flex items-center gap-2">
                        <Building2 className="w-4 h-4 text-primary" />
                        <p className="text-sm font-semibold">
                            {isHeadOffice ? 'Branch offices' : 'Conversation'}
                        </p>
                    </div>

                    {loading ? (
                        <div className="py-10 flex justify-center"><Loader2 className="w-5 h-5 animate-spin text-zinc-400" /></div>
                    ) : conversations.length === 0 ? (
                        <div className="px-4 py-10 text-center">
                            <Inbox className="w-7 h-7 mx-auto text-zinc-300 mb-2" />
                            <p className="text-xs text-muted-foreground">No branch offices to talk to yet.</p>
                        </div>
                    ) : (
                        <div className="max-h-[520px] overflow-y-auto">
                            {conversations.map((conversation) => {
                                const isActive = conversation.branch_id === activeBranch;

                                return (
                                    <button
                                        key={conversation.branch_id}
                                        onClick={() => setActiveBranch(conversation.branch_id)}
                                        className={`w-full text-left px-4 py-3 border-b border-border last:border-b-0 transition-colors ${
                                            isActive ? 'bg-primary/5 border-l-2 border-l-primary' : 'hover:bg-muted/50'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="text-sm font-semibold text-gray-900 dark:text-white truncate">
                                                {conversation.branch_name}
                                            </p>
                                            {conversation.unread > 0 && (
                                                <span className="shrink-0 min-w-[20px] text-center px-1.5 py-0.5 rounded-full bg-primary text-white text-[10px] font-bold">
                                                    {conversation.unread}
                                                </span>
                                            )}
                                        </div>
                                        <p className="text-xs text-muted-foreground truncate mt-0.5">
                                            {conversation.last_message || 'No messages yet'}
                                        </p>
                                        {conversation.last_message_at && (
                                            <p className="text-[10px] text-muted-foreground/80 mt-0.5">
                                                {relativeTime(conversation.last_message_at)}
                                            </p>
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    )}
                </div>

                {/* Thread */}
                <div className="card p-0 overflow-hidden flex flex-col min-h-[520px]">
                    <div className="px-4 py-3 border-b border-border flex items-center justify-between gap-3">
                        <div className="min-w-0">
                            <p className="text-sm font-semibold truncate">
                                {activeConversation?.branch_name || 'Select a conversation'}
                            </p>
                            <p className="text-[11px] text-muted-foreground">
                                {activeConversation
                                    ? 'Messages are shared with the head office and this branch'
                                    : 'Pick a branch office on the left to start talking'}
                            </p>
                        </div>
                    </div>

                    <div ref={threadRef} className="flex-1 overflow-y-auto px-4 py-4 space-y-3 bg-muted/20">
                        {loadingMessages ? (
                            <div className="py-10 flex justify-center"><Loader2 className="w-5 h-5 animate-spin text-zinc-400" /></div>
                        ) : messages.length === 0 ? (
                            <div className="h-full flex flex-col items-center justify-center text-center py-12">
                                <MessagesSquare className="w-8 h-8 text-zinc-300 mb-2" />
                                <p className="text-sm text-muted-foreground">No messages yet.</p>
                                <p className="text-xs text-muted-foreground mt-1">Start the conversation below.</p>
                            </div>
                        ) : (
                            messages.map((message) => (
                                <div key={message.id} className={`flex ${message.is_mine ? 'justify-end' : 'justify-start'}`}>
                                    <div className={`max-w-[80%] sm:max-w-[70%] rounded-2xl px-3.5 py-2 ${
                                        message.is_mine
                                            ? 'bg-primary text-white rounded-br-sm'
                                            : 'bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-100 border border-border rounded-bl-sm'
                                    }`}>
                                        {! message.is_mine && (
                                            <p className="text-[11px] font-semibold mb-0.5 text-primary">{message.sender_name}</p>
                                        )}
                                        <p className="text-sm whitespace-pre-wrap break-words">{message.body}</p>
                                        <p className={`text-[10px] mt-1 ${message.is_mine ? 'text-white/70' : 'text-muted-foreground'}`}>
                                            {formatDateTime(message.created_at)}
                                        </p>
                                    </div>
                                </div>
                            ))
                        )}
                    </div>

                    <form onSubmit={handleSend} className="border-t border-border p-3 flex items-end gap-2">
                        <textarea
                            value={body}
                            onChange={(e) => setBody(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter' && ! e.shiftKey) {
                                    e.preventDefault();
                                    handleSend(e);
                                }
                            }}
                            rows={1}
                            disabled={! activeBranch}
                            placeholder={activeBranch ? 'Write a message to this branch office...' : 'Select a conversation first'}
                            className="input flex-1 resize-none max-h-28"
                        />
                        <button
                            type="submit"
                            disabled={sending || ! body.trim() || ! activeBranch}
                            className="btn-primary px-3.5 py-2.5 flex items-center gap-2 disabled:opacity-50"
                        >
                            {sending ? <Loader2 className="w-4 h-4 animate-spin" /> : <Send className="w-4 h-4" />}
                            <span className="hidden sm:inline text-sm">Send</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    );
};

export default ChatPage;
