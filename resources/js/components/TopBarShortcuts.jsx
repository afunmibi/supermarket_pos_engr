import React, { useEffect, useState } from 'react';
import { NavLink } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import api from '../services/api';
import { ListTodo, MessagesSquare, Wallet } from 'lucide-react';
import { clsx } from '../utils/helpers';

/*
 * Shortcuts that are useful from every screen live here rather than in the
 * sidebar. Each keeps its own colour so it is recognisable at a glance, and
 * the chat link carries the unread count.
 */
const shortcuts = [
  {
    icon: ListTodo,
    label: 'To-dos',
    path: '/todos',
    permission: 'todos.manage',
    tile: 'bg-amber-100 text-amber-700',
    active: 'from-amber-500 to-orange-500 shadow-amber-500/25',
  },
  {
    icon: MessagesSquare,
    label: 'Chat',
    path: '/chat',
    permission: 'chat.view',
    tile: 'bg-sky-100 text-sky-700',
    active: 'from-sky-500 to-indigo-500 shadow-sky-500/25',
  },
  {
    icon: Wallet,
    label: 'Salaries',
    path: '/salaries',
    permission: 'expenses.view',
    tile: 'bg-emerald-100 text-emerald-700',
    active: 'from-emerald-500 to-teal-500 shadow-emerald-500/25',
  },
];

const TopBarShortcuts = () => {
  const { hasPermission } = useAuth();
  const [chatUnread, setChatUnread] = useState(0);

  const visible = shortcuts.filter((item) => !item.permission || hasPermission(item.permission));
  const canChat = hasPermission('chat.view');

  useEffect(() => {
    if (!canChat) return undefined;

    let cancelled = false;

    const loadUnread = async () => {
      if (typeof navigator !== 'undefined' && !navigator.onLine) return;
      try {
        const response = await api.get('/chat/unread-count');
        if (!cancelled) {
          setChatUnread(response.data?.data?.unread ?? 0);
        }
      } catch {
        // The badge is a convenience; a failed poll must not disturb the user.
      }
    };

    loadUnread();
    const timer = setInterval(loadUnread, 60000);

    return () => {
      cancelled = true;
      clearInterval(timer);
    };
  }, [canChat]);

  if (visible.length === 0) return null;

  return (
    <div className="sticky top-14 z-20 flex h-11 items-center gap-2 overflow-x-auto border-b border-border bg-white/70 px-4 backdrop-blur-md sm:top-16 sm:px-6">
      <span className="hidden shrink-0 text-[10px] font-bold uppercase tracking-[0.18em] text-zinc-400 sm:inline">
        Quick links
      </span>
      <span className="hidden h-4 w-px shrink-0 bg-border sm:inline-block" />

      {visible.map((item) => {
        const Icon = item.icon;

        return (
          <NavLink
            key={item.path}
            to={item.path}
            className={({ isActive }) =>
              clsx(
                'group inline-flex shrink-0 items-center gap-2 rounded-full border px-2.5 py-1.5 text-xs font-semibold transition-all duration-150',
                isActive
                  ? clsx('border-transparent bg-gradient-to-r text-white shadow-md', item.active)
                  : 'border-zinc-200 bg-white text-zinc-600 hover:-translate-y-px hover:border-zinc-300 hover:text-zinc-900 hover:shadow-sm',
              )
            }
          >
            {({ isActive }) => (
              <>
                <span
                  className={clsx(
                    'flex h-5 w-5 items-center justify-center rounded-full transition-colors',
                    isActive ? 'bg-white/20 text-white' : item.tile,
                  )}
                >
                  <Icon className="h-3 w-3" />
                </span>
                <span>{item.label}</span>
                {item.path === '/chat' && chatUnread > 0 && (
                  <span
                    className={clsx(
                      'inline-flex min-w-[16px] items-center justify-center rounded-full px-1 text-[9.5px] font-extrabold leading-4 tnum',
                      isActive ? 'bg-white/25 text-white' : 'bg-rose-500 text-white',
                    )}
                    title={`${chatUnread} unread message${chatUnread === 1 ? '' : 's'}`}
                  >
                    {chatUnread > 99 ? '99+' : chatUnread}
                  </span>
                )}
              </>
            )}
          </NavLink>
        );
      })}
    </div>
  );
};

export default TopBarShortcuts;
