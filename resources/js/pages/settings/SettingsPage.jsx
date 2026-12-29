import React, { useState, useEffect, useRef } from 'react';
import { useNavigate } from 'react-router-dom';
import { upload, downloadExport } from '../../services/api';
import api from '../../services/api';
import { useToast } from '../../context/ToastContext';
import { useSettings } from '../../context/SettingsContext';
import { useAuth } from '../../context/AuthContext';
import {
    Save, Building2, Coins, Receipt, Package, X, Loader2, RefreshCw,
    Phone, MapPin, Mail, User, Banknote, Percent, FileText, AlertTriangle,
    Image as ImageIcon, Upload, Globe, Printer, ExternalLink, Database, Download,
} from 'lucide-react';

const inputCls = "w-full px-3 py-2.5 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:outline-none focus:ring-2 focus:ring-primary";
const labelCls = "block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1";

const Field = ({ label, children }) => (
    <div>
        <label className={labelCls}>{label}</label>
        {children}
    </div>
);

const Modal = ({ open, title, onClose, children }) => {
    if (!open) return null;
    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div className="absolute inset-0 bg-black/50" onClick={onClose} />
            <div className="relative bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col">
                <div className="flex items-center justify-between px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h3 className="text-lg font-semibold">{title}</h3>
                    <button onClick={onClose} className="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200"><X className="w-5 h-5" /></button>
                </div>
                <div className="flex-1 overflow-y-auto px-6 py-5">{children}</div>
            </div>
        </div>
    );
};

const Toggle = ({ checked, onChange, label, desc }) => (
    <button type="button" onClick={() => onChange(!checked)} className="flex items-start gap-3 text-left w-full">
        <span className={`mt-0.5 w-11 h-6 rounded-full relative transition-colors ${checked ? 'bg-primary' : 'bg-gray-300 dark:bg-gray-600'}`}>
            <span className={`absolute top-0.5 w-5 h-5 bg-white rounded-full transition-all ${checked ? 'left-[22px]' : 'left-0.5'}`} />
        </span>
        <span>
            <span className="block text-sm font-medium">{label}</span>
            {desc && <span className="block text-xs text-gray-500 mt-0.5">{desc}</span>}
        </span>
    </button>
);

