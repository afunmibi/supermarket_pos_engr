import React, { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../../context/AuthContext';
import { useSettings } from '../../context/SettingsContext';
import { useToast } from '../../context/ToastContext';
import {
    Lock,
    Mail,
    ShieldCheck,
    TrendingUp,
    PackageCheck,
    ArrowRight,
    Eye,
    EyeOff,
    Store,
    Zap,
    CheckCircle2
} from 'lucide-react';

const LoginPage = () => {
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [showPassword, setShowPassword] = useState(false);
    const [rememberMe, setRememberMe] = useState(true);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const { login, user } = useAuth();
    const { business, logoSrc } = useSettings();
    const { toast } = useToast();
    const navigate = useNavigate();

    // Redirect already authenticated users straight to the dashboard
    useEffect(() => {
        if (user) {
            navigate('/dashboard', { replace: true });
        }
    }, [user, navigate]);

    const handleLogin = async (e) => {
        e.preventDefault();
        setLoading(true);
        setError('');

        try {
            const result = await login(email, password);
            if (result.success) {
                toast({ title: 'Login Successful', description: 'Welcome back!', type: 'success' });
                navigate('/dashboard');
            } else {
                setError(result.message || 'Invalid email or password');
                toast({ title: 'Login Failed', description: result.message || 'Invalid credentials', type: 'error' });
            }
        } catch (err) {
            setError(err.message || 'Invalid email or password');
            toast({ title: 'Login Failed', description: err.message || 'Invalid credentials', type: 'error' });
        }

        setLoading(false);
    };

    const highlights = [
        {
            icon: Store,
            title: 'Multi-Branch Sync',
            desc: 'Real-time catalog and stock visibility across HQ and all branch outlets.',
            badge: 'Live Sync',
        },
        {
            icon: Zap,
            title: 'High-Speed POS & Billing',
            desc: 'Instant barcode scanning, cart management, and 58mm thermal receipts.',
            badge: 'Instant',
        },
        {
            icon: TrendingUp,
            title: 'Financial & Stock Insights',
            desc: 'Accurate profit margins, daily revenue metrics, and inventory movement logs.',
            badge: 'Automated',
        },
    ];

    const currentYear = new Date().getFullYear();
    const companyName = business?.name || 'T-O Glamour Multi-Dynamic Company';

    return (
        <div className="min-h-screen flex w-full bg-slate-950 font-sans selection:bg-blue-500 selection:text-white">
            {/* ========================================================================= */}
            {/* LEFT BRAND PANEL (Visual Showcase)                                        */}
            {/* ========================================================================= */}
            <div className="relative hidden w-1/2 overflow-hidden lg:flex flex-col justify-between p-12 xl:p-16 bg-gradient-to-br from-[#050b1a] via-[#091536] to-[#0f245c] text-white border-r border-white/10">
                {/* Ambient dynamic glow spheres */}
                <div className="absolute -top-32 -left-32 w-96 h-96 rounded-full bg-blue-600/20 blur-[120px] pointer-events-none" />
                <div className="absolute top-1/2 -right-32 w-96 h-96 rounded-full bg-indigo-500/20 blur-[130px] pointer-events-none" />
                <div className="absolute -bottom-32 left-1/3 w-80 h-80 rounded-full bg-sky-500/15 blur-[100px] pointer-events-none" />

                {/* Subtle grid mesh overlay */}
                <div
                    className="absolute inset-0 opacity-[0.03] pointer-events-none"
                    style={{
                        backgroundImage: `radial-gradient(circle at 1px 1px, white 1px, transparent 0)`,
                        backgroundSize: '24px 24px',
                    }}
                />

                {/* Top: Brand Header */}
                <div className="relative z-10 flex items-center gap-4">
                    {logoSrc ? (
                        <div className="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-white p-2 shadow-2xl shadow-blue-500/20 ring-1 ring-white/30 transition-transform duration-300 hover:scale-105">
                            <img src={logoSrc} alt={companyName} className="h-full w-full object-contain" />
                        </div>
                    ) : (
                        <div className="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 shadow-xl shadow-blue-500/30 ring-1 ring-white/20">
                            <span className="text-2xl font-black text-white">T-O</span>
                        </div>
                    )}
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="text-xl font-bold tracking-tight text-white leading-tight">{companyName}</h1>
                            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2 py-0.5 text-[11px] font-medium text-emerald-300 ring-1 ring-emerald-500/30">
                                <span className="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse" />
                                Online
                            </span>
                        </div>
                        <p className="text-xs text-blue-200/80 font-medium mt-0.5">
                            Wholesales &amp; Retails · Spirits, Wines, Gift Items &amp; Provisions
                        </p>
                    </div>
                </div>

                {/* Center: Main Pitch & Feature Cards */}
                <div className="relative z-10 my-auto py-8 space-y-8 max-w-lg">
                    <div className="space-y-3">
                        <div className="inline-flex items-center gap-2 rounded-full bg-blue-500/10 px-3.5 py-1 text-xs font-semibold text-blue-300 ring-1 ring-blue-400/20 backdrop-blur">
                            <ShieldCheck className="w-3.5 h-3.5 text-blue-300" />
                            Enterprise POS &amp; Inventory Suite
                        </div>
                        <h2 className="text-4xl xl:text-5xl font-extrabold tracking-tight leading-[1.15] text-white">
                            Command your business with{' '}
                            <span className="bg-gradient-to-r from-blue-300 via-sky-200 to-indigo-200 bg-clip-text text-transparent">
                                total confidence.
                            </span>
                        </h2>
                        <p className="text-sm text-slate-300/90 leading-relaxed">
                            A unified platform built for high-volume transactions, fast branch-to-branch transfers, and audit-proof inventory control.
                        </p>
                    </div>

                    {/* Feature Cards */}
                    <div className="space-y-3.5">
                        {highlights.map((item) => (
                            <div
                                key={item.title}
                                className="group relative flex items-start gap-3.5 rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 backdrop-blur-md transition-all duration-200 hover:bg-white/[0.08] hover:ring-white/20 hover:translate-x-1"
                            >
                                <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-blue-500/20 to-indigo-500/20 text-blue-300 ring-1 ring-blue-400/30 group-hover:from-blue-500/30 group-hover:to-indigo-500/30 transition-colors">
                                    <item.icon className="w-5 h-5" />
                                </div>
                                <div className="flex-1 min-w-0">
                                    <div className="flex items-center justify-between gap-2">
                                        <h3 className="text-sm font-semibold text-white tracking-wide">{item.title}</h3>
                                        <span className="text-[10px] font-semibold tracking-wider uppercase text-blue-300/80 bg-blue-500/10 px-2 py-0.5 rounded-md ring-1 ring-blue-400/20">
                                            {item.badge}
                                        </span>
                                    </div>
                                    <p className="text-xs text-slate-300/80 leading-relaxed mt-1">{item.desc}</p>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>

                {/* Bottom Footer on Left Panel */}
                <div className="relative z-10 pt-4 border-t border-white/10 text-xs text-slate-400 flex flex-wrap items-center justify-between gap-2">
                    <p>&copy; {currentYear} {companyName}. All rights reserved.</p>
                    <p>
                        Developed by{' '}
                        <a
                            href="https://wa.me/2348062328638"
                            target="_blank"
                            rel="noopener noreferrer"
                            className="font-semibold text-emerald-400 hover:text-emerald-300 hover:underline transition-colors"
                            title="Chat with Hi-Level on WhatsApp (+2348062328638)"
                        >
                            Hi-Level
                        </a>
                    </p>
                </div>
            </div>

            {/* ========================================================================= */}
            {/* RIGHT FORM PANEL (Interactive & Clean UX)                                */}
            {/* ========================================================================= */}
            <div className="flex-1 flex flex-col justify-between p-6 sm:p-10 lg:p-12 xl:p-16 bg-gradient-to-b from-slate-950 via-slate-900 to-slate-950 text-slate-100">
                {/* Mobile / Compact Top Brand Header */}
                <div className="lg:hidden flex items-center justify-between pb-6 border-b border-white/10 mb-6">
                    <div className="flex items-center gap-3">
                        {logoSrc ? (
                            <div className="h-11 w-11 rounded-xl bg-white p-1.5 shadow-md flex items-center justify-center ring-1 ring-white/20">
                                <img src={logoSrc} alt={companyName} className="h-full w-full object-contain" />
                            </div>
                        ) : (
                            <div className="h-10 w-10 rounded-xl bg-blue-600 flex items-center justify-center text-white font-bold text-sm">
                                T-O
                            </div>
                        )}
                        <div>
                            <h1 className="text-base font-bold text-white leading-tight">{companyName}</h1>
                            <p className="text-[11px] text-blue-300">Point of Sale &amp; Inventory</p>
                        </div>
                    </div>
                    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-semibold text-emerald-400 ring-1 ring-emerald-500/30">
                        <span className="h-1.5 w-1.5 rounded-full bg-emerald-400" />
                        Live
                    </span>
                </div>

                {/* Centered Login Card */}
                <div className="my-auto mx-auto w-full max-w-md">
                    {/* Glass card container */}
                    <div className="relative rounded-3xl bg-white/[0.03] p-8 sm:p-10 ring-1 ring-white/10 shadow-2xl shadow-black/50 backdrop-blur-xl">
                        {/* Decorative Top Accent Glow */}
                        <div className="absolute inset-x-0 -top-px h-px bg-gradient-to-r from-transparent via-blue-500/50 to-transparent" />

                        {/* Card Header with Logo */}
                        <div className="mb-8">
                            <div className="flex items-center gap-3.5 mb-4">
                                {logoSrc ? (
                                    <div className="h-14 w-14 rounded-2xl bg-white p-2 shadow-xl shadow-blue-500/10 flex items-center justify-center ring-1 ring-white/30">
                                        <img src={logoSrc} alt={companyName} className="h-full w-full object-contain" />
                                    </div>
                                ) : (
                                    <div className="h-12 w-12 rounded-2xl bg-gradient-to-tr from-blue-600 to-indigo-600 flex items-center justify-center text-white font-black text-lg shadow-lg shadow-blue-600/30">
                                        T-O
                                    </div>
                                )}
                                <div>
                                    <h2 className="text-2xl font-bold tracking-tight text-white">Sign In</h2>
                                    <p className="text-xs text-slate-400 mt-0.5">Welcome back to your workspace</p>
                                </div>
                            </div>
                            <p className="text-xs text-slate-300/80 leading-relaxed">
                                Enter your credentials to access your store register, stock catalog, and analytics.
                            </p>
                        </div>

                        {/* Error Alert */}
                        {error && (
                            <div className="mb-6 flex items-start gap-3 rounded-xl border border-red-500/30 bg-red-500/10 p-3.5 text-xs text-red-200 animate-in fade-in slide-in-from-top-1 duration-200">
                                <div className="mt-0.5 h-2 w-2 shrink-0 rounded-full bg-red-400" />
                                <div className="flex-1 leading-normal font-medium">{error}</div>
                            </div>
                        )}

                        {/* Login Form */}
                        <form onSubmit={handleLogin} className="space-y-5">
                            {/* Email Field */}
                            <div>
                                <label className="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-2">
                                    Email Address
                                </label>
                                <div className="relative group">
                                    <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 group-focus-within:text-blue-400 transition-colors">
                                        <Mail className="w-4 h-4" />
                                    </div>
                                    <input
                                        type="email"
                                        required
                                        value={email}
                                        onChange={(e) => setEmail(e.target.value)}
                                        placeholder="admin@example.com"
                                        autoComplete="username"
                                        autoFocus
                                        className="w-full rounded-xl bg-white/[0.05] py-3 pl-10 pr-4 text-sm text-white placeholder-slate-500 ring-1 ring-white/10 transition-all duration-200 focus:bg-white/[0.08] focus:outline-none focus:ring-2 focus:ring-blue-500/80 focus:shadow-lg focus:shadow-blue-500/15"
                                    />
                                </div>
                            </div>

                            {/* Password Field */}
                            <div>
                                <div className="flex items-center justify-between mb-2">
                                    <label className="block text-xs font-semibold uppercase tracking-wider text-slate-300">
                                        Password
                                    </label>
                                </div>
                                <div className="relative group">
                                    <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 group-focus-within:text-blue-400 transition-colors">
                                        <Lock className="w-4 h-4" />
                                    </div>
                                    <input
                                        type={showPassword ? 'text' : 'password'}
                                        required
                                        value={password}
                                        onChange={(e) => setPassword(e.target.value)}
                                        placeholder="••••••••••••"
                                        autoComplete="current-password"
                                        className="w-full rounded-xl bg-white/[0.05] py-3 pl-10 pr-11 text-sm text-white placeholder-slate-500 ring-1 ring-white/10 transition-all duration-200 focus:bg-white/[0.08] focus:outline-none focus:ring-2 focus:ring-blue-500/80 focus:shadow-lg focus:shadow-blue-500/15"
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowPassword(!showPassword)}
                                        className="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 hover:text-white transition-colors cursor-pointer"
                                        title={showPassword ? 'Hide password' : 'Show password'}
                                    >
                                        {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                                    </button>
                                </div>
                            </div>

                            {/* Remember Me */}
                            <div className="flex items-center justify-between text-xs pt-1">
                                <label className="flex items-center gap-2 cursor-pointer select-none text-slate-300 hover:text-white transition-colors">
                                    <input
                                        type="checkbox"
                                        checked={rememberMe}
                                        onChange={(e) => setRememberMe(e.target.checked)}
                                        className="h-4 w-4 rounded bg-white/10 border-white/20 text-blue-600 focus:ring-blue-500 focus:ring-offset-0 transition-colors cursor-pointer"
                                    />
                                    <span>Keep me signed in</span>
                                </label>
                                <span className="text-[11px] text-slate-400 flex items-center gap-1">
                                    <CheckCircle2 className="w-3.5 h-3.5 text-emerald-400" />
                                    Secure Session
                                </span>
                            </div>

                            {/* Submit Button */}
                            <button
                                type="submit"
                                disabled={loading}
                                className="group relative w-full flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 via-indigo-600 to-blue-600 bg-[length:200%_auto] py-3.5 px-4 text-sm font-semibold text-white shadow-xl shadow-blue-600/30 transition-all duration-300 hover:bg-right hover:shadow-blue-500/50 hover:scale-[1.01] active:scale-[0.99] disabled:opacity-50 disabled:pointer-events-none cursor-pointer"
                            >
                                {loading ? (
                                    <>
                                        <div className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" />
                                        <span>Authenticating...</span>
                                    </>
                                ) : (
                                    <>
                                        <span>Sign In to POS</span>
                                        <ArrowRight className="w-4 h-4 transition-transform group-hover:translate-x-1" />
                                    </>
                                )}
                            </button>
                        </form>
                    </div>
                </div>

                {/* Bottom Footer on Form Panel */}
                <div className="mt-8 pt-6 border-t border-white/10 text-center text-xs text-slate-400">
                    <span>&copy; {currentYear} {companyName}. All rights reserved.</span>
                    <span className="mx-2 text-slate-600">•</span>
                    <span>Developed by </span>
                    <a
                        href="https://wa.me/2348062328638"
                        target="_blank"
                        rel="noopener noreferrer"
                        className="font-semibold text-emerald-400 hover:text-emerald-300 hover:underline transition-colors"
                        title="Chat with Hi-Level on WhatsApp (+2348062328638)"
                    >
                        Hi-Level
                    </a>
                </div>
            </div>
        </div>
    );
};

export default LoginPage;
