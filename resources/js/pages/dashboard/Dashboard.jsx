import React, { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../../context/AuthContext';
import api from '../../services/api';
import { formatCurrency, relativeTime, clsx } from '../../utils/helpers';
import signage from '../../assets/company-signage.jpg';
import InstallAppButton from '../../components/InstallAppButton';
import {
  Activity,
  AlertCircle,
  AlertTriangle,
  ArrowLeftRight,
  Banknote,
  BarChart3,
  Boxes,
  Building2,
  CalendarClock,
  Check,
  CheckCircle,
  ChevronDown,
  ChevronRight,
  Clock,
  Coins,
  Copy,
  CreditCard,
  HandCoins,
  Landmark,
  Mail,
  MapPin,
  Package as PackageIcon,
  PackageX,
  Phone,
  PieChart,
  Receipt,
  RefreshCw,
  Shield,
  ShoppingCart,
  Sparkles,
  Store,
  Tag,
  TrendingUp,
  Users,
  Wallet,
} from 'lucide-react';

/*
 * One colour family per idea. Sales are green, profit violet, money going out
 * rose, stock amber, customers pink, suppliers cyan. Keeping the meaning
 * stable means a glance at the colour tells you what the number is about.
 */
const TONES = {
  emerald: {
    bar: 'bg-emerald-500',
    tile: 'bg-emerald-50 text-emerald-600',
    value: 'text-emerald-700',
    chip: 'bg-emerald-50 text-emerald-700',
  },
  sky: {
    bar: 'bg-sky-500',
    tile: 'bg-sky-50 text-sky-600',
    value: 'text-sky-700',
    chip: 'bg-sky-50 text-sky-700',
  },
  violet: {
    bar: 'bg-rose-600',
    tile: 'bg-rose-50 text-rose-700',
    value: 'text-rose-800',
    chip: 'bg-rose-50 text-rose-800',
  },
  rose: {
    bar: 'bg-rose-500',
    tile: 'bg-rose-50 text-rose-600',
    value: 'text-rose-700',
    chip: 'bg-rose-50 text-rose-700',
  },
  amber: {
    bar: 'bg-amber-500',
    tile: 'bg-amber-50 text-amber-600',
    value: 'text-amber-700',
    chip: 'bg-amber-50 text-amber-700',
  },
  orange: {
    bar: 'bg-orange-500',
    tile: 'bg-orange-50 text-orange-600',
    value: 'text-orange-700',
    chip: 'bg-orange-50 text-orange-700',
  },
  teal: {
    bar: 'bg-teal-500',
    tile: 'bg-teal-50 text-teal-600',
    value: 'text-teal-700',
    chip: 'bg-teal-50 text-teal-700',
  },
  blue: {
    bar: 'bg-blue-500',
    tile: 'bg-blue-50 text-blue-600',
    value: 'text-blue-700',
    chip: 'bg-blue-50 text-blue-700',
  },
  indigo: {
    bar: 'bg-amber-500',
    tile: 'bg-amber-50 text-amber-700',
    value: 'text-amber-800',
    chip: 'bg-amber-100 text-amber-900',
  },
  fuchsia: {
    bar: 'bg-fuchsia-500',
    tile: 'bg-fuchsia-50 text-fuchsia-600',
    value: 'text-fuchsia-700',
    chip: 'bg-fuchsia-50 text-fuchsia-700',
  },
  cyan: {
    bar: 'bg-cyan-500',
    tile: 'bg-cyan-50 text-cyan-600',
    value: 'text-cyan-700',
    chip: 'bg-cyan-50 text-cyan-700',
  },
  purple: {
    bar: 'bg-red-600',
    tile: 'bg-red-50 text-red-700',
    value: 'text-red-800',
    chip: 'bg-red-50 text-red-800',
  },
  slate: {
    bar: 'bg-slate-400',
    tile: 'bg-slate-100 text-slate-600',
    value: 'text-slate-800',
    chip: 'bg-slate-100 text-slate-700',
  },
};

const BRANCH_TONES = ['emerald', 'sky', 'violet', 'amber', 'rose', 'teal', 'indigo'];

const PAYMENT_TONES = {
  cash: 'emerald',
  card: 'sky',
  bank: 'violet',
  bank_transfer: 'violet',
  transfer: 'violet',
  pos: 'indigo',
  mobile_money: 'teal',
  credit: 'amber',
  cheque: 'orange',
  other: 'slate',
};

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

const toDate = (value) => {
  if (!value) return null;
  const parsed = new Date(String(value).replace(' ', 'T'));
  return Number.isNaN(parsed.getTime()) ? null : parsed;
};

const compactCurrency = (value) => {
  const amount = Number(value) || 0;
  if (amount >= 1000000) return `₦${(amount / 1000000).toFixed(1)}m`;
  if (amount >= 1000) return `₦${Math.round(amount / 1000)}k`;
  return `₦${Math.round(amount)}`;
};

const initials = (name = '') =>
  name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('');

export default function DashboardPage() {
  const { user, initializing, hasPermission } = useAuth();
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState(null);
  const [lastSync, setLastSync] = useState(null);

  const load = useCallback(async ({ silent = false } = {}) => {
    if (silent) {
      setRefreshing(true);
    } else {
      setLoading(true);
    }

    try {
      const response = await api.get('/dashboard');
      setData(response.data?.data ?? response.data);
      setLastSync(new Date());
      setError(null);
    } catch (err) {
      if (!silent) {
        setError(err?.response?.data?.message ?? 'Could not load the dashboard. Please try again.');
      }
    } finally {
      if (silent) {
        setRefreshing(false);
      } else {
        setLoading(false);
      }
    }
  }, []);

  // The dashboard is a live view: it reloads quietly every 15 seconds so
  // takings from other outlets appear without the page being refreshed, and listens
  // to live mutation events, cross-tab broadcasts, and window focus for instant sync.
  useEffect(() => {
    if (initializing || !user) return undefined;

    load();
    const timer = setInterval(() => {
      if (typeof document === 'undefined' || document.visibilityState !== 'visible') return;
      // Don't wipe a text selection while someone is copying figures off the
      // dashboard: wait for the next tick after they finish selecting.
      const selection = typeof window !== 'undefined' ? window.getSelection?.() : null;
      if (selection && !selection.isCollapsed && selection.toString().trim()) return;
      load({ silent: true });
    }, 15000);

    const handleSync = () => load({ silent: true });
    const handleStorage = (e) => {
      if (e.key === 'pos_stats_updated_at') {
        load({ silent: true });
      }
    };

    window.addEventListener('stats-updated', handleSync);
    window.addEventListener('storage', handleStorage);
    window.addEventListener('focus', handleSync);

    return () => {
      clearInterval(timer);
      window.removeEventListener('stats-updated', handleSync);
      window.removeEventListener('storage', handleStorage);
      window.removeEventListener('focus', handleSync);
    };
  }, [initializing, user, load]);

  if (initializing || (!data && loading)) {
    return <DashboardSkeleton />;
  }

  if (error && !data) {
    return (
      <div className="mx-auto w-full max-w-[1500px]">
        <div className="rounded-2xl border border-red-200 bg-red-50 p-6 text-sm text-red-700">
          <div className="flex items-center gap-2 text-base font-semibold">
            <AlertCircle className="h-5 w-5" />
            {error}
          </div>
          <button type="button" onClick={() => load()} className="btn-primary mt-4">
            <RefreshCw className="h-4 w-4" /> Try again
          </button>
        </div>
      </div>
    );
  }

  return (
    <DashboardBody
      data={data}
      user={user}
      error={error}
      lastSync={lastSync}
      refreshing={refreshing}
      onRefresh={() => load({ silent: Boolean(data) })}
      hasPermission={hasPermission}
    />
  );
}

function DashboardBody({ data, user, error, lastSync, refreshing, onRefresh, hasPermission }) {
  const can = (flag) => Boolean(data?.[flag]);

  const today = data?.today_date ? toDate(data.today_date) : null;
  const longDate = today
    ? today.toLocaleDateString(undefined, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
      })
    : '';

  const branchLabel = data?.branch?.name
    ? (data?.is_business_wide ? `${data.branch.name} (Main Office Only)` : data.branch.name)
    : (data?.is_business_wide ? 'Main Office Only' : user?.branch?.name ?? 'Your branch');
  const scopeNote = data?.is_business_wide ? 'Main Office only — branch outlets shown separately below' : null;

  const recentSales = data?.recent_sales ?? [];
  const staff = data?.branch_staff ?? [];
  const branches = data?.branch_performance ?? [];

  const netToday = (data?.today_profit ?? 0) - (data?.today_expenses ?? 0);

  const mainOfficeName = data?.branch?.name || 'Main Office';
  const branchTodaySalesCards = data?.is_business_wide && can('can_view_sales')
    ? branches.map((branch, idx) => ({
        label: `Sales today (${branch.branch_name})`,
        value: formatCurrency(branch.sales ?? 0),
        icon: Store,
        tone: BRANCH_TONES[(idx + 1) % BRANCH_TONES.length] || 'sky',
        show: true,
        hint: `${branch.transactions ?? 0} transaction${branch.transactions === 1 ? '' : 's'}`,
      }))
    : [];

  const todayCards = [
    {
      label: data?.is_business_wide ? `Sales today (${mainOfficeName})` : 'Sales today',
      value: formatCurrency(data?.today_sales ?? 0),
      icon: TrendingUp,
      tone: 'emerald',
      show: can('can_view_sales'),
      hint: `${data?.today_transactions ?? 0} transaction${data?.today_transactions === 1 ? '' : 's'}`,
    },
    ...branchTodaySalesCards,
    {
      label: data?.is_business_wide ? 'Profit today (Main Office)' : 'Profit today',
      value: formatCurrency(data?.today_profit ?? 0),
      icon: Coins,
      tone: 'violet',
      show: can('can_view_profit'),
      hint: 'After cost of goods sold',
    },
    {
      label: data?.is_business_wide ? 'Expenses today (Main Office)' : 'Expenses today',
      value: formatCurrency(data?.today_expenses ?? 0),
      icon: Wallet,
      tone: 'rose',
      show: can('can_view_expenses'),
    },
    {
      label: data?.is_business_wide ? 'Net today (Main Office)' : 'Net today',
      value: formatCurrency(netToday),
      icon: Landmark,
      tone: netToday >= 0 ? 'teal' : 'rose',
      show: can('can_view_profit') && can('can_view_expenses'),
      hint: 'Profit minus expenses',
    },
  ];

  const monthCards = [
    {
      label: 'Sales this month',
      value: formatCurrency(data?.month_sales ?? 0),
      icon: TrendingUp,
      tone: 'emerald',
      show: can('can_view_sales'),
      hint: `${data?.month_transactions ?? 0} transactions`,
    },
    {
      label: 'Profit this month',
      value: formatCurrency(data?.month_profit ?? 0),
      icon: Coins,
      tone: 'violet',
      show: can('can_view_profit'),
    },
    {
      label: 'Expenses this month',
      value: formatCurrency(data?.month_expenses ?? 0),
      icon: Wallet,
      tone: 'rose',
      show: can('can_view_expenses'),
    },
  ];

  const lifetimeCards = [
    {
      label: 'All-time sales',
      value: formatCurrency(data?.all_time_sales ?? 0),
      icon: Landmark,
      tone: 'indigo',
      show: can('can_view_sales'),
      hint: `${data?.all_time_transactions ?? 0} transactions`,
    },
    {
      label: 'All-time profit',
      value: formatCurrency(data?.all_time_profit ?? 0),
      icon: Coins,
      tone: 'violet',
      show: can('can_view_profit'),
    },
    {
      label: 'All-time expenses',
      value: formatCurrency(data?.all_time_expenses ?? 0),
      icon: Wallet,
      tone: 'rose',
      show: can('can_view_expenses'),
    },
  ];

  const showProductCount = can('can_view_stock_alerts') || can('can_view_stock_value');

  const stockCards = [
    {
      label: 'Products listed',
      value: data?.total_products ?? 0,
      icon: PackageIcon,
      tone: 'blue',
      show: showProductCount,
    },
    {
      label: 'Stock value (cost)',
      value: formatCurrency(data?.total_stock_value ?? 0),
      icon: Boxes,
      tone: 'teal',
      show: can('can_view_stock_value'),
    },
    {
      label: 'Low stock',
      value: data?.low_stock_count ?? 0,
      icon: AlertTriangle,
      tone: 'amber',
      show: can('can_view_stock_alerts'),
      hint: 'At or below reorder level',
      alert: (data?.low_stock_count ?? 0) > 0,
      blink: (data?.low_stock_count ?? 0) > 0,
      to: '/products?stock_status=low_stock',
    },
    {
      label: 'Out of stock',
      value: data?.out_of_stock_count ?? 0,
      icon: PackageX,
      tone: 'rose',
      show: can('can_view_stock_alerts'),
      hint: 'Cannot be sold right now',
      alert: (data?.out_of_stock_count ?? 0) > 0,
      blink: (data?.out_of_stock_count ?? 0) > 0,
      to: '/products?stock_status=out_of_stock',
    },
  ];

  const balanceCards = [
    {
      label: 'Credit sales open',
      value: formatCurrency(data?.credit_sales_total ?? 0),
      icon: CreditCard,
      tone: 'amber',
      show: can('can_view_customer_balances'),
      hint: 'Click to view unpaid and part-paid sales',
      to: '/sales?payment_status=owing',
    },
    {
      label: 'Debtors owe us',
      value: formatCurrency(data?.amount_owed_by_customers ?? 0),
      icon: HandCoins,
      tone: 'orange',
      show: can('can_view_customer_balances'),
      hint: 'Click to view customers with outstanding balances',
      to: '/customers?owing=true',
    },
    {
      label: 'We owe suppliers',
      value: formatCurrency(data?.amount_owed_to_suppliers ?? 0),
      icon: HandCoins,
      tone: 'rose',
      show: can('can_view_supplier_balances'),
      to: '/suppliers',
    },
  ];

  const businessCards = [
    { label: 'Customers', value: data?.total_customers ?? 0, icon: Users, tone: 'fuchsia', show: can('can_view_customers') },
    { label: 'Suppliers', value: data?.total_suppliers ?? 0, icon: ShoppingCart, tone: 'cyan', show: can('can_view_suppliers') },
    { label: 'Categories', value: data?.total_categories ?? 0, icon: Tag, tone: 'purple', show: can('can_view_categories') },
    { label: 'Brands', value: data?.total_brands ?? 0, icon: Shield, tone: 'indigo', show: can('can_view_brands') },
    { label: 'Branches', value: data?.total_branches ?? 0, icon: Building2, tone: 'blue', show: can('can_view_branches') },
    { label: 'Staff', value: data?.staff_count ?? 0, icon: Users, tone: 'slate', show: true },
    {
      label: 'Purchases this month',
      value: formatCurrency(data?.purchases_month_total ?? 0),
      icon: Banknote,
      tone: 'violet',
      show: can('can_view_purchases'),
      hint: `${data?.purchases_month_count ?? 0} purchase orders`,
    },
    {
      label: 'Transfers pending',
      value: data?.pending_transfers ?? 0,
      icon: ArrowLeftRight,
      tone: 'amber',
      show: can('can_view_transfers'),
      hint: `${data?.transfers_month_count ?? 0} transfers this month`,
      alert: (data?.pending_transfers ?? 0) > 0,
    },
  ];

  return (
    <div className="mx-auto w-full max-w-[1500px] space-y-5">
      <Hero
        data={data}
        branchLabel={branchLabel}
        longDate={longDate}
        lastSync={lastSync}
        refreshing={refreshing}
        onRefresh={onRefresh}
      />

      {error && (
        <div className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs font-medium text-amber-800">
          Showing the last loaded figures — {error}
        </div>
      )}

      <StockAlertStrip
        data={data}
        canView={can('can_view_stock_alerts')}
        canManageStock={hasPermission('inventory.adjust')}
      />

      <OwingCustomersPanel
        customers={data?.owing_customers ?? []}
        total={data?.owing_customers_total ?? data?.amount_owed_by_customers ?? 0}
        canView={can('can_view_customer_balances')}
      />

      <StatSection
        icon={Activity}
        tone="emerald"
        title={data?.is_business_wide ? 'Main Office — Today at a glance' : 'Today at a glance'}
        subtitle={scopeNote || 'What the business is doing right now'}
        cards={todayCards}
        columns="sm:grid-cols-2 xl:grid-cols-4"
      />

      <div className="grid gap-4 xl:grid-cols-2">
        <StatSection
          icon={CalendarClock}
          tone="violet"
          title={data?.is_business_wide ? 'Main Office — This month' : 'This month'}
          subtitle={data?.is_business_wide ? 'Main Office month to date (excludes branches)' : 'Month to date'}
          cards={monthCards}
          columns="sm:grid-cols-2"
        />
        <StatSection
          icon={Landmark}
          tone="indigo"
          title={data?.is_business_wide ? 'Main Office — All time' : 'All time'}
          subtitle={data?.is_business_wide ? 'Main Office lifetime totals (excludes branches)' : 'Since the business opened on this system'}
          cards={lifetimeCards}
          columns="sm:grid-cols-2"
        />
      </div>

      <div className="grid gap-4 xl:grid-cols-2">
        <StatSection
          icon={Boxes}
          tone="amber"
          title={data?.is_business_wide ? 'Main Office — Inventory health' : 'Inventory health'}
          subtitle={data?.is_business_wide ? 'Main Office inventory only (branches have separate inventory)' : 'Watch the amber cards — they need a reorder'}
          cards={stockCards}
          columns="sm:grid-cols-2"
        />
        <StatSection
          icon={CreditCard}
          tone="orange"
          title="Credit & balances"
          subtitle="Who owes what"
          cards={balanceCards}
          columns="sm:grid-cols-2"
        />
      </div>

      {can('can_view_sales') && branches.length > 0 && (
        <LiveBranchReport
          branches={branches}
          canViewProfit={can('can_view_profit')}
          canViewStockValue={can('can_view_stock_value')}
          canViewStockAlerts={can('can_view_stock_alerts')}
          lastSync={lastSync}
          refreshing={refreshing}
          onRefresh={onRefresh}
        />
      )}

      <StatSection
        icon={Building2}
        tone="blue"
        title="The business"
        subtitle="Directory, purchasing and stock movement"
        cards={businessCards}
        columns="sm:grid-cols-2 lg:grid-cols-4"
      />

      <div className="grid gap-4 xl:grid-cols-5">
        <div className="xl:col-span-3">
          <SalesTrend days={data?.sales_last_7_days ?? []} />
        </div>
        <div className="xl:col-span-2">
          <PaymentMix rows={data?.sales_by_payment_method ?? []} />
        </div>
      </div>

      <div className="grid gap-4 xl:grid-cols-2">
        <TopProducts
          products={data?.top_products ?? []}
          canViewProfit={can('can_view_profit')}
        />
        <RecentSales sales={recentSales} />
      </div>

      <div className="grid gap-4 xl:grid-cols-2">
        {staff.length > 0 && <TeamPanel staff={staff} />}
        {(data?.upcoming_todos ?? []).length > 0 && <TodoPanel todos={data.upcoming_todos} />}
      </div>
    </div>
  );
}

