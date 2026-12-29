import React from 'react';
import { NavLink, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { useSettings } from '../context/SettingsContext';
import { ShoppingCart, Package, Users, Settings, Shield, Heart, DollarSign, Tag, Truck, Receipt, LogOut, PanelLeftClose, PanelLeft, Beer, Gauge, Search, Building2, Bell, ShieldCheck, ArrowLeftRight, Boxes, Landmark, X } from 'lucide-react';

const Sidebar = ({ collapsed, onToggle, mobileOpen, onMobileClose }) => {
    const { user, logout, hasPermission } = useAuth();
    const { business } = useSettings();
    const navigate = useNavigate();

    const companyName = business?.name || 'Your Business';
    const logoSrc = business?.logo ? (business.logo.startsWith('http') ? business.logo : `/storage/${business.logo}`) : null;

    const handleLogout = async () => {
        await logout();
        navigate('/login');
    };

    const nav = [
        { section: 'Overview', items: [
            // To-dos and chat live in the quick-links strip under the top bar
            // so the menu stays focused on the day-to-day screens.
            { icon: Gauge, label: 'Dashboard', path: '/dashboard', permission: 'dashboard.view' },
            { icon: ShoppingCart, label: 'Point of Sale', path: '/pos', permission: 'pos.access' },
        ]},
        { section: 'Inventory', items: [
            { icon: Package, label: 'Products', path: '/products', permission: 'products.view' },
            { icon: Tag, label: 'Categories', path: '/categories', permission: 'categories.view' },
            { icon: Shield, label: 'Brands', path: '/brands', permission: 'brands.view' },
            { icon: Truck, label: 'Suppliers', path: '/suppliers', permission: 'suppliers.view' },
            { icon: Search, label: 'Purchases', path: '/purchases', permission: 'purchases.view' },
            { icon: ArrowLeftRight, label: 'Transfers', path: '/transfers', permission: 'transfers.receive' },
            { icon: Boxes, label: 'Stock Adjustments', path: '/inventory', permission: 'inventory.adjust' },
        ]},
        { section: 'Sales', items: [
            { icon: Users, label: 'Customers', path: '/customers', permission: 'customers.view' },
            { icon: Receipt, label: 'Sales', path: '/sales', permission: 'sales.view' },
            { icon: DollarSign, label: 'Expenses', path: '/expenses', permission: 'expenses.view' },
        ]},
        { section: 'Manage', items: [
            { icon: Heart, label: 'Reports', path: '/reports', permission: 'reports.sales' },
            { icon: Building2, label: 'Branches', path: '/branches', permission: 'branches.view' },
            { icon: Landmark, label: 'Bank Accounts', path: '/banks', permission: 'branches.view' },
            { icon: Bell, label: 'Notifications', path: '/notifications', permission: 'notifications.view' },
            { icon: ShieldCheck, label: 'Audit Trail', path: '/audit-trail', permission: 'settings.view' },
            { icon: Users, label: 'Users', path: '/users', permission: 'users.view' },
            { icon: Settings, label: 'Settings', path: '/settings', permission: 'settings.view' },
        ]},
    ].map(group => ({
        ...group,
        items: group.items.filter(item => !item.permission || hasPermission(item.permission)),
    })).filter(group => group.items.length > 0);

    const NavLinkCls = ({ isActive, collapsed }) =>
        `group flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-all duration-150
         ${isActive
            ? 'bg-blue-500/30 text-white shadow-sm ring-1 ring-blue-400/50'
            : 'text-slate-300 hover:bg-white/10 hover:text-blue-300'}
         ${collapsed ? 'justify-center' : ''}`;

    return (
        <>
            {mobileOpen && (
                <div className="fixed inset-0 bg-zinc-900/50 backdrop-blur-sm z-40 lg:hidden" onClick={onMobileClose} />
            )}
            <aside className={`fixed left-0 top-0 bottom-0 bg-gradient-to-b from-[#0f172a] via-[#1e3a8a] to-[#1e40af] z-50 transition-all duration-300
                ${collapsed ? 'w-[76px]' : 'w-64'}
                ${mobileOpen ? 'translate-x-0' : '-translate-x-full'} lg:translate-x-0`}>
                {/* Brand */}
                <div className="flex items-center gap-3 h-16 px-4 border-b border-white/10">
                    <div className={`flex items-center gap-3 min-w-0 ${collapsed ? 'justify-center w-full' : ''}`}>
                        <div className="w-9 h-9 shrink-0 rounded-xl bg-white/15 backdrop-blur flex items-center justify-center ring-1 ring-white/20 overflow-hidden">
                            {logoSrc ? (
                                <img src={logoSrc} alt={companyName} className="w-full h-full object-cover" />
                            ) : (
                                <Beer className="w-5 h-5 text-white" />
                            )}
                        </div>
                        {!collapsed && (
                            <div className="min-w-0">
                                <h1 className="text-[15px] font-semibold text-white leading-tight truncate">{companyName}</h1>
                                <p className="text-[11px] text-orange-200/80 truncate">
                                    {business?.address ? business.address.split(',')[0] : 'Business Manager'}
                                </p>
                            </div>
                        )}
                    </div>
                    <button onClick={onToggle} className="hidden lg:flex ml-auto p-1.5 rounded-lg text-orange-200 hover:bg-white/10 hover:text-white transition-colors">
                        {collapsed ? <PanelLeft className="w-5 h-5" /> : <PanelLeftClose className="w-5 h-5" />}
                    </button>
                    <button onClick={onMobileClose} title="Close menu" className="lg:hidden p-1.5 rounded-lg text-orange-200 hover:bg-white/10">
                        <X className="w-5 h-5" />
                    </button>
                </div>

                {/* Nav */}
                <nav className="px-3 py-4 space-y-5 overflow-y-auto" style={{ height: 'calc(100% - 64px - 64px)' }}>
                    {nav.map((group) => (
                        <div key={group.section}>
                            {!collapsed && (
                                <p className="px-3 mb-1.5 text-[10px] font-semibold uppercase tracking-widest text-orange-200/60">{group.section}</p>
                            )}
                            <div className="space-y-0.5">
                                {group.items.map((item) => (
                                    <NavLink
                                        key={item.path}
                                        to={item.path}
                                        onClick={onMobileClose}
                                        className={({ isActive }) => NavLinkCls({ isActive, collapsed })}
                                        title={collapsed ? item.label : ''}
                                    >
                                        <item.icon className="w-[18px] h-[18px] shrink-0" />
                                        {!collapsed && <span className="truncate">{item.label}</span>}
                                    </NavLink>
                                ))}
                            </div>
                        </div>
                    ))}
                </nav>

                {/* Footer / user + logout — the logout button stays visible even
                    when the sidebar is collapsed so staff can always sign out. */}
                <div className="absolute bottom-0 left-0 right-0 p-3 border-t border-white/10">
                    <div className={`flex items-center gap-3 rounded-lg px-2 py-2 ${collapsed ? 'justify-center' : ''}`}>
                        {!collapsed && (
                            <div className="w-8 h-8 shrink-0 rounded-full bg-orange-300/20 ring-1 ring-white/20 flex items-center justify-center">
                                {(user?.name || 'U').charAt(0).toUpperCase()}
                            </div>
                        )}
                        {!collapsed && (
                            <div className="min-w-0 flex-1">
                                <p className="text-sm text-white font-medium truncate">{user?.name || 'User'}</p>
                                <p className="text-[11px] text-orange-200/70 truncate">{user?.roles?.[0]?.name || ''}</p>
                            </div>
                        )}
                        <button
                            onClick={handleLogout}
                            title="Logout"
                            className={`flex items-center gap-2 rounded-lg border border-red-400/40 bg-red-500/15 px-2.5 py-2 text-sm font-semibold text-red-200 hover:bg-red-500/30 hover:text-white transition-colors ${collapsed ? '' : 'shrink-0'}`}
                        >
                            <LogOut className="w-[18px] h-[18px]" />
                            {!collapsed && <span>Logout</span>}
                        </button>
                    </div>
                </div>
            </aside>
        </>
    );
};

export default Sidebar;
