import React from 'react';
import { useAuth } from '../context/AuthContext';
import { useSettings } from '../context/SettingsContext';
import { useLocation, useNavigate } from 'react-router-dom';
import { Menu, LogOut } from 'lucide-react';
import NotificationBell from './NotificationBell';
import BackButton from './BackButton';

const pageNames = {
    '/dashboard': 'Dashboard', '/pos': 'Point of Sale', '/products': 'Products',
    '/categories': 'Categories', '/brands': 'Brands', '/customers': 'Customers',
    '/suppliers': 'Suppliers', '/purchases': 'Purchases', '/sales': 'Sales',
    '/expenses': 'Expenses', '/reports': 'Reports', '/users': 'Users', '/settings': 'Settings',
    '/branches': 'Branches', '/notifications': 'Notifications',
    '/audit-trail': 'Audit Trail', '/banks': 'Bank Accounts', '/todos': 'To-Do',
    '/transfers': 'Stock Transfers', '/inventory': 'Inventory', '/chat': 'Chat',
};

/**
 * Detail pages borrow the name of the list they belong to, so the top bar
 * never falls back to a bare "Overview".
 */
const resolvePageName = (pathname) => {
    if (pageNames[pathname]) {
        return pageNames[pathname];
    }

    const detailNames = {
        '/products/': 'Product',
        '/customers/': 'Customer',
        '/suppliers/': 'Supplier',
        '/sales/': 'Sale',
    };

    for (const [prefix, name] of Object.entries(detailNames)) {
        if (pathname.startsWith(prefix)) {
            return pathname === '/products/create' ? 'New Product' : `${name} Details`;
        }
    }

    if (pathname === '/purchases/create') {
        return 'New Purchase';
    }

    return 'Overview';
};

const TopBar = ({ onMenuClick }) => {
    const { user, logout } = useAuth();
    const { business } = useSettings();
    const location = useLocation();
    const navigate = useNavigate();
    const companyName = business?.name || 'Your Business';
    const currentPage = resolvePageName(location.pathname);

    const handleLogout = async () => {
        await logout();
        navigate('/login');
    };

    return (
        <header className="sticky top-0 z-30 flex items-center justify-between gap-2 px-4 sm:px-6 h-14 sm:h-16 border-b border-border bg-white/80 backdrop-blur-md">
            <div className="flex items-center gap-2 sm:gap-4 min-w-0">
                <button onClick={onMenuClick} className="lg:hidden p-2 -ml-1 rounded-lg hover:bg-muted transition-colors text-zinc-600 shrink-0" aria-label="Open menu">
                    <Menu className="w-5 h-5" />
                </button>
                <BackButton />
                <span className="sm:hidden font-semibold text-sm text-zinc-800 truncate">{currentPage}</span>
                <div className="hidden sm:flex items-center gap-2 text-sm min-w-0">
                    <span className="text-muted-foreground truncate max-w-[100px] sm:max-w-[180px]">{companyName}</span>
                    <span className="text-zinc-300">/</span>
                    <span className="font-medium text-zinc-700 truncate">{currentPage}</span>
                </div>
            </div>

            <div className="flex items-center gap-2 sm:gap-3">
                <NotificationBell />

                <div className="h-6 w-px bg-border mx-1 hidden sm:block" />

                <div className="flex items-center gap-2 sm:gap-3 min-w-0">
                    <div className="w-8 h-8 sm:w-9 sm:h-9 shrink-0 rounded-full bg-gradient-to-br from-primary to-accent flex items-center justify-center text-white text-sm font-semibold shadow-sm shadow-primary/30">
                        {(user?.name || 'U').charAt(0).toUpperCase()}
                    </div>
                    <div className="hidden md:block leading-tight min-w-0">
                        <p className="text-sm font-medium text-zinc-800 truncate max-w-[140px]">{user?.name || 'User'}</p>
                        <p className="text-xs text-muted-foreground capitalize">{user?.roles?.[0]?.name?.replace('_', ' ') || 'Role'}</p>
                    </div>
                </div>

                {/* Always-visible logout: icon-only on phones, labelled from sm up */}
                <button
                    onClick={handleLogout}
                    title="Logout"
                    className="shrink-0 flex items-center gap-1.5 rounded-lg border border-red-200 bg-red-50 px-2.5 py-2 text-sm font-semibold text-red-600 hover:bg-red-100 hover:border-red-300 transition-colors"
                >
                    <LogOut className="w-4 h-4" />
                    <span className="hidden sm:inline">Logout</span>
                </button>
            </div>
        </header>
    );
};

export default TopBar;
