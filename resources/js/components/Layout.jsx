import React, { useState, useEffect } from 'react';
import { Outlet, Navigate, useLocation } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import Sidebar from '../components/Sidebar';
import TopBar from '../components/TopBar';
import TopBarShortcuts from '../components/TopBarShortcuts';
import LoadingSpinner from '../components/LoadingSpinner';

const Layout = () => {
    const { user, initializing } = useAuth();
    const location = useLocation();
    const [collapsed, setCollapsed] = useState(false);
    const [mobileOpen, setMobileOpen] = useState(false);
    const isPos = location.pathname === '/pos';

    useEffect(() => {
        setMobileOpen(false);
    }, [location.pathname]);

    useEffect(() => {
        if (mobileOpen) {
            document.body.style.overflow = 'hidden';
        } else {
            document.body.style.overflow = '';
        }
        return () => { document.body.style.overflow = ''; };
    }, [mobileOpen]);

    if (initializing) {
        return (
            <div className="grid min-h-screen place-items-center bg-background">
                <LoadingSpinner size="lg" text="Loading your workspace..." />
            </div>
        );
    }

    if (!user) {
        return <Navigate to="/login" replace />;
    }

    return (
        <div className="min-h-screen bg-background overflow-x-clip">
            <Sidebar
                collapsed={collapsed}
                onToggle={() => setCollapsed(!collapsed)}
                mobileOpen={mobileOpen}
                onMobileClose={() => setMobileOpen(false)}
            />
            <div className={`transition-all duration-300 min-h-screen min-w-0 flex flex-col justify-between ${collapsed ? 'lg:ml-[76px]' : 'lg:ml-64'}`}>
                <div className="min-w-0">
                    <TopBar onMenuClick={() => setMobileOpen(true)} />
                    {!isPos && <TopBarShortcuts />}
                    <main className={`${isPos ? 'p-2.5 sm:p-3 lg:p-3' : 'p-3 sm:p-6 lg:p-8'} w-full max-w-[1600px] mx-auto min-w-0`}>
                        <Outlet />
                    </main>
                </div>
                <footer className={`py-4 px-4 text-center text-xs text-muted-foreground border-t border-border/40 ${isPos ? 'hidden' : ''}`}>
                    <span>&copy; {new Date().getFullYear()} {user?.business?.name || 'T-O Glamour Multi-Dynamic Company'}. All rights reserved.</span>
                    <span className="mx-2 text-zinc-300 dark:text-zinc-700">•</span>
                    <span>Developed by </span>
                    <a
                        href="https://wa.me/2348062328638"
                        target="_blank"
                        rel="noopener noreferrer"
                        className="font-semibold text-primary hover:underline hover:text-primary/80 transition-colors"
                        title="Chat with Hi-Level on WhatsApp (+2348062328638)"
                    >
                        Hi-Level
                    </a>
                </footer>
            </div>
        </div>
    );
};

export default Layout;
