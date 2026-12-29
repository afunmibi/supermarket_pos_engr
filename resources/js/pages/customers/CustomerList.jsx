import React, { useState, useEffect } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import api from '../../services/api';
import ExportButtons from '../../components/ExportButtons';
import DataTable, { extractRows } from '../../components/DataTable';
import Modal from '../../components/Modal';
import { Field, FormGrid, FormError, TextInput, TextAreaInput, SelectInput, NumberInput, MoneyInput } from '../../components/FormField';
import { formatCurrency } from '../../utils/helpers';
import { useSettings } from '../../context/SettingsContext';
import { useAuth } from '../../context/AuthContext';
import { Plus, Trash2, Edit, Users, Save, Loader2, User, Phone, Mail, MapPin, Wallet, FileText, AlertCircle, CheckCircle2 } from 'lucide-react';
import ConfirmDialog from '../../components/ConfirmDialog';
import { useToast } from '../../context/ToastContext';

const emptyForm = () => ({ name: '', email: '', phone: '', address: '', type: 'retail', opening_balance: '', notes: '' });

const CustomerList = () => {
    const { currencySymbol } = useSettings();
    const { hasPermission } = useAuth();
    const canCreate = hasPermission('customers.create');
    const canEdit = hasPermission('customers.edit');
    const canDelete = hasPermission('customers.delete');
    const navigate = useNavigate();
    const [searchParams, setSearchParams] = useSearchParams();

    const initialOwing = searchParams.get('owing') === 'true';
    const [onlyOwing, setOnlyOwing] = useState(initialOwing);
    const [customers, setCustomers] = useState([]);
    const [loading, setLoading] = useState(true);
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [deleteId, setDeleteId] = useState(null);
    const [form, setForm] = useState(emptyForm());
    const [saving, setSaving] = useState(false);
    const [formError, setFormError] = useState('');
    const [errors, setErrors] = useState({});
    const [reloadKey, setReloadKey] = useState(0);
    const { toast } = useToast();

    const cur = (v) => formatCurrency(v, currencySymbol);

    useEffect(() => {
        const urlOwing = searchParams.get('owing') === 'true';
        if (urlOwing !== onlyOwing) {
            setOnlyOwing(urlOwing);
        }
    }, [searchParams]);

    const handleOwingToggle = (owing) => {
        setOnlyOwing(owing);
        setSearchParams(prev => {
            const next = new URLSearchParams(prev);
            if (owing) {
                next.set('owing', 'true');
            } else {
                next.delete('owing');
            }
            return next;
        });
    };

    const load = () => {
        setLoading(true);
        api.get('/customers', { 
            params: { 
                per_page: 200, 
                owing: onlyOwing ? 1 : undefined 
            } 
        }).then(res => {
            setCustomers(extractRows(res.data?.data || res.data));
            setReloadKey(k => k + 1);
        }).catch(() => {}).finally(() => setLoading(false));
    };

    useEffect(() => { 
        load(); 
    }, [onlyOwing]);

    const set = (key) => (e) => setForm(f => ({ ...f, [key]: e.target.value }));

    const openAdd = () => { setEditing(null); setForm(emptyForm()); setErrors({}); setFormError(''); setShowModal(true); };
    const openEdit = (row) => {
        setEditing(row);
        setErrors({});
        setFormError('');
        setForm({
            name: row.name || '', email: row.email || '', phone: row.phone || '',
            address: row.address || '', type: row.type || 'retail',
            opening_balance: row.opening_balance ?? '', notes: row.notes || '',
        });
        setShowModal(true);
    };

    const handleSave = async () => {
        setFormError('');
        setErrors({});

        const nextErrors = {};
        if (!form.name.trim()) nextErrors.name = 'Give the customer a name.';
        if (form.email && ! /^\S+@\S+\.\S+$/.test(form.email)) nextErrors.email = 'Enter a valid email address.';

        if (Object.keys(nextErrors).length) {
            setErrors(nextErrors);
            setFormError('Please correct the highlighted fields.');
            return;
        }

        setSaving(true);
        const payload = {
            name: form.name,
            email: form.email || null,
            phone: form.phone || null,
            address: form.address || null,
            type: form.type,
            opening_balance: form.opening_balance ? parseFloat(form.opening_balance) : 0,
            notes: form.notes || null,
        };
        try {
            if (editing) await api.put(`/customers/${editing.id}`, payload);
            else await api.post('/customers', payload);
            toast({ title: 'Success', description: editing ? 'Customer updated successfully' : 'Customer created successfully', type: 'success' });
            setShowModal(false);
            setErrors({});
            setFormError('');
            load();
        } catch (err) {
            const e = err.response?.data?.errors || {};
            setErrors(e);
            setFormError(Object.values(e)[0]?.[0] || err.response?.data?.message || 'Failed to save the customer.');
        }
        setSaving(false);
    };

    const handleDelete = async () => {
        try { await api.delete(`/customers/${deleteId}`); toast({ title: 'Deleted', type: 'success' }); load(); }
        catch (err) { toast({ title: 'Error', description: err.response?.data?.message || 'Delete failed', type: 'error' }); }
        setDeleteId(null);
    };

    const columns = [
        { key: 'name', label: 'Name', truncate: 140, render: (row) => (
            <div className="flex items-center gap-2.5">
                <div className="w-8 h-8 rounded-full bg-primary/10 text-primary flex items-center justify-center font-bold text-xs uppercase shrink-0">
                    {(row.name || 'C').slice(0, 2)}
                </div>
                <div className="min-w-0">
                    <p className="font-medium text-gray-900 dark:text-white truncate">{row.name}</p>
                    <p className="text-xs text-gray-500 capitalize">{row.type || 'retail'}</p>
                </div>
            </div>
        )},
        { key: 'phone', label: 'Phone', render: (row) => row.phone || '—' },
        { key: 'email', label: 'Email', truncate: 160, hideBelow: 'lg', render: (row) => row.email || '—' },
        { key: 'total_purchases', label: 'Total Spent', render: (row) => <span className="font-medium">{cur(row.total_purchases || row.totalPurchases || 0)}</span> },
        { key: 'outstanding_balance', label: 'Balance / Debt', render: (row) => {
            const b = parseFloat(row.outstanding_balance || 0);
            if (b > 0) {
                return (
                    <span className="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300">
                        Owes {cur(b)}
                    </span>
                );
            }
            return <span className="text-xs text-gray-400">Settled (₦0)</span>;
        }},
        { key: 'actions', label: 'Actions', sticky: true, render: (row) => (
            <div className="flex gap-1" onClick={(e) => e.stopPropagation()}>
                {canEdit && (
                    <button onClick={() => openEdit(row)} title="Edit customer" className="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition-colors"><Edit className="w-4 h-4" /></button>
                )}
                {canDelete && (
                    <button onClick={() => setDeleteId(row.id)} title="Delete customer" className="p-1.5 rounded-lg hover:bg-red-50 dark:hover:bg-red-950/30 text-red-500 transition-colors"><Trash2 className="w-4 h-4" /></button>
                )}
            </div>
        )},
    ];

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Customers & Debtors</h1>
                    <p className="text-gray-500 text-sm mt-0.5">Manage customer profiles, credit records, part-payment histories and balances</p>
                </div>
                <div className="flex items-center gap-2 w-full sm:w-auto">
                    <ExportButtons endpoint="/customers/export" params={onlyOwing ? { owing: 1 } : undefined} />
                    {canCreate && (
                        <button onClick={openAdd} className="btn-primary flex items-center justify-center gap-2 text-sm shadow-sm flex-1 sm:flex-none"><Plus className="w-4 h-4" /> Add Customer</button>
                    )}
                </div>
            </div>

            {/* Quick Filter Tabs: All Customers vs Debtors Owing */}
            <div className="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    onClick={() => handleOwingToggle(false)}
                    className={`px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-all ${
                        !onlyOwing
                            ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900 shadow-sm'
                            : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'
                    }`}
                >
                    All Customers
                </button>
                <button
                    type="button"
                    onClick={() => handleOwingToggle(true)}
                    className={`px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-all inline-flex items-center gap-1.5 ${
                        onlyOwing
                            ? 'bg-rose-600 text-white shadow-sm'
                            : 'bg-rose-50 text-rose-900 border border-rose-200 hover:bg-rose-100 dark:bg-rose-950/40 dark:text-rose-200 dark:border-rose-800'
                    }`}
                >
                    <AlertCircle className="w-3.5 h-3.5 text-rose-500" />
                    <span>Debtors With Outstanding Balance</span>
                    {onlyOwing && customers.length > 0 && (
                        <span className="ml-1 px-1.5 py-0.2 rounded-full text-[10px] font-bold bg-white text-rose-700">
                            {customers.length}
                        </span>
                    )}
                </button>
            </div>

            <DataTable
                key={reloadKey}
                columns={columns}
                data={customers}
                loading={loading}
                rowClick={(row) => navigate(`/customers/${row.id}`)}
                searchPlaceholder="Search by name, phone or email..."
                onSearchParams={onlyOwing ? { owing: 1 } : undefined}
                onSearch={(term, cfg) => api.get('/customers', cfg)}
                rowsPerPage={15}
            />

            {/* Restyled Sleek Modal Form */}
            <Modal
                open={showModal}
                onClose={() => setShowModal(false)}
                title={editing ? 'Edit Customer' : 'Add New Customer'}
                subtitle={editing ? `Update records for ${editing.name}` : 'Enter customer details to register in system.'}
                icon={Users}
                size="md"
                footer={
                    <>
                        <button onClick={() => setShowModal(false)} className="btn-secondary text-sm py-2 px-4">Cancel</button>
                        <button onClick={handleSave} disabled={saving} className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50 shadow-sm">
                            {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                            {saving ? 'Saving...' : (editing ? 'Update Customer' : 'Create Customer')}
                        </button>
                    </>
                }
            >
                <form onSubmit={(e) => { e.preventDefault(); handleSave(); }} className="space-y-4">
                    <FormError message={formError} />
                    <FormGrid columns={2}>
                        <Field label="Full Name" required error={errors.name} icon={User}>
                            <TextInput
                                value={form.name}
                                onChange={set('name')}
                                placeholder="Customer or business name"
                                autoFocus
                            />
                        </Field>

                        <Field label="Customer Type" hint="Pricing and credit terms">
                            <SelectInput value={form.type} onChange={set('type')}>
                                <option value="retail">Retail Customer</option>
                                <option value="wholesale">Wholesale / Distributor</option>
                            </SelectInput>
                        </Field>

                        <Field label="Phone Number" error={errors.phone} icon={Phone}>
                            <TextInput
                                value={form.phone}
                                onChange={set('phone')}
                                placeholder="e.g. 08012345678"
                            />
                        </Field>

                        <Field label="Email Address" error={errors.email} icon={Mail}>
                            <TextInput
                                type="email"
                                value={form.email}
                                onChange={set('email')}
                                placeholder="customer@example.com"
                            />
                        </Field>
                    </FormGrid>

                    <Field label="Address" error={errors.address} icon={MapPin}>
                        <TextInput
                            value={form.address}
                            onChange={set('address')}
                            placeholder="Street, City, State"
                        />
                    </Field>

                    <Field
                        label="Opening Debt / Balance"
                        hint="Initial balance if this customer already owes before entering into system"
                        icon={Wallet}
                    >
                        <MoneyInput
                            currency={currencySymbol}
                            value={form.opening_balance}
                            onChange={set('opening_balance')}
                            placeholder="0.00"
                        />
                    </Field>

                    <Field label="Notes & Credit Terms" icon={FileText}>
                        <TextAreaInput
                            rows={2}
                            value={form.notes}
                            onChange={set('notes')}
                            placeholder="Add credit terms, payment agreements, or guarantor info..."
                        />
                    </Field>
                </form>
            </Modal>

            <ConfirmDialog
                open={Boolean(deleteId)}
                title="Delete Customer"
                message="Are you sure you want to delete this customer? Historical sales records will remain preserved."
                confirmText="Delete"
                confirmVariant="danger"
                onConfirm={handleDelete}
                onCancel={() => setDeleteId(null)}
            />
        </div>
    );
};

export default CustomerList;