const SettingsPage = () => {
    const navigate = useNavigate();
    const { toast } = useToast();
    const { settings, refresh } = useSettings();
    const { isAdmin } = useAuth();
    const canDownloadDb = isAdmin ? isAdmin() : false;
    const [downloadingDb, setDownloadingDb] = useState(false);

    const [business, setBusiness] = useState(null);
    const [branches, setBranches] = useState([]);
    const [loading, setLoading] = useState(true);

    const [activeModal, setActiveModal] = useState(null);
    const [logoPreview, setLogoPreview] = useState(null);
    const [faviconPreview, setFaviconPreview] = useState(null);

    const logoInputRef = useRef(null);
    const faviconInputRef = useRef(null);

    const [company, setCompany] = useState({});
    const [currencyTax, setCurrencyTax] = useState({});
    const [invoicing, setInvoicing] = useState({});
    const [inventory, setInventory] = useState({});
    const [extra, setExtra] = useState({});

    const [saving, setSaving] = useState(false);

    const load = async () => {
        setLoading(true);
        try {
            const res = await api.get('/settings/business');
            const data = res.data?.data || {};
            const b = data.business || {};
            setBusiness(b);
            setCompany({
                name: b.name || '',
                logo: b.logo || '',
                favicon: b.favicon || '',
                phone: b.phone || '',
                address: b.address || '',
                email: b.email || '',
            });

            // Show the currently stored artwork instead of its raw storage path.
            setLogoPreview(b.logo ? `/storage/${b.logo}` : null);
            setFaviconPreview(b.favicon ? `/storage/${b.favicon}` : null);
            setCurrencyTax({
                currency: b.currency || 'NGN',
                currency_symbol: b.currency_symbol || '₦',
                tax_name: b.tax_name || '',
                tax_rate: b.tax_rate ?? 0,
                tax_enabled: b.tax_enabled ?? false,
            });
            setInvoicing({
                invoice_prefix: b.invoice_prefix || 'INV-',
                receipt_prefix: b.receipt_prefix || 'RCP-',
                receipt_footer: b.receipt_footer || '',
                default_receipt_paper: data.settings?.default_receipt_paper || '58',
            });
            setInventory({
                low_stock_threshold: b.low_stock_threshold ?? 10,
                allow_negative_stock: b.allow_negative_stock ?? false,
                default_price_mode: b.default_price_mode || 'selling',
            });
            setExtra(data.settings || {});

            api.get('/branches', { params: { per_page: 100 } })
                .then(r => setBranches(Array.isArray(r.data?.data) ? r.data.data : []))
                .catch(() => {});
        } catch (err) {
            toast({ title: 'Error', description: 'Failed to load settings', type: 'error' });
        }
        setLoading(false);
    };

    useEffect(() => { load(); }, []);

    const saveSection = async (section) => {
        setSaving(true);
        try {
            let payload = {};
            if (section === 'company') payload = company;
            if (section === 'currency') payload = currencyTax;
            if (section === 'invoicing') {
                payload = {
                    invoice_prefix: invoicing.invoice_prefix,
                    receipt_prefix: invoicing.receipt_prefix,
                    receipt_footer: invoicing.receipt_footer,
                    settings: {
                        default_receipt_paper: invoicing.default_receipt_paper || '58',
                    },
                };
            }
            if (section === 'inventory') payload = inventory;
            const res = await api.put('/settings/business', payload);
            toast({ title: 'Saved', description: res.data?.message || 'Settings saved successfully', type: 'success' });
            setActiveModal(null);
            await load();
            refresh();
        } catch (err) {
            toast({
                title: 'Error',
                description: err.response?.data?.message || err.response?.data?.errors?.name?.[0] || 'Failed to save',
                type: 'error',
            });
        }
        setSaving(false);
    };

    const set = (sectionSet, key) => (e) => {
        const val = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
        sectionSet(prev => ({ ...prev, [key]: val }));
    };

    const applyAll = async () => {
        setSaving(true);
        try {
            const payload = {
                ...company,
                ...currencyTax,
                invoice_prefix: invoicing.invoice_prefix,
                receipt_prefix: invoicing.receipt_prefix,
                receipt_footer: invoicing.receipt_footer,
                ...inventory,
                settings: {
                    default_receipt_paper: invoicing.default_receipt_paper || '58',
                },
            };
            const res = await api.put('/settings/business', payload);
            toast({ title: 'All saved', description: res.data?.message || 'All settings saved', type: 'success' });
            setActiveModal(null);
            await load();
            refresh();
        } catch (err) {
            toast({
                title: 'Error',
                description: err.response?.data?.message || err.response?.data?.errors?.name?.[0] || 'Failed to save',
                type: 'error',
            });
        }
        setSaving(false);
    };

    const handleLogoUpload = async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const formData = new FormData();
        formData.append('logo', file);
        try {
            const res = await upload('/settings/business', formData);
            const saved = res.data?.data?.business || res.data?.data || {};
            if (res.data?.success && saved.logo) {
                setCompany(prev => ({ ...prev, logo: saved.logo }));
                setLogoPreview(`/storage/${saved.logo}`);
                setBusiness(prev => ({ ...prev, logo: saved.logo }));
                refresh();
                toast({ title: 'Logo uploaded', description: 'Logo saved and applied across the app', type: 'success' });
            }
        } catch (err) {
            toast({ title: 'Error', description: err.response?.data?.message || 'Failed to upload logo', type: 'error' });
        }
    };

    const handleFaviconUpload = async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const formData = new FormData();
        formData.append('favicon', file);
        try {
            const res = await upload('/settings/business', formData);
            const saved = res.data?.data?.business || res.data?.data || {};
            if (res.data?.success && saved.favicon) {
                setCompany(prev => ({ ...prev, favicon: saved.favicon }));
                setFaviconPreview(`/storage/${saved.favicon}`);
                setBusiness(prev => ({ ...prev, favicon: saved.favicon }));
                refresh();
                toast({ title: 'Favicon uploaded', description: 'Favicon saved and applied to the browser tab', type: 'success' });
            }
        } catch (err) {
            toast({ title: 'Error', description: err.response?.data?.message || 'Failed to upload favicon', type: 'error' });
        }
    };

    if (loading) {
        return <div className="flex items-center justify-center h-64 text-gray-500"><Loader2 className="w-6 h-6 animate-spin mr-2" /> Loading settings...</div>;
    }

    const sections = [
        {
            key: 'company',
            icon: <Building2 className="w-5 h-5" />,
            title: 'Company & Brand',
            desc: 'Business name, logo, favicon, contact details and address shown everywhere in the app',
            fields: (
                <>
                    <Field label="Company Name"><input className={inputCls} value={company.name || ''} onChange={set(setCompany, 'name')} placeholder="Enter your business name" disabled={false} spellCheck={false} /></Field>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Field label="Logo">
                        <div className="flex items-center gap-3">
                            {logoPreview && (
                                <div className="relative shrink-0 overflow-hidden rounded-lg border">
                                    <img src={logoPreview} alt="Logo preview" className="w-12 h-12 object-contain" />
                                    <button
                                        type="button"
                                        className="absolute inset-0 bg-black/30 flex items-center justify-center text-white text-xs font-medium hover:bg-black/50 transition-colors"
                                        onClick={() => { setLogoPreview(null); setCompany(p => ({ ...p, logo: '' })); logoInputRef.current?.click(); }}
                                    >
                                        Change
                                    </button>
                                </div>
                            )}
                            <div className={logoPreview ? 'flex-1' : 'flex-1'}>
                                {logoPreview ? (
                                    <input type="hidden" value={company.logo || ''} onChange={set(setCompany, 'logo')} />
                                ) : (
                                    <input
                                        className={inputCls}
                                        value={company.logo || ''}
                                        onChange={set(setCompany, 'logo')}
                                        placeholder="Leave empty to keep current"
                                    />
                                )}
                            </div>
                            <label className="btn-secondary text-sm cursor-pointer flex items-center gap-1 shrink-0">
                                <Upload className="w-4 h-4" /> Upload
                                <input type="file" accept="image/*" className="hidden" ref={logoInputRef} onChange={handleLogoUpload} />
                            </label>
                        </div>
                    </Field>
                    <Field label="Favicon">
                        <div className="flex items-center gap-3">
                            {faviconPreview && (
                                <div className="relative shrink-0 overflow-hidden rounded-lg border">
                                    <img src={faviconPreview} alt="Favicon preview" className="w-8 h-8 object-contain" />
                                    <button
                                        type="button"
                                        className="absolute inset-0 bg-black/30 flex items-center justify-center text-white text-xs font-medium hover:bg-black/50 transition-colors"
                                        onClick={() => { setFaviconPreview(null); setCompany(p => ({ ...p, favicon: '' })); faviconInputRef.current?.click(); }}
                                    >
                                        Change
                                    </button>
                                </div>
                            )}
                            <div className={faviconPreview ? 'flex-1' : 'flex-1'}>
                                {faviconPreview ? (
                                    <input type="hidden" value={company.favicon || ''} onChange={set(setCompany, 'favicon')} />
                                ) : (
                                    <input
                                        className={inputCls}
                                        value={company.favicon || ''}
                                        onChange={set(setCompany, 'favicon')}
                                        placeholder="Leave empty to keep current"
                                    />
                                )}
                            </div>
                            <label className="btn-secondary text-sm cursor-pointer flex items-center gap-1 shrink-0">
                                <Upload className="w-4 h-4" /> Upload
                                <input type="file" accept="image/*" className="hidden" ref={faviconInputRef} onChange={handleFaviconUpload} />
                            </label>
                        </div>
                    </Field>
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Field label="Phone"><input className={inputCls} value={company.phone || ''} onChange={set(setCompany, 'phone')} placeholder="+234..." disabled={false} type="tel" /></Field>
                        <Field label="Email"><input className={inputCls} value={company.email || ''} onChange={set(setCompany, 'email')} placeholder="info@company.com" disabled={false} type="email" /></Field>
                    </div>
                    <Field label="Address"><textarea className={inputCls} rows={2} value={company.address || ''} onChange={set(setCompany, 'address')} placeholder="Business address" disabled={false} /></Field>
                </>
            ),
        },
        {
            key: 'currency',
            icon: <Coins className="w-5 h-5" />,
            title: 'Currency & Tax',
            desc: 'Currency symbol used across the app and tax configuration',
            fields: (
                <>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Field label="Currency Code"><input className={inputCls} value={currencyTax.currency || ''} onChange={set(setCurrencyTax, 'currency')} placeholder="NGN" disabled={false} maxLength={3} /></Field>
                        <Field label="Currency Symbol"><input className={inputCls} value={currencyTax.currency_symbol || ''} onChange={set(setCurrencyTax, 'currency_symbol')} placeholder="₦" disabled={false} maxLength={4} /></Field>
                    </div>
                    <Toggle checked={currencyTax.tax_enabled} onChange={(v) => setCurrencyTax(p => ({ ...p, tax_enabled: v }))} label="Enable Tax" desc="Apply tax to sales automatically" />
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Field label="Tax Name"><input className={inputCls} value={currencyTax.tax_name || ''} onChange={set(setCurrencyTax, 'tax_name')} placeholder="VAT" disabled={!currencyTax.tax_enabled} /></Field>
                        <Field label="Tax Rate (%)"><input type="number" className={inputCls} value={currencyTax.tax_rate ?? 0} onChange={set(setCurrencyTax, 'tax_rate')} disabled={!currencyTax.tax_enabled} min="0" step="0.01" /></Field>
                    </div>
                </>
            ),
        },
        {
            key: 'invoicing',
            icon: <Receipt className="w-5 h-5" />,
            title: 'Invoicing & Receipts',
            desc: 'Prefixes, footer text and thermal printer paper roll size configuration',
            fields: (
                <>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Field label="Invoice Prefix"><input className={inputCls} value={invoicing.invoice_prefix || ''} onChange={set(setInvoicing, 'invoice_prefix')} disabled={false} /></Field>
                        <Field label="Receipt Prefix"><input className={inputCls} value={invoicing.receipt_prefix || ''} onChange={set(setInvoicing, 'receipt_prefix')} disabled={false} /></Field>
                    </div>

                    <Field label="Default Thermal Printer Paper Roll Size">
                        <select
                            className={inputCls}
                            value={invoicing.default_receipt_paper || '58'}
                            onChange={set(setInvoicing, 'default_receipt_paper')}
                        >
                            <option value="80">80mm Thermal Roll (Wide 3-inch roll • 72mm print width • Main Office permanent)</option>
                            <option value="58">58mm XPrinter Roll (Standard 2-inch roll • 48mm print width • Branch Outlets permanent)</option>
                        </select>
                        <span className="block text-xs text-gray-500 dark:text-gray-400 mt-1">
                            Used as the default paper size when a specific branch roll is not specified.
                        </span>
                    </Field>

                    <Field label="Receipt Footer"><textarea className={inputCls} rows={3} value={invoicing.receipt_footer || ''} onChange={set(setInvoicing, 'receipt_footer')} placeholder="Thank you for your patronage!" disabled={false} /></Field>

                    {branches.length > 0 && (
                        <div className="rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/80 dark:bg-gray-800/60 p-3.5 space-y-2.5">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300 flex items-center gap-1.5">
                                    <Printer className="w-4 h-4 text-primary" /> Branch Printer Roll Assignments
                                </span>
                                <button
                                    type="button"
                                    onClick={() => navigate('/branches')}
                                    className="text-xs font-semibold text-primary hover:underline flex items-center gap-1"
                                >
                                    Manage Branches <ExternalLink className="w-3 h-3" />
                                </button>
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                {branches.map((b) => (
                                    <div key={b.id} className="flex items-center justify-between rounded-lg bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 px-3 py-2 text-xs shadow-xs">
                                        <div className="min-w-0 mr-2">
                                            <p className="font-semibold truncate">{b.name}</p>
                                            <p className="text-[11px] text-gray-500">{b.is_default ? 'Head Office (Main)' : 'Branch Outlet'}</p>
                                        </div>
                                        <span className={`px-2.5 py-1 rounded-full font-bold text-[11px] shrink-0 ${b.receipt_paper === '80' ? 'bg-blue-100 text-blue-800' : 'bg-teal-100 text-teal-800'}`}>
                                            {b.receipt_paper === '80' ? '80mm Roll' : '58mm Roll'}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </>
            ),
        },
        {
            key: 'inventory',
            icon: <Package className="w-5 h-5" />,
            title: 'Inventory Preferences',
            desc: 'Low stock alerts and price defaults',
            fields: (
                <>
                    <Field label="Low Stock Threshold"><input type="number" className={inputCls} value={inventory.low_stock_threshold ?? 10} onChange={set(setInventory, 'low_stock_threshold')} disabled={false} min="0" /></Field>
                    <Toggle checked={inventory.allow_negative_stock} onChange={(v) => setInventory(p => ({ ...p, allow_negative_stock: v }))} label="Allow Negative Stock" desc="Let sales go through even when stock is not available" disabled={false} />
                    <Field label="Default Price Mode">
                        <select className={inputCls} value={inventory.default_price_mode || 'selling'} onChange={set(setInventory, 'default_price_mode')} disabled={false}>
                            <option value="selling">Selling Price</option>
                            <option value="wholesale">Wholesale Price</option>
                            <option value="cost">Cost Price</option>
                        </select>
                    </Field>
                </>
            ),
        },
    ];

    const handleDownloadDatabase = async () => {
        setDownloadingDb(true);
        try {
            await downloadExport('/settings/database-backup');
            toast({
                title: 'Backup downloaded',
                description: 'A complete SQL backup of your database has been saved to your computer.',
                type: 'success',
            });
        } catch (err) {
            toast({
                title: 'Backup failed',
                description: err.response?.data?.message || 'Could not download the database backup.',
                type: 'error',
            });
        } finally {
            setDownloadingDb(false);
        }
    };

    const activeSection = sections.find(s => s.key === activeModal);

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="min-w-0">
                    <h1 className="text-xl sm:text-2xl font-bold">Settings</h1>
                    <p className="text-gray-500 text-sm mt-1">Everything your app shows and sends — name, logo, favicon, currency, tax, receipts and inventory defaults</p>
                </div>
                <button onClick={load} className="btn-secondary flex items-center gap-2 shrink-0"><RefreshCw className="w-4 h-4" /> Refresh</button>
            </div>

            {/* Company banner */}
            <div className="card p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center gap-4">
                <div className="w-14 h-14 shrink-0 rounded-full bg-primary/10 flex items-center justify-center overflow-hidden">
                    {company.logo && (logoPreview || company.logo) ? (
                        <img src={logoPreview || company.logo} alt="Logo" className="w-full h-full object-cover" />
                    ) : (
                        <Building2 className="w-7 h-7 text-primary" />
                    )}
                </div>
                <div className="flex-1 min-w-0">
                    <h2 className="text-lg sm:text-xl font-bold truncate">{business?.name || 'No company name set'}</h2>
                    <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs sm:text-sm text-gray-500 mt-1">
                        <span className="flex items-center gap-1"><Phone className="w-3.5 h-3.5 shrink-0" /> {business?.phone || 'No phone'}</span>
                        <span className="flex items-center gap-1 break-all"><Mail className="w-3.5 h-3.5 shrink-0" /> {business?.email || 'No email'}</span>
                        <span className="flex items-center gap-1"><MapPin className="w-3.5 h-3.5 shrink-0" /> {business?.address || 'No address'}</span>
                        <span className="flex items-center gap-1"><Banknote className="w-3.5 h-3.5 shrink-0" /> {business?.currency_symbol || '₦'} {business?.currency || 'NGN'}</span>
                        {company.favicon && <span className="flex items-center gap-1"><Globe className="w-3.5 h-3.5 shrink-0" /> Favicon set</span>}
                    </div>
                </div>
            </div>

            {/* Settings sections */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                {sections.map(section => (
                    <div key={section.key} className="card p-5 flex flex-col">
                        <div className="flex items-center gap-3 mb-1">
                            <span className="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center text-primary">{section.icon}</span>
                            <div>
                                <h3 className="font-semibold">{section.title}</h3>
                                <p className="text-xs text-gray-500">{section.desc}</p>
                            </div>
                        </div>
                        <div className="mt-4">
                            <button onClick={() => setActiveModal(section.key)} className="btn-secondary w-full">Edit {section.title}</button>
                        </div>
                    </div>
                ))}
            </div>

            {/* Database Backup (Admin only) */}
            {canDownloadDb && (
                <div className="card p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-emerald-200 dark:border-emerald-900/60 bg-emerald-50/40 dark:bg-emerald-950/10">
                    <div className="flex items-start gap-3">
                        <span className="w-10 h-10 rounded-lg bg-emerald-100 dark:bg-emerald-900/50 flex items-center justify-center text-emerald-700 dark:text-emerald-300 shrink-0">
                            <Database className="w-5 h-5" />
                        </span>
                        <div>
                            <h3 className="font-semibold text-gray-900 dark:text-white">Database Backup</h3>
                            <p className="text-xs text-gray-600 dark:text-gray-400 mt-0.5">
                                Download a full <code>.sql</code> copy of your entire database (products, sales, stock, branches, customers, and reports) for safe offline storage.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={handleDownloadDatabase}
                        disabled={downloadingDb}
                        className="btn-primary shrink-0 flex items-center justify-center gap-2 disabled:opacity-60"
                    >
                        {downloadingDb ? <Loader2 className="w-4 h-4 animate-spin" /> : <Download className="w-4 h-4" />}
                        {downloadingDb ? 'Preparing Backup...' : 'Download Database (.sql)'}
                    </button>
                </div>
            )}

            {/* Extra settings only if present */}
            {Object.keys(extra).length > 0 && (
                <div className="card p-5">
                    <h3 className="font-semibold mb-3">Additional Settings</h3>
                    <pre className="text-xs overflow-auto">{JSON.stringify(extra, null, 2)}</pre>
                </div>
            )}

            {/* Edit Modal */}
            <Modal open={!!activeModal} title={activeSection?.title} onClose={() => setActiveModal(null)}>
                <p className="text-xs text-gray-500 mb-2">These values are applied to your whole business. Any section not opened in this modal is untouched.</p>
                <div className="space-y-4">
                    {activeSection?.fields}
                    <div className="flex justify-end gap-3 pt-2 border-t border-gray-200 dark:border-gray-700">
                        <button onClick={() => saveSection(activeModal)} disabled={saving} className="btn-secondary flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
                            {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />} {saving ? 'Saving...' : 'Save Section'}
                        </button>
                        <button onClick={applyAll} disabled={saving} className="btn-primary flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
                            <Save className="w-4 h-4" /> Save All
                        </button>
                    </div>
                </div>
            </Modal>
        </div>
    );
};

export default SettingsPage;