function Hero({ data, branchLabel, longDate, lastSync, refreshing, onRefresh }) {
  const { user } = useAuth();
  const firstName = user?.name?.split(' ')[0];
  const can = (flag) => Boolean(data?.[flag]);

  const branches = data?.branch_performance ?? [];
  const mainOfficeName = data?.branch?.name || 'Main Office';

  const branchHighlights = data?.is_business_wide && can('can_view_sales')
    ? branches.map((branch) => ({
        label: `Sales today (${branch.branch_name})`,
        value: formatCurrency(branch.sales ?? 0),
        show: true,
      }))
    : [];

  const highlights = [
    {
      label: data?.is_business_wide ? `Sales today (${mainOfficeName})` : 'Sales today',
      value: formatCurrency(data?.today_sales ?? 0),
      show: can('can_view_sales'),
    },
    ...branchHighlights,
    {
      label: data?.is_business_wide ? 'Main Office transactions' : 'Transactions',
      value: data?.today_transactions ?? 0,
      show: can('can_view_sales'),
    },
    {
      label: 'Low-stock warnings',
      value: data?.low_stock_count ?? 0,
      show: can('can_view_stock_alerts'),
      warning: (data?.low_stock_count ?? 0) > 0,
    },
    {
      label: 'Transfers pending',
      value: data?.pending_transfers ?? 0,
      show: can('can_view_transfers'),
      warning: (data?.pending_transfers ?? 0) > 0,
    },
  ].filter((item) => item.show);

  return (
    <header className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-[#0f172a] via-[#1e3a8a] to-[#1e40af] p-5 text-white shadow-xl shadow-blue-900/25 sm:p-7">
      <img src={signage} alt="" className="pointer-events-none absolute inset-0 h-full w-full object-cover opacity-[0.12]" />
      <div className="pointer-events-none absolute inset-0 bg-gradient-to-tr from-[#0f172a]/95 via-[#1e3a8a]/80 to-transparent" />
      <div className="pointer-events-none absolute -right-20 -top-24 h-72 w-72 rounded-full bg-blue-400/25 blur-2xl" />
      <div className="pointer-events-none absolute -bottom-28 left-1/3 h-64 w-64 rounded-full bg-sky-400/20 blur-3xl" />

      <div className="relative flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
        <div className="min-w-0">
          <p className="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.22em] text-white/70">
            <Sparkles className="h-3.5 w-3.5" /> Business overview
          </p>
          <h1 className="mt-1.5 text-2xl font-bold tracking-tight sm:text-3xl">
            Welcome back{firstName ? `, ${firstName}` : ''}
          </h1>
          <p className="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-white/80">
            <Store className="h-4 w-4" />
            {branchLabel}
            {longDate && <span className="text-white/30">•</span>}
            {longDate}
            <span className="text-white/30">•</span>
            <span className="inline-flex items-center gap-1.5">
              <span className="relative flex h-2 w-2">
                <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-300 opacity-75" />
                <span className="relative inline-flex h-2 w-2 rounded-full bg-emerald-400" />
              </span>
              Live — refreshes every 15s
            </span>
          </p>
        </div>

        <div className="flex flex-col items-stretch gap-2 sm:flex-row sm:items-center lg:flex-col lg:items-end">
          <div className="flex flex-wrap items-center gap-2">
            <InstallAppButton />
            <button
              type="button"
              onClick={onRefresh}
              className="inline-flex flex-1 sm:flex-none items-center justify-center gap-2 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-semibold text-white backdrop-blur transition hover:bg-white/25"
            >
              <RefreshCw className={clsx('h-3.5 w-3.5', refreshing && 'animate-spin')} />
              {refreshing ? 'Refreshing…' : 'Refresh now'}
            </button>
          </div>
          <p className="text-[11px] text-white/60 sm:text-right">
            {lastSync ? `Updated ${relativeTime(lastSync.toISOString())}` : 'Waiting for data'}
          </p>
        </div>
      </div>

      {highlights.length > 0 && (
        <div className="relative mt-5 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
          {highlights.map((item) => (
            <div
              key={item.label}
              className={clsx(
                'rounded-xl border px-3 py-2.5 backdrop-blur',
                item.warning
                  ? 'border-amber-300/70 bg-amber-400/20'
                  : 'border-white/10 bg-white/10',
              )}
            >
              <p className="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-white/60">
                {item.warning && <AlertTriangle className="h-3 w-3 text-amber-200" />}
                {item.label}
              </p>
              <p className={clsx('mt-0.5 truncate text-base font-bold tnum', item.warning ? 'text-amber-100' : 'text-white')}>
                {item.value}
              </p>
            </div>
          ))}
        </div>
      )}
    </header>
  );
}

function StockAlertStrip({ data, canView, canManageStock }) {
  if (!canView) return null;

  const low = data?.low_stock_products ?? [];
  const out = data?.out_of_stock_products ?? [];
  const lowCount = data?.low_stock_count ?? low.length;
  const outCount = data?.out_of_stock_count ?? out.length;

  if (lowCount === 0 && outCount === 0) {
    return (
      <div className="flex items-center gap-2 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800">
        <CheckCircle className="h-4 w-4" />
        Stock levels look healthy — no low-stock or out-of-stock warnings right now.
      </div>
    );
  }

  return (
    <div className="grid gap-3 lg:grid-cols-2">
      {lowCount > 0 && (
        <StockAlertColumn
          tone="amber"
          title="Low stock warning"
          description="At or below the reorder level"
          count={lowCount}
          icon={AlertTriangle}
          items={low}
          canManageStock={canManageStock}
        />
      )}
      {outCount > 0 && (
        <StockAlertColumn
          tone="red"
          title="Out of stock"
          description="Nothing left to sell"
          count={outCount}
          icon={PackageX}
          items={out}
          canManageStock={canManageStock}
        />
      )}
    </div>
  );
}

function StockAlertRow({ item, isAmber }) {
  return (
    <li className="flex items-center justify-between gap-2 rounded-lg bg-white/70 px-2.5 py-1.5">
      <span className={clsx('min-w-0 truncate text-xs font-semibold', isAmber ? 'text-amber-950' : 'text-red-950')} title={item.name}>
        {item.name}
      </span>
      <span className="shrink-0 text-right text-[10.5px] font-semibold">
        {isAmber ? (
          <span className="text-amber-800">{item.current_stock} left · min {item.minimum_stock}</span>
        ) : (
          <span className="text-red-700">out of stock</span>
        )}
        {item.branch_name && <span className="ml-1.5 text-zinc-500">· {item.branch_name}</span>}
      </span>
    </li>
  );
}

function StockAlertColumn({ tone, title, description, count, icon: Icon, items, canManageStock }) {
  const isAmber = tone === 'amber';
  const latestTwo = items.slice(0, 2);
  const rest = items.slice(2);
  const [copied, setCopied] = useState(false);

  const copySummary = async () => {
    const lines = items.map((item) => {
      const stock = isAmber
        ? `${item.current_stock} left · min ${item.minimum_stock}`
        : 'out of stock';
      return `${item.name} — ${stock}${item.branch_name ? ` · ${item.branch_name}` : ''}`;
    });

    const text = [
      `${title} (${count})`,
      description,
      '',
      ...lines,
      ...(canManageStock ? ['', `Manage stock: ${window.location.origin}/inventory`] : []),
    ].join('\n');

    const flagCopied = () => {
      setCopied(true);
      window.setTimeout(() => setCopied(false), 1600);
    };

    try {
      await navigator.clipboard.writeText(text);
      flagCopied();
    } catch {
      // Fallback for browsers/contexts without the async clipboard API.
      const area = document.createElement('textarea');
      area.value = text;
      area.setAttribute('readonly', '');
      area.style.position = 'fixed';
      area.style.opacity = '0';
      document.body.appendChild(area);
      area.select();
      try {
        document.execCommand('copy');
        flagCopied();
      } finally {
        area.remove();
      }
    }
  };

  return (
    <section className={clsx('flex h-full flex-col rounded-2xl border p-4', isAmber ? 'border-amber-300 bg-amber-50' : 'border-red-200 bg-red-50')}>
      <header className="flex items-start gap-3">
        <span className={clsx('flex h-9 w-9 shrink-0 items-center justify-center rounded-xl', isAmber ? 'bg-amber-400/20 text-amber-700' : 'bg-red-100 text-red-600')}>
          <Icon className="h-4 w-4" />
        </span>
        <div className="min-w-0 flex-1">
          <div className="flex items-center gap-2">
            <h2 className={clsx('text-sm font-bold', isAmber ? 'text-amber-900' : 'text-red-900')}>{title}</h2>
            <span className={clsx('rounded-full px-1.5 py-0.5 text-[10px] font-extrabold tnum', isAmber ? 'bg-amber-200 text-amber-900' : 'bg-red-200 text-red-900')}>
              {count}
            </span>
          </div>
          <p className={clsx('text-[11px]', isAmber ? 'text-amber-800/80' : 'text-red-800/80')}>{description}</p>
        </div>
        <div className="flex shrink-0 items-center gap-1">
          <button
            type="button"
            onClick={copySummary}
            className={clsx('inline-flex items-center gap-1 rounded-lg px-2 py-1 text-[10.5px] font-bold transition', isAmber ? 'bg-amber-200/70 text-amber-900 hover:bg-amber-200' : 'bg-red-200/70 text-red-900 hover:bg-red-200')}
            title={`Copy ${title.toLowerCase()} list`}
          >
            {copied ? <Check className="h-3 w-3" /> : <Copy className="h-3 w-3" />}
            {copied ? 'Copied' : 'Copy'}
          </button>
          {canManageStock && (
            <Link
              to="/inventory"
              className={clsx('shrink-0 rounded-lg px-2 py-1 text-[10.5px] font-bold transition', isAmber ? 'bg-amber-200/70 text-amber-900 hover:bg-amber-200' : 'bg-red-200/70 text-red-900 hover:bg-red-200')}
            >
              Manage
            </Link>
          )}
        </div>
      </header>

      <div className="mt-3 flex flex-1 flex-col space-y-1">
        {latestTwo.map((item) => (
          <StockAlertRow key={item.id} item={item} isAmber={isAmber} />
        ))}

        {rest.length > 0 && (
          <ul className="max-h-[110px] space-y-1 overflow-y-auto pr-1">
            {rest.map((item) => (
              <StockAlertRow key={item.id} item={item} isAmber={isAmber} />
            ))}
          </ul>
        )}
      </div>
    </section>
  );
}

function OwingCustomersPanel({ customers, total, canView }) {
  if (!canView || customers.length === 0) return null;

  const totalOwed = Number(total) || customers.reduce(
    (sum, customer) => sum + Number(customer.outstanding_balance || 0),
    0,
  );

  return (
    <section className="blink-danger relative overflow-hidden rounded-2xl border-2 border-red-300 bg-red-50 shadow-sm">
      <span className="absolute inset-x-0 top-0 h-1 bg-red-500" />

      <header className="flex flex-col gap-3 border-b border-red-200/80 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5">
        <div className="flex min-w-0 items-start gap-3">
          <span className="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-red-100 text-red-600">
            <HandCoins className="h-5 w-5" />
            <span className="absolute -right-1 -top-1 flex h-3 w-3">
              <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-red-400 opacity-75" />
              <span className="relative inline-flex h-3 w-3 rounded-full bg-red-500" />
            </span>
          </span>
          <div className="min-w-0">
            <h2 className="flex flex-wrap items-center gap-2 text-sm font-bold text-red-950">
              Customers owing money
              <span className="rounded-full bg-red-200 px-2 py-0.5 text-[10px] font-extrabold tnum text-red-900">
                {customers.length}
              </span>
              <span className="rounded-full bg-white/80 px-2 py-0.5 text-[10px] font-bold tnum text-red-800">
                {formatCurrency(totalOwed)}
              </span>
            </h2>
            <p className="text-[11px] text-red-800/80">
              Outstanding balances that need follow-up. Open a customer to see every sale and payment.
            </p>
          </div>
        </div>

        <Link
          to="/customers"
          className="inline-flex shrink-0 items-center justify-center gap-1 rounded-lg border border-red-300 bg-white/80 px-2.5 py-1.5 text-[11px] font-bold text-red-800 transition hover:bg-white"
        >
          View all customers <ChevronRight className="h-3 w-3" />
        </Link>
      </header>

      <div className="max-h-[360px] overflow-y-auto p-3 sm:p-4">
        <div className="grid gap-2 lg:grid-cols-2">
          {customers.map((customer) => (
            <OwingCustomerRow key={customer.id} customer={customer} />
          ))}
        </div>
      </div>
    </section>
  );
}

function OwingCustomerRow({ customer }) {
  const promised = toDate(customer.promised_payment_date);
  const lastSale = toDate(customer.last_sale_date);
  const lastPayment = toDate(customer.last_payment_date);
  const days = Number(customer.days_outstanding || 0);
  const unpaidCount = Number(customer.credit_sales_count || 0);

  return (
    <Link
      to={`/customers/${customer.id}`}
      className="group flex flex-col gap-2 rounded-xl border border-red-200/80 bg-white/90 p-3 transition hover:border-red-300 hover:bg-white hover:shadow-sm"
    >
      <div className="flex items-start justify-between gap-3">
        <div className="flex min-w-0 items-start gap-2.5">
          <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-100 text-[11px] font-extrabold text-red-700">
            {initials(customer.name)}
          </span>
          <div className="min-w-0">
            <p className="truncate text-sm font-bold text-red-950" title={customer.name}>
              {customer.name}
            </p>
            <div className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[10.5px] text-zinc-600">
              {customer.phone && (
                <span className="inline-flex items-center gap-1">
                  <Phone className="h-2.5 w-2.5" /> {customer.phone}
                </span>
              )}
              {customer.branch_name && (
                <span className="inline-flex items-center gap-1">
                  <Building2 className="h-2.5 w-2.5" /> {customer.branch_name}
                </span>
              )}
              {customer.type && <span className="capitalize">{customer.type.replace('_', ' ')}</span>}
            </div>
          </div>
        </div>

        <div className="shrink-0 text-right">
          <p className="text-sm font-extrabold tnum text-red-700">
            {formatCurrency(customer.outstanding_balance)}
          </p>
          <p className="text-[10px] font-semibold text-red-500">
            {unpaidCount} unpaid sale{unpaidCount === 1 ? '' : 's'}
          </p>
        </div>
      </div>

      <div className="flex flex-wrap items-center gap-1.5 text-[10px]">
        {customer.is_overdue ? (
          <span className="inline-flex items-center gap-1 rounded-full bg-red-600 px-2 py-0.5 font-bold text-white">
            <AlertTriangle className="h-2.5 w-2.5" /> Promise overdue
          </span>
        ) : promised ? (
          <span className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-amber-800">
            <Clock className="h-2.5 w-2.5" />
            Promised {promised.toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' })}
          </span>
        ) : null}

        {days > 0 && (
          <span className="inline-flex items-center gap-1 rounded-full bg-red-100 px-2 py-0.5 font-semibold text-red-700">
            <CalendarClock className="h-2.5 w-2.5" /> {days} day{days === 1 ? '' : 's'} outstanding
          </span>
        )}

        {customer.email && (
          <span className="inline-flex items-center gap-1 text-zinc-500">
            <Mail className="h-2.5 w-2.5" /> {customer.email}
          </span>
        )}
      </div>

      {customer.address && (
        <p className="flex items-start gap-1 text-[10px] text-zinc-500">
          <MapPin className="mt-0.5 h-2.5 w-2.5 shrink-0" />
          <span className="line-clamp-1">{customer.address}</span>
        </p>
      )}

      <div className="flex items-center justify-between gap-2 text-[10px] text-zinc-500">
        <span className="truncate">
          {lastSale
            ? `Last sale ${lastSale.toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' })}`
            : 'No sale recorded'}
          {lastPayment
            ? ` · Last payment ${lastPayment.toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' })}`
            : ''}
        </span>
        <span className="inline-flex shrink-0 items-center gap-0.5 font-bold text-red-700 opacity-0 transition group-hover:opacity-100">
          Details <ChevronRight className="h-3 w-3" />
        </span>
      </div>
    </Link>
  );
}

function LiveBranchReport({ branches, canViewProfit, canViewStockValue, canViewStockAlerts, lastSync, refreshing, onRefresh }) {
  const [openBranches, setOpenBranches] = useState(() => {
    const initial = branches.length <= 3 ? branches : branches.slice(0, 1);
    return new Set(initial.map((branch) => branch.branch_id));
  });

  const topSales = Math.max(...branches.map((branch) => branch.sales), 1);

  const toggleBranch = (branchId) => {
    setOpenBranches((current) => {
      const next = new Set(current);
      if (next.has(branchId)) {
        next.delete(branchId);
      } else {
        next.add(branchId);
      }
      return next;
    });
  };

  return (
    <section className="rounded-2xl border-2 border-indigo-200/80 bg-indigo-50/30 p-4 shadow-sm sm:p-5">
      <header className="mb-4 flex flex-wrap items-center gap-3">
        <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-100 text-indigo-700">
          <Store className="h-4 w-4" />
        </span>
        <div className="min-w-0 flex-1">
          <h2 className="flex flex-wrap items-center gap-2 text-sm font-bold text-zinc-900">
            Branch Outlets — Separate Sales &amp; Inventory
            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-emerald-700 border border-emerald-200">
              <span className="relative flex h-1.5 w-1.5">
                <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75" />
                <span className="relative inline-flex h-1.5 w-1.5 rounded-full bg-emerald-500" />
              </span>
              Live
            </span>
          </h2>
          <p className="text-[11px] text-zinc-600">
            {branches.length} branch outlet{branches.length === 1 ? '' : 's'} · tracked separately from Main Office (not added to Main Office totals)
            {lastSync ? ` · updated ${relativeTime(lastSync.toISOString())}` : ''}
          </p>
        </div>
        <button
          type="button"
          onClick={onRefresh}
          className="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-[11px] font-semibold text-zinc-600 transition hover:bg-zinc-50"
        >
          <RefreshCw className={clsx('h-3 w-3', refreshing && 'animate-spin')} /> Refresh
        </button>
      </header>

      {branches.length === 0 ? (
        <p className="rounded-xl bg-zinc-50 px-4 py-6 text-center text-sm text-zinc-500">
          No branch outlets to report on yet.
        </p>
      ) : (
        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
          {branches.map((branch, index) => (
            <BranchSalesCard
              key={branch.branch_id}
              branch={branch}
              rank={index}
              topSales={topSales}
              canViewProfit={canViewProfit}
              canViewStockValue={canViewStockValue}
              canViewStockAlerts={canViewStockAlerts}
              open={openBranches.has(branch.branch_id)}
              onToggle={() => toggleBranch(branch.branch_id)}
            />
          ))}
        </div>
      )}
    </section>
  );
}

function BranchSalesCard({ branch, rank, topSales, canViewProfit, canViewStockValue, canViewStockAlerts, open, onToggle }) {
  const tone = TONES[BRANCH_TONES[rank % BRANCH_TONES.length]] ?? TONES.slate;
  const products = branch.products ?? [];
  const share = Math.max(Math.round((branch.sales / topSales) * 100), branch.sales > 0 ? 4 : 0);

  return (
    <article className="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm">
      <div className={clsx('h-1.5 w-full', tone.bar)} />
      <div className="p-3.5">
        <div className="flex items-start justify-between gap-3">
          <div className="flex min-w-0 items-center gap-2.5">
            <span
              className={clsx(
                'flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-xs font-extrabold',
                rank === 0 ? 'bg-gradient-to-br from-amber-300 to-amber-500 text-amber-950' : 'bg-zinc-100 text-zinc-600',
              )}
            >
              {rank === 0 ? '★' : rank + 1}
            </span>
            <div className="min-w-0">
              <h3 className="truncate text-sm font-bold text-zinc-900" title={branch.branch_name}>
                {branch.branch_name}
              </h3>
              <p className="text-[10.5px] text-zinc-500">
                {branch.transactions} sale{branch.transactions === 1 ? '' : 's'} today · {branch.items_sold} item{branch.items_sold === 1 ? '' : 's'}
              </p>
            </div>
          </div>
          <div className="shrink-0 text-right">
            <p className="text-[10px] font-semibold uppercase tracking-wide text-zinc-400">Today</p>
            <p className="text-base font-bold tnum text-zinc-900">{formatCurrency(branch.sales)}</p>
            {canViewProfit && (
              <p className="text-[10.5px] font-semibold text-violet-600">profit {formatCurrency(branch.profit ?? 0)}</p>
            )}
          </div>
        </div>

        {/* Separate Branch Sales & Inventory Mini-Stats */}
        <div className="mt-3 grid grid-cols-2 gap-2">
          <div className="rounded-lg border border-zinc-100 bg-zinc-50/80 px-2.5 py-2">
            <p className="text-[9.5px] font-semibold uppercase tracking-wide text-zinc-500">This Month</p>
            <p className="text-xs font-bold tnum text-zinc-900">{formatCurrency(branch.month_sales ?? 0)}</p>
            <p className="text-[9.5px] text-zinc-500">{branch.month_transactions ?? 0} sales</p>
          </div>
          <div className="rounded-lg border border-zinc-100 bg-zinc-50/80 px-2.5 py-2">
            <p className="text-[9.5px] font-semibold uppercase tracking-wide text-zinc-500">All-Time Sales</p>
            <p className="text-xs font-bold tnum text-zinc-900">{formatCurrency(branch.all_time_sales ?? 0)}</p>
            <p className="text-[9.5px] text-zinc-500">{branch.all_time_transactions ?? 0} sales</p>
          </div>
          {(canViewStockValue || canViewStockAlerts) && (
            <div className="rounded-lg border border-zinc-100 bg-zinc-50/80 px-2.5 py-2">
              <p className="text-[9.5px] font-semibold uppercase tracking-wide text-zinc-500">Branch Stock Value</p>
              <p className="text-xs font-bold tnum text-teal-700">
                {canViewStockValue ? formatCurrency(branch.stock_value ?? 0) : '—'}
              </p>
              <p className="text-[9.5px] text-zinc-500">{branch.total_products ?? 0} products</p>
            </div>
          )}
          {canViewStockAlerts && (
            <div className="rounded-lg border border-zinc-100 bg-zinc-50/80 px-2.5 py-2">
              <p className="text-[9.5px] font-semibold uppercase tracking-wide text-zinc-500">Stock Alerts</p>
              <p className="text-xs font-bold tnum text-amber-700">
                {branch.low_stock_count ?? 0} low · <span className="text-rose-600">{branch.out_of_stock_count ?? 0} out</span>
              </p>
              <p className="text-[9.5px] text-zinc-500">Branch inventory</p>
            </div>
          )}
        </div>

        <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-zinc-100">
          <div className={clsx('h-full rounded-full transition-all duration-500', tone.bar)} style={{ width: `${share}%` }} />
        </div>

        <button
          type="button"
          onClick={onToggle}
          className="mt-3 flex w-full items-center justify-between gap-2 rounded-lg bg-zinc-50 px-2.5 py-2 text-left text-[11px] font-bold text-zinc-700 transition hover:bg-zinc-100"
          aria-expanded={open}
        >
          <span className="truncate">
            What they sold today · {branch.product_count ?? products.length} product{(branch.product_count ?? products.length) === 1 ? '' : 's'}
          </span>
          <ChevronDown className={clsx('h-3.5 w-3.5 shrink-0 transition-transform', open && 'rotate-180')} />
        </button>

        {open && (
          <div className="mt-2 max-h-[88px] space-y-0.5 overflow-y-auto pr-1">
            {products.length === 0 ? (
              <p className="rounded-lg bg-zinc-50 px-3 py-3 text-center text-[11px] text-zinc-500">
                No sales at this branch yet today.
              </p>
            ) : (
              products.map((product, index) => (
                <div
                  key={`${product.name}-${index}`}
                  className="flex items-center justify-between gap-2 rounded-lg px-1.5 py-1.5 transition hover:bg-zinc-50"
                >
                  <div className="flex min-w-0 items-center gap-2">
                    <span className="w-4 shrink-0 text-[10px] font-bold text-zinc-400">{index + 1}</span>
                    <span className="truncate text-xs font-medium text-zinc-800" title={product.name}>
                      {product.name}
                    </span>
                  </div>
                  <div className="flex shrink-0 items-center gap-2">
                    <span className={clsx('rounded-full px-1.5 py-0.5 text-[10px] font-bold tnum', tone.chip)}>
                      {product.quantity} sold
                    </span>
                    <span className="w-[74px] text-right text-[11px] font-semibold tnum text-zinc-700">
                      {formatCurrency(product.revenue)}
                    </span>
                  </div>
                </div>
              ))
            )}
          </div>
        )}
      </div>
    </article>
  );
}

function StatSection({ icon: Icon, title, subtitle, tone = 'slate', cards, columns = 'sm:grid-cols-2' }) {
  const visible = cards.filter((card) => card.show !== false);
  if (visible.length === 0) return null;

  const palette = TONES[tone] ?? TONES.slate;

  return (
    <section className="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-5">
      <header className="mb-3.5 flex items-center gap-3">
        <span className={clsx('flex h-8 w-8 items-center justify-center rounded-lg', palette.tile)}>
          <Icon className="h-4 w-4" />
        </span>
        <div className="min-w-0">
          <h2 className="text-sm font-bold text-zinc-800">{title}</h2>
          {subtitle && <p className="text-[11px] text-zinc-500">{subtitle}</p>}
        </div>
      </header>

      <div className={clsx('grid grid-cols-2 gap-2.5', columns)}>
        {visible.map((card) => (
          <StatCard key={card.label} {...card} />
        ))}
      </div>
    </section>
  );
}

function StatCard({ label, value, hint, icon: Icon = Activity, tone = 'slate', alert = false, blink = false, to = null }) {
  const palette = TONES[tone] ?? TONES.slate;

  const card = (
    <div
      className={clsx(
        'relative overflow-hidden rounded-xl border bg-white p-3 shadow-sm transition hover:shadow-md',
        alert ? 'border-amber-300 ring-1 ring-amber-100' : 'border-zinc-200',
        blink && 'blink-danger border-red-300 ring-1 ring-red-200',
      )}
    >
      <span className={clsx('absolute inset-x-0 top-0 h-1', palette.bar)} />
      <div className="flex items-start justify-between gap-2">
        <div className="min-w-0">
          <p className="truncate text-[10.5px] font-semibold uppercase tracking-wide text-zinc-500">{label}</p>
          <p className={clsx('mt-1 truncate text-lg font-bold tnum', palette.value)} title={String(value)}>
            {value}
          </p>
        </div>
        <span className={clsx('flex h-7 w-7 shrink-0 items-center justify-center rounded-lg', palette.tile)}>
          <Icon className="h-3.5 w-3.5" />
        </span>
      </div>
      {hint && <p className="mt-1 text-[10.5px] leading-snug text-zinc-500">{hint}</p>}
      {blink ? (
        <span className="mt-1.5 inline-flex items-center gap-1 rounded-full bg-red-100 px-1.5 py-0.5 text-[9.5px] font-bold uppercase tracking-wide text-red-800">
          <AlertTriangle className="h-2.5 w-2.5" /> Click to view items
        </span>
      ) : (
        alert && (
          <span className="mt-1.5 inline-flex items-center gap-1 rounded-full bg-amber-100 px-1.5 py-0.5 text-[9.5px] font-bold uppercase tracking-wide text-amber-800">
            <AlertTriangle className="h-2.5 w-2.5" /> Warning
          </span>
        )
      )}
    </div>
  );

  return to ? <Link to={to} className="block">{card}</Link> : card;
}

function SalesTrend({ days }) {
  const max = Math.max(...days.map((day) => day.sales), 1);

  return (
    <section className="h-full rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-5">
      <header className="mb-4 flex items-center gap-3">
        <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-sky-50 text-sky-600">
          <BarChart3 className="h-4 w-4" />
        </span>
        <div>
          <h2 className="text-sm font-bold text-zinc-800">Last 7 days</h2>
          <p className="text-[11px] text-zinc-500">Daily takings — hover a bar for the exact figure</p>
        </div>
      </header>

      {days.length === 0 ? (
        <p className="rounded-xl bg-zinc-50 px-4 py-10 text-center text-sm text-zinc-500">No sales history yet.</p>
      ) : (
        <div className="flex h-44 items-end gap-1.5 sm:gap-2.5">
          {days.map((day, index) => {
            const date = toDate(day.date);
            const height = Math.max((day.sales / max) * 100, 3);
            const isToday = index === days.length - 1;

            return (
              <div key={day.date} className="group flex h-full flex-1 flex-col items-center justify-end gap-1">
                <span className="text-[9px] font-bold text-zinc-500 opacity-0 transition group-hover:opacity-100">
                  {compactCurrency(day.sales)}
                </span>
                <div className="flex w-full flex-1 items-end">
                  <div
                    title={`${day.date} — ${formatCurrency(day.sales)}`}
                    className={clsx(
                      'w-full rounded-t-md transition-all duration-300',
                      isToday
                        ? 'bg-gradient-to-t from-orange-600 to-amber-400'
                        : 'bg-gradient-to-t from-sky-500/70 to-sky-300/70 group-hover:from-sky-600 group-hover:to-sky-400',
                    )}
                    style={{ height: `${height}%` }}
                  />
                </div>
                <span className={clsx('text-[10px]', isToday ? 'font-bold text-indigo-600' : 'text-zinc-400')}>
                  {date ? WEEKDAYS[date.getDay()] : ''}
                </span>
              </div>
            );
          })}
        </div>
      )}
    </section>
  );
}

function PaymentMix({ rows }) {
  const total = rows.reduce((sum, row) => sum + row.amount, 0);
  const safeTotal = total || 1;

  return (
    <section className="h-full rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-5">
      <header className="mb-4 flex items-center gap-3">
        <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-teal-50 text-teal-600">
          <PieChart className="h-4 w-4" />
        </span>
        <div>
          <h2 className="text-sm font-bold text-zinc-800">How customers paid</h2>
          <p className="text-[11px] text-zinc-500">Payment methods across all completed sales</p>
        </div>
      </header>

      {rows.length === 0 ? (
        <p className="rounded-xl bg-zinc-50 px-4 py-10 text-center text-sm text-zinc-500">No payments recorded yet.</p>
      ) : (
        <>
          <div className="flex h-3 overflow-hidden rounded-full bg-zinc-100">
            {rows.map((row) => {
              const palette = TONES[PAYMENT_TONES[row.method] ?? 'slate'];
              return (
                <div
                  key={row.method}
                  className={palette.bar}
                  style={{ width: `${(row.amount / safeTotal) * 100}%` }}
                  title={`${row.method.replace(/_/g, ' ')} — ${formatCurrency(row.amount)}`}
                />
              );
            })}
          </div>

          <ul className="mt-4 space-y-2">
            {rows.map((row) => {
              const palette = TONES[PAYMENT_TONES[row.method] ?? 'slate'];
              return (
                <li key={row.method} className="flex items-center gap-2 text-xs">
                  <span className={clsx('h-2.5 w-2.5 shrink-0 rounded-full', palette.bar)} />
                  <span className="flex-1 truncate capitalize text-zinc-600">{row.method.replace(/_/g, ' ')}</span>
                  <span className="font-semibold tnum text-zinc-800">{formatCurrency(row.amount)}</span>
                  <span className="w-9 text-right text-[10px] font-semibold text-zinc-400">
                    {Math.round((row.amount / safeTotal) * 100)}%
                  </span>
                </li>
              );
            })}
          </ul>

          <p className="mt-3 border-t border-zinc-100 pt-2.5 text-[11px] text-zinc-500">
            Total collected: <span className="font-bold text-zinc-800">{formatCurrency(total)}</span>
          </p>
        </>
      )}
    </section>
  );
}

function TopProducts({ products, canViewProfit }) {
  return (
    <section className="h-full rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-5">
      <header className="mb-3 flex items-center gap-3">
        <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-fuchsia-50 text-fuchsia-600">
          <PackageIcon className="h-4 w-4" />
        </span>
        <div>
          <h2 className="text-sm font-bold text-zinc-800">Top selling products</h2>
          <p className="text-[11px] text-zinc-500">Best sellers by revenue</p>
        </div>
      </header>

      {products.length === 0 ? (
        <p className="rounded-xl bg-zinc-50 px-4 py-10 text-center text-sm text-zinc-500">No products sold yet.</p>
      ) : (
        <ul className="space-y-1">
          {products.map((product, index) => (
            <li key={`${product.name}-${index}`} className="flex items-center gap-3 rounded-xl px-1.5 py-2 transition hover:bg-zinc-50">
              <span
                className={clsx(
                  'flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-[11px] font-extrabold',
                  index === 0
                    ? 'bg-amber-100 text-amber-700'
                    : index === 1
                      ? 'bg-zinc-200 text-zinc-600'
                      : index === 2
                        ? 'bg-orange-100 text-orange-700'
                        : 'bg-zinc-100 text-zinc-500',
                )}
              >
                {index + 1}
              </span>
              <div className="min-w-0 flex-1">
                <p className="truncate text-xs font-semibold text-zinc-800" title={product.name}>{product.name}</p>
                <p className="text-[10.5px] text-zinc-500">
                  {product.quantity} sold
                  {product.branch_name ? ` · ${product.branch_name}` : ''}
                  {canViewProfit && product.profit !== null && product.profit !== undefined
                    ? ` · profit ${formatCurrency(product.profit)}`
                    : ''}
                </p>
              </div>
              <span className="shrink-0 text-xs font-bold tnum text-zinc-900">{formatCurrency(product.revenue)}</span>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

function RecentSales({ sales }) {
  return (
    <section className="h-full rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-5">
      <header className="mb-3 flex items-center gap-3">
        <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
          <Receipt className="h-4 w-4" />
        </span>
        <div>
          <h2 className="text-sm font-bold text-zinc-800">Latest sales</h2>
          <p className="text-[11px] text-zinc-500">Receipts with the products on them</p>
        </div>
      </header>

      {sales.length === 0 ? (
        <p className="rounded-xl bg-zinc-50 px-4 py-10 text-center text-sm text-zinc-500">No sales yet.</p>
      ) : (
        <ul className="space-y-1.5">
          {sales.map((sale) => {
            const when = toDate(sale.sale_date);

            return (
              <li key={sale.id} className="rounded-xl border border-zinc-100 px-2.5 py-2 transition hover:bg-zinc-50">
                <div className="flex items-center justify-between gap-2">
                  <div className="min-w-0">
                    <p className="truncate text-xs font-semibold text-zinc-800">
                      <span className="font-mono text-[11px] text-zinc-500">{sale.receipt_number ?? sale.invoice_number}</span>
                      <span className="mx-1.5 text-zinc-300">|</span>
                      {sale.customer_name || 'Walk-in Customer'}
                    </p>
                    <p className="text-[10.5px] text-zinc-500">
                      {sale.branch_name ? `${sale.branch_name} · ` : ''}
                      {sale.cashier_name ? `${sale.cashier_name} · ` : ''}
                      {when
                        ? when.toLocaleString(undefined, {
                            day: '2-digit',
                            month: 'short',
                            hour: '2-digit',
                            minute: '2-digit',
                          })
                        : ''}
                    </p>
                  </div>
                  <div className="flex shrink-0 items-center gap-2">
                    <SaleStatus status={sale.payment_status} />
                    <span className="text-xs font-bold tnum text-zinc-900">{formatCurrency(sale.total)}</span>
                  </div>
                </div>

                {sale.items?.length > 0 && (
                  <p
                    className="mt-1 truncate rounded-md bg-emerald-50/70 px-1.5 py-0.5 text-[10.5px] text-emerald-900"
                    title={sale.items.map((item) => `${item.quantity} × ${item.name}`).join(', ')}
                  >
                    {sale.items.map((item) => `${item.quantity} × ${item.name}`).join(' · ')}
                  </p>
                )}
              </li>
            );
          })}
        </ul>
      )}
    </section>
  );
}

function SaleStatus({ status }) {
  if (status === 'paid') {
    return (
      <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700">
        <CheckCircle className="h-2.5 w-2.5" /> paid
      </span>
    );
  }

  if (status === 'partial') {
    return (
      <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700">
        <Clock className="h-2.5 w-2.5" /> partial
      </span>
    );
  }

  return (
    <span className="inline-flex items-center gap-1 rounded-full bg-rose-50 px-1.5 py-0.5 text-[10px] font-bold text-rose-700">
      <AlertCircle className="h-2.5 w-2.5" /> {status ?? 'unpaid'}
    </span>
  );
}

function TeamPanel({ staff }) {
  const avatarTones = ['bg-indigo-100 text-indigo-700', 'bg-emerald-100 text-emerald-700', 'bg-fuchsia-100 text-fuchsia-700', 'bg-amber-100 text-amber-700'];

  return (
    <section className="h-full rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-5">
      <header className="mb-3 flex items-center gap-3">
        <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-sky-50 text-sky-600">
          <Users className="h-4 w-4" />
        </span>
        <div>
          <h2 className="text-sm font-bold text-zinc-800">Your team</h2>
          <p className="text-[11px] text-zinc-500">{staff.length} staff member{staff.length === 1 ? '' : 's'}</p>
        </div>
      </header>

      <div className="grid gap-2 sm:grid-cols-2">
        {staff.map((member, index) => (
          <div key={member.id} className="flex items-center gap-2.5 rounded-xl border border-zinc-100 px-2.5 py-2">
            <span className={clsx('flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[11px] font-bold', avatarTones[index % avatarTones.length])}>
              {initials(member.name)}
            </span>
            <div className="min-w-0 flex-1">
              <p className="truncate text-xs font-semibold text-zinc-800">{member.name}</p>
              <p className="truncate text-[10.5px] text-zinc-500">{member.role?.name ?? member.role ?? 'Staff'}</p>
            </div>
            <span
              className={clsx(
                'shrink-0 rounded-full px-1.5 py-0.5 text-[9.5px] font-bold',
                member.is_active !== false ? 'bg-emerald-50 text-emerald-700' : 'bg-zinc-100 text-zinc-500',
              )}
            >
              {member.is_active !== false ? 'Active' : 'Inactive'}
            </span>
          </div>
        ))}
      </div>
    </section>
  );
}

function TodoPanel({ todos }) {
  return (
    <section className="h-full rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-5">
      <header className="mb-3 flex items-center gap-3">
        <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
          <CalendarClock className="h-4 w-4" />
        </span>
        <div>
          <h2 className="text-sm font-bold text-zinc-800">Upcoming to-dos</h2>
          <p className="text-[11px] text-zinc-500">Things that need you soon</p>
        </div>
      </header>

      <ul className="space-y-1.5">
        {todos.map((todo) => (
          <li key={todo.id} className="flex items-center justify-between gap-2 rounded-xl border border-zinc-100 px-2.5 py-2">
            <div className="min-w-0">
              <p className="truncate text-xs font-semibold text-zinc-800">{todo.title}</p>
              {todo.details && <p className="truncate text-[10.5px] text-zinc-500">{todo.details}</p>}
            </div>
            <span
              className={clsx(
                'shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold',
                todo.is_overdue ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700',
              )}
            >
              {todo.is_overdue ? 'Overdue' : `${todo.days_left ?? '?'} day(s)`}
            </span>
          </li>
        ))}
      </ul>
    </section>
  );
}

function DashboardSkeleton() {
  return (
    <div className="mx-auto w-full max-w-[1500px] space-y-5">
      <div className="h-48 animate-pulse rounded-3xl bg-gradient-to-br from-indigo-200 via-violet-200 to-fuchsia-200" />
      <div className="grid gap-3 lg:grid-cols-2">
        <div className="h-28 animate-pulse rounded-2xl bg-amber-100" />
        <div className="h-28 animate-pulse rounded-2xl bg-rose-100" />
      </div>
      <div className="h-72 animate-pulse rounded-2xl bg-white shadow-sm" />
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        {Array.from({ length: 8 }).map((_, index) => (
          <div key={index} className="h-24 animate-pulse rounded-xl bg-white shadow-sm" />
        ))}
      </div>
    </div>
  );
}
