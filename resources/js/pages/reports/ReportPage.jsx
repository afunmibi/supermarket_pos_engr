import React from 'react';
import { useSearchParams } from 'react-router-dom';
import api from '../../services/api';
import { formatCurrency } from '../../utils/helpers';
import { useSettings } from '../../context/SettingsContext';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import ExportButtons from '../../components/ExportButtons';
import {
  TrendingUp,
  Calendar,
  ArrowUpRight,
  ArrowDownRight,
  BarChart3,
  Building2,
} from 'lucide-react';

/** Local calendar date (not UTC) so a Nigerian midnight never shifts a day. */
const toLocalISO = (date) => {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
};

const PRESETS = [
  { key: 'day', label: 'Daily' },
  { key: 'week', label: 'Weekly' },
  { key: 'month', label: 'Monthly' },
  { key: 'quarter', label: 'Last 3 Months' },
];

const GrowthBadge = ({ value }) => {
  const val = Number(value || 0);
  const isPos = val >= 0;
  return (
    <span
      className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold border ${
        isPos
          ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800'
          : 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300 border-red-200 dark:border-red-800'
      }`}
    >
      {isPos ? <ArrowUpRight className="w-3.5 h-3.5" /> : <ArrowDownRight className="w-3.5 h-3.5" />}
      {isPos ? `+${val}%` : `${val}%`}
    </span>
  );
};

const CashierPerformanceChart = ({ rows }) => {
  const { currencySymbol } = useSettings();
  const cur = (val) => formatCurrency(val, currencySymbol);

  if (!rows?.length) {
    return <p className="text-gray-400 text-sm">No cashier data for this period</p>;
  }

  const stats = rows.map((row) => ({
    name: row.cashier_name || row.cashier,
    total_sales: Number(row.total_sales) || 0,
    avg_sale: Number(row.avg_sales) || 0,
    transactions: Number(row.total_transactions) || 0,
  }));

  const max = Math.max(...stats.map((s) => s.total_sales), 1);

  return (
    <div className="overflow-x-auto">
      <table className="w-full text-sm">
        <thead className="text-left text-xs uppercase tracking-wider text-gray-500 bg-gray-50 dark:bg-gray-800/50">
          <tr>
            <th className="py-3 px-4 rounded-l-lg">Cashier</th>
            <th className="py-3 px-4">Total Sales</th>
            <th className="py-3 px-4">Avg Sale</th>
            <th className="py-3 px-4">Transactions</th>
            <th className="py-3 px-4 rounded-r-lg">Performance</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
          {stats.map((row, i) => (
            <tr key={i} className="border-t border-gray-100 dark:border-gray-700">
              <td className="py-3 px-4 font-semibold text-gray-900 dark:text-white">{row.name}</td>
              <td className="py-3 px-4">{cur(row.total_sales)}</td>
              <td className="py-3 px-4">{cur(row.avg_sale)}</td>
              <td className="py-3 px-4">{row.transactions}</td>
              <td className="py-3 px-4">
                <div className="flex items-center gap-3">
                  <div className="flex-1 bg-gray-100 dark:bg-gray-800 rounded-full h-2.5 max-w-[160px]">
                    <div
                      className="bg-blue-600 h-2.5 rounded-full"
                      style={{ width: `${Math.max((row.total_sales / max) * 100, 2)}%` }}
                    />
                  </div>
                  <span className="text-xs text-gray-500 dark:text-gray-400 w-12 text-right">
                    {((row.total_sales / max) * 100).toFixed(0)}%
                  </span>
                </div>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
};

const ReportPage = () => {
  const { currencySymbol } = useSettings();
  const { toast } = useToast();
  const { user, isAdmin } = useAuth();
  const [searchParams] = useSearchParams();
  const requestedTab = searchParams.get('tab');
  const [activeTab, setActiveTab] = React.useState(
    ['sales', 'product-monthly', 'cashier', 'comparison', 'profit'].includes(requestedTab) ? requestedTab : 'sales',
  );
  const [data, setData] = React.useState(null);
  const [loading, setLoading] = React.useState(false);
  const [branches, setBranches] = React.useState([]);
  const [branchId, setBranchId] = React.useState('');
  const [activePreset, setActivePreset] = React.useState('month');
  const [dateFrom, setDateFrom] = React.useState(() => {
    const now = new Date();
    return toLocalISO(new Date(now.getFullYear(), now.getMonth(), 1));
  });
  const [dateTo, setDateTo] = React.useState(() => toLocalISO(new Date()));
  const cur = (val) => formatCurrency(val, currencySymbol);

  React.useEffect(() => {
    api.get('/branches/options')
      .then((res) => setBranches(res.data?.data || []))
      .catch(() => {});
  }, []);

  const loadReport = (type, overrides = {}) => {
    setLoading(true);
    setData(null);

    const from = overrides.from ?? dateFrom;
    const to = overrides.to ?? dateTo;
    const branch = overrides.branch ?? branchId;

    api
      .get(`/reports/${type}`, {
        params: {
          start_date: from,
          end_date: to,
          ...(branch ? { branch_id: branch } : {}),
        },
      })
      .then((res) => setData(res.data?.data ?? res.data))
      .catch((err) => {
        setData(null);
        toast({
          title: 'Could not load report',
          description: err.response?.data?.message || 'Please try again.',
          type: 'error',
        });
      })
      .finally(() => setLoading(false));
  };

  React.useEffect(() => {
    loadReport(activeTab);
  }, [activeTab, branchId]);

  const applyPreset = (preset) => {
    const now = new Date();
    const from = new Date(now);

    if (preset === 'week') {
      const daysSinceMonday = (now.getDay() + 6) % 7;
      from.setDate(now.getDate() - daysSinceMonday);
    } else if (preset === 'month') {
      from.setFullYear(now.getFullYear(), now.getMonth(), 1);
    } else if (preset === 'quarter') {
      from.setMonth(now.getMonth() - 3);
    }

    const fromStr = toLocalISO(from);
    const toStr = toLocalISO(now);

    setActivePreset(preset);
    setDateFrom(fromStr);
    setDateTo(toStr);
    loadReport(activeTab, { from: fromStr, to: toStr });
  };

  const handleDateChange = (setter) => (event) => {
    setter(event.target.value);
    setActivePreset('');
  };

  const comparisonGroups = React.useMemo(() => {
    if (data?.comparisons) {
      return Object.entries(data.comparisons).map(([key, comparison]) => ({ key, ...comparison }));
    }

    if (!data) return [];

    return [
      data.this_week && {
        key: 'weekly',
        label: 'This week vs last week',
        current: data.this_week,
        previous: data.last_week,
        growth: data.wow_growth,
      },
      data.this_month && {
        key: 'monthly',
        label: 'This month vs last month',
        current: data.this_month,
        previous: data.last_month,
        growth: data.mom_growth,
      },
    ].filter(Boolean);
  }, [data]);

  const tabs = [
    { key: 'sales', label: 'Sales' },
    { key: 'product-monthly', label: 'Product Monthly' },
    { key: 'cashier', label: 'Cashier Performance' },
    { key: 'comparison', label: 'Period Comparison' },
    { key: 'profit', label: 'Profit' },
  ];

  const exportParams = {
    start_date: dateFrom,
    end_date: dateTo,
    ...(branchId ? { branch_id: branchId } : {}),
  };

  const currentBranchName = branches.find((b) => String(b.id) === String(user?.branch_id))?.name;
  const canPickBranch = isAdmin();

  return (
    <div className="space-y-6">
      <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold tracking-tight">Reports</h1>
          <p className="text-gray-500 text-sm mt-0.5">
            Daily, weekly, monthly and last-three-month performance — generate, compare and download.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {canPickBranch ? (
            <label className="inline-flex items-center gap-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-3 py-2 text-xs font-semibold text-gray-600 dark:text-gray-300">
              <Building2 className="w-4 h-4 text-gray-400" />
              <select
                value={branchId}
                onChange={(e) => setBranchId(e.target.value)}
                className="bg-transparent outline-none text-xs font-semibold text-gray-700 dark:text-gray-200 max-w-[160px]"
              >
                <option value="">All branches</option>
                {branches.map((branch) => (
                  <option key={branch.id} value={branch.id}>{branch.name}</option>
                ))}
              </select>
            </label>
          ) : (
            <span className="inline-flex items-center gap-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-3 py-2 text-xs font-semibold text-gray-600 dark:text-gray-300">
              <Building2 className="w-4 h-4 text-gray-400" />
              {currentBranchName || 'My branch'}
            </span>
          )}

          <ExportButtons endpoint={`/reports/${activeTab}`} params={exportParams} />
        </div>
      </div>

      {activeTab !== 'comparison' && (
        <div className="card p-3 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
          <div className="flex flex-wrap gap-1.5">
            {PRESETS.map((preset) => (
              <button
                key={preset.key}
                onClick={() => applyPreset(preset.key)}
                className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors ${
                  activePreset === preset.key
                    ? 'bg-blue-600 text-white shadow-sm'
                    : 'bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'
                }`}
              >
                {preset.label}
              </button>
            ))}
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <input
              type="date"
              value={dateFrom}
              onChange={handleDateChange(setDateFrom)}
              className="px-2.5 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 dark:text-white text-xs font-medium"
            />
            <span className="text-gray-400 text-xs font-bold">TO</span>
            <input
              type="date"
              value={dateTo}
              onChange={handleDateChange(setDateTo)}
              className="px-2.5 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 dark:text-white text-xs font-medium"
            />
            <button
              onClick={() => loadReport(activeTab)}
              className="px-3 py-1.5 rounded-lg bg-blue-600 text-white font-medium text-xs hover:bg-blue-700 transition-colors shadow-sm"
            >
              Load
            </button>
          </div>
        </div>
      )}

      <div className="flex gap-2 border-b border-gray-200 dark:border-gray-700 overflow-x-auto pb-1">
        {tabs.map((tab) => (
          <button
            key={tab.key}
            onClick={() => setActiveTab(tab.key)}
            className={`px-4 py-2 text-sm font-semibold border-b-2 whitespace-nowrap transition-all ${
              activeTab === tab.key
                ? 'border-blue-600 text-blue-600 dark:text-blue-400'
                : 'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {loading && (
        <div className="py-20 text-center space-y-3">
          <div className="w-8 h-8 border-4 border-blue-600 border-t-transparent rounded-full animate-spin mx-auto" />
          <p className="text-gray-500 text-sm font-medium">Loading report…</p>
        </div>
      )}

      {!loading && data && (
        <div className="space-y-6">
          {activeTab === 'sales' && (
            <>
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <StatCard label="Total Sales" value={cur(data.totals?.total_sales ?? 0)} color="text-blue-600 dark:text-blue-400" icon={BarChart3} />
                <StatCard label="Transactions" value={data.totals?.total_transactions ?? 0} />
                <StatCard label="Total Profit" value={cur(data.totals?.total_profit ?? 0)} color="text-emerald-600" icon={TrendingUp} />
              </div>

              {data.daily_breakdown?.length > 0 && (
                <div className="card p-0 overflow-hidden">
                  <div className="px-5 py-4 border-b border-gray-100 dark:border-gray-800">
                    <h3 className="font-semibold">Daily Breakdown</h3>
                    <p className="text-xs text-gray-500">Every trading day in the selected period</p>
                  </div>
                  <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                      <thead className="text-left text-xs uppercase tracking-wider text-gray-500 bg-gray-50 dark:bg-gray-800/50">
                        <tr>
                          <th className="py-3 px-5">Date</th>
                          <th className="py-3 px-5">Transactions</th>
                          <th className="py-3 px-5">Sales</th>
                          <th className="py-3 px-5">Profit</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                        {data.daily_breakdown.map((row) => (
                          <tr key={row.date}>
                            <td className="py-3 px-5 font-medium text-gray-900 dark:text-white">{row.date}</td>
                            <td className="py-3 px-5">{row.transactions}</td>
                            <td className="py-3 px-5">{cur(row.sales)}</td>
                            <td className="py-3 px-5 text-emerald-600 dark:text-emerald-400">{cur(row.profit)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </div>
              )}

              <div className="grid grid-cols-1 xl:grid-cols-2 gap-4">
                {data.sales_by_category?.length > 0 && (
                  <div className="card p-0 overflow-hidden">
                    <div className="px-5 py-4 border-b border-gray-100 dark:border-gray-800">
                      <h3 className="font-semibold">Sales by Category</h3>
                    </div>
                    <div className="overflow-x-auto">
                      <table className="w-full text-sm">
                        <thead className="text-left text-xs uppercase tracking-wider text-gray-500 bg-gray-50 dark:bg-gray-800/50">
                          <tr>
                            <th className="py-3 px-5">Category</th>
                            <th className="py-3 px-5">Quantity</th>
                            <th className="py-3 px-5">Sales</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                          {data.sales_by_category.map((row, index) => (
                            <tr key={`${row.category}-${index}`}>
                              <td className="py-3 px-5 font-medium">{row.category}</td>
                              <td className="py-3 px-5">{Number(row.quantity) || 0}</td>
                              <td className="py-3 px-5">{cur(row.sales)}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  </div>
                )}

                {data.top_products?.length > 0 && (
                  <div className="card p-0 overflow-hidden">
                    <div className="px-5 py-4 border-b border-gray-100 dark:border-gray-800">
                      <h3 className="font-semibold">Top Products</h3>
                    </div>
                    <div className="overflow-x-auto">
                      <table className="w-full text-sm">
                        <thead className="text-left text-xs uppercase tracking-wider text-gray-500 bg-gray-50 dark:bg-gray-800/50">
                          <tr>
                            <th className="py-3 px-5">Product</th>
                            <th className="py-3 px-5">Quantity</th>
                            <th className="py-3 px-5">Revenue</th>
                            <th className="py-3 px-5">Profit</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                          {data.top_products.map((row, index) => (
                            <tr key={`${row.product_name}-${index}`}>
                              <td className="py-3 px-5 font-medium">{row.product_name}</td>
                              <td className="py-3 px-5">{Number(row.quantity) || 0}</td>
                              <td className="py-3 px-5">{cur(row.revenue)}</td>
                              <td className="py-3 px-5 text-emerald-600 dark:text-emerald-400">{cur(row.profit)}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  </div>
                )}
              </div>
            </>
          )}

          {activeTab === 'product-monthly' && (
            <>
              <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <StatCard label="Total Revenue" value={cur(data.totals?.total_revenue ?? 0)} color="text-blue-600 dark:text-blue-400" icon={BarChart3} />
                <StatCard label="Total Quantity" value={Number(data.totals?.total_quantity ?? 0).toLocaleString()} />
                <StatCard label="Transactions" value={Number(data.totals?.total_transactions ?? 0).toLocaleString()} />
                <StatCard label="Total Profit" value={cur(data.totals?.total_profit ?? 0)} color="text-emerald-600" icon={TrendingUp} />
              </div>

              {data.monthly_totals?.length > 0 && (
                <div className="card p-0 overflow-hidden">
                  <div className="px-5 py-4 border-b border-gray-100 dark:border-gray-800">
                    <h3 className="font-semibold">Monthly Totals</h3>
                    <p className="text-xs text-gray-500">Amount made and quantity sold in each month</p>
                  </div>
                  <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                      <thead className="text-left text-xs uppercase tracking-wider text-gray-500 bg-gray-50 dark:bg-gray-800/50">
                        <tr>
                          <th className="py-3 px-5">Month</th>
                          <th className="py-3 px-5">Transactions</th>
                          <th className="py-3 px-5">Quantity</th>
                          <th className="py-3 px-5">Revenue</th>
                          <th className="py-3 px-5">Profit</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                        {data.monthly_totals.map((row) => (
                          <tr key={row.month}>
                            <td className="py-3 px-5 font-medium text-gray-900 dark:text-white">{row.month}</td>
                            <td className="py-3 px-5">{Number(row.transactions) || 0}</td>
                            <td className="py-3 px-5">{Number(row.quantity) || 0}</td>
                            <td className="py-3 px-5">{cur(row.revenue)}</td>
                            <td className="py-3 px-5 text-emerald-600 dark:text-emerald-400">{cur(row.profit)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </div>
              )}

              {data.products?.length > 0 && (
                <div className="card p-0 overflow-hidden">
                  <div className="px-5 py-4 border-b border-gray-100 dark:border-gray-800">
                    <h3 className="font-semibold">Product Sales by Month</h3>
                    <p className="text-xs text-gray-500">All products sold in the selected period, grouped by month</p>
                  </div>
                  <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                      <thead className="text-left text-xs uppercase tracking-wider text-gray-500 bg-gray-50 dark:bg-gray-800/50">
                        <tr>
                          <th className="py-3 px-5">Month</th>
                          <th className="py-3 px-5">SKU</th>
                          <th className="py-3 px-5">Product</th>
                          <th className="py-3 px-5">Transactions</th>
                          <th className="py-3 px-5">Quantity</th>
                          <th className="py-3 px-5">Revenue</th>
                          <th className="py-3 px-5">Profit</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                        {data.products.map((row, index) => (
                          <tr key={`${row.month}-${row.product_id ?? 'na'}-${index}`}>
                            <td className="py-3 px-5 font-medium text-gray-900 dark:text-white">{row.month}</td>
                            <td className="py-3 px-5 text-gray-500">{row.sku || '—'}</td>
                            <td className="py-3 px-5 font-medium">{row.product_name}</td>
                            <td className="py-3 px-5">{Number(row.transactions) || 0}</td>
                            <td className="py-3 px-5">{Number(row.quantity) || 0}</td>
                            <td className="py-3 px-5">{cur(row.revenue)}</td>
                            <td className="py-3 px-5 text-emerald-600 dark:text-emerald-400">{cur(row.profit)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </div>
              )}
            </>
          )}

          {activeTab === 'cashier' && (
            <div className="card p-6">
              <div className="flex items-center gap-2 mb-4">
                <div className="w-8 h-8 rounded-lg bg-blue-100 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 flex items-center justify-center">
                  <BarChart3 className="w-4 h-4" />
                </div>
                <div>
                  <h2 className="text-lg font-bold">Cashier Performance</h2>
                  <p className="text-xs text-gray-500">Who is selling the most over the selected period</p>
                </div>
              </div>
              <CashierPerformanceChart rows={data.cashier_performance ?? data.cashiers ?? []} />
              <div className="mt-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
                <ReportStatCard
                  label="Top Cashier"
                  value={(() => {
                    const rows = [...(data.cashier_performance ?? data.cashiers ?? [])];
                    const best = rows.sort((a, b) => (Number(b.total_sales) || 0) - (Number(a.total_sales) || 0))[0];
                    return best?.cashier_name ?? best?.cashier ?? '—';
                  })()}
                  color="text-blue-600 dark:text-blue-400"
                />
                <ReportStatCard
                  label="Total Cashiers"
                  value={data.cashier_performance?.length ?? data.cashiers?.length ?? 0}
                  color="text-gray-900 dark:text-white"
                />
              </div>
            </div>
          )}

          {activeTab === 'comparison' && (
            <div className="space-y-8">
              {comparisonGroups.map((comparison) => (
                <div key={comparison.key}>
                  <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-1 mb-4">
                    <div className="flex items-center gap-2">
                      <div className="w-8 h-8 rounded-lg bg-blue-100 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 flex items-center justify-center font-bold">
                        <Calendar className="w-4 h-4" />
                      </div>
                      <h2 className="text-lg font-bold">{comparison.label}</h2>
                    </div>
                    <p className="text-xs text-gray-500 dark:text-gray-400 sm:text-right">
                      {comparison.current?.start_date} → {comparison.current?.end_date}
                      <span className="mx-1.5 font-semibold">vs</span>
                      {comparison.previous?.start_date} → {comparison.previous?.end_date}
                    </p>
                  </div>

                  <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5 gap-4">
                    <ComparisonCard
                      title="Total Revenue"
                      current={comparison.current?.total_sales ?? 0}
                      previous={comparison.previous?.total_sales ?? 0}
                      growth={comparison.growth?.sales ?? 0}
                    />
                    <ComparisonCard
                      title="Transactions"
                      current={comparison.current?.total_transactions ?? 0}
                      previous={comparison.previous?.total_transactions ?? 0}
                      growth={comparison.growth?.transactions ?? 0}
                      isCurrency={false}
                    />
                    <ComparisonCard
                      title="Gross Profit"
                      current={comparison.current?.gross_profit ?? 0}
                      previous={comparison.previous?.gross_profit ?? 0}
                      growth={comparison.growth?.gross_profit ?? 0}
                    />
                    <ComparisonCard
                      title="Net Profit"
                      current={comparison.current?.net_profit ?? 0}
                      previous={comparison.previous?.net_profit ?? 0}
                      growth={comparison.growth?.net_profit ?? 0}
                    />
                    <ComparisonCard
                      title="Avg Order Value"
                      current={comparison.current?.avg_order_value ?? 0}
                      previous={comparison.previous?.avg_order_value ?? 0}
                      growth={comparison.growth?.avg_order_value ?? 0}
                    />
                  </div>
                </div>
              ))}
            </div>
          )}

          {activeTab === 'profit' && (
            <>
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <StatCard label="Total Sales" value={cur(data.totals?.total_sales ?? 0)} />
                <StatCard label="Cost of Goods" value={cur(data.totals?.total_cost ?? 0)} color="text-orange-600" />
                <StatCard label="Gross Profit" value={cur(data.totals?.total_profit ?? 0)} color="text-emerald-600" />
                <StatCard label="Net Profit" value={cur(data.totals?.net_profit ?? 0)} color="text-primary" />
              </div>
              <div className="card p-6">
                <h3 className="font-semibold mb-4">Profit Summary</h3>
                <div className="space-y-3 text-sm">
                  <ProfitRow label="Total Sales" value={data.totals?.total_sales ?? 0} />
                  <ProfitRow label="Cost of Goods Sold" value={data.totals?.total_cost ?? 0} />
                  <ProfitRow label="Gross Profit" value={data.totals?.total_profit ?? 0} color="text-emerald-600 font-medium" />
                  <ProfitRow label="Expenses" value={data.totals?.total_expense ?? 0} color="text-red-600" />
                  <ProfitRow
                    label="Net Profit"
                    value={data.totals?.net_profit ?? 0}
                    color={(data.totals?.net_profit ?? 0) >= 0 ? 'text-emerald-600 font-bold' : 'text-red-600 font-bold'}
                  />
                </div>
              </div>
            </>
          )}
        </div>
      )}

      {!loading && !data && (
        <div className="text-center py-16 text-gray-500">No data available for this report.</div>
      )}
    </div>
  );
};

const StatCard = ({ label, value, color = 'text-gray-900 dark:text-white', icon: Icon }) => (
  <div className="card p-5 relative overflow-hidden">
    <div className="flex items-center justify-between mb-2">
      <p className="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{label}</p>
      {Icon && <Icon className="w-5 h-5 text-gray-400 dark:text-gray-500" />}
    </div>
    <p className={`text-2xl font-bold ${color}`}>{value}</p>
  </div>
);

const ReportStatCard = ({ label, value, color = 'text-gray-900 dark:text-white' }) => (
  <div className="card p-5">
    <p className="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">{label}</p>
    <p className={`text-xl font-bold ${color}`}>{value}</p>
  </div>
);

const ComparisonCard = ({ title, current, previous, growth, isCurrency = true }) => {
  const settings = useSettings();
  const currentValue = Number(current) || 0;
  const previousValue = Number(previous) || 0;
  const growthVal = previousValue > 0
    ? ((currentValue - previousValue) / previousValue) * 100
    : (currentValue > 0 ? 100 : 0);

  return (
    <div className="card p-5 space-y-3">
      <div className="flex items-center justify-between gap-2">
        <span className="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{title}</span>
        <GrowthBadge value={growth ?? growthVal} />
      </div>
      <div className="flex items-baseline justify-between">
        <div>
          <p className="text-2xl font-extrabold text-gray-900 dark:text-white">
            {isCurrency ? formatCurrency(currentValue, settings.currencySymbol) : currentValue.toLocaleString()}
          </p>
          <p className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Current period</p>
        </div>
      </div>
      <div className="pt-2 border-t border-gray-100 dark:border-gray-800 flex justify-between text-xs text-gray-500 dark:text-gray-400">
        <span>Previous period:</span>
        <span className="font-semibold text-gray-700 dark:text-gray-300">
          {isCurrency ? formatCurrency(previousValue, settings.currencySymbol) : previousValue.toLocaleString()}
        </span>
      </div>
    </div>
  );
};

const ProfitRow = ({ label, value, color = 'text-gray-700 dark:text-gray-300' }) => {
  const { currencySymbol } = useSettings();
  return (
    <div className="flex justify-between border-b pb-2">
      <span className="text-gray-500">{label}</span>
      <span className={color}>{formatCurrency(value, currencySymbol)}</span>
    </div>
  );
};

export default ReportPage;
