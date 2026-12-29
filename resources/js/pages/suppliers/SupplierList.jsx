import React, { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import api from '../../services/api';
import ExportButtons from '../../components/ExportButtons';
import DataTable, { extractRows } from '../../components/DataTable';
import Modal from '../../components/Modal';
import { Field, FormGrid, FormError, TextInput, TextAreaInput, NumberInput, MoneyInput } from '../../components/FormField';
import { formatCurrency } from '../../utils/helpers';
import { useSettings } from '../../context/SettingsContext';
import { Plus, Trash2, Edit, Truck, Save, Loader2, Building, Phone, Mail, MapPin } from 'lucide-react';
import ConfirmDialog from '../../components/ConfirmDialog';
import { useToast } from '../../context/ToastContext';

const emptyForm = () => ({ name: '', company: '', phone: '', email: '', address: '', opening_balance: '', notes: '' });

const SupplierList = () => {
    const { currencySymbol } = useSettings();
    const [suppliers, setSuppliers] = useState([]);
    const [loading, setLoading] = useState(true);
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [deleteId, setDeleteId] = useState(null);
    const [form, setForm] = useState(emptyForm());
    const [formError, setFormError] = useState('');
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);
    const [reloadKey, setReloadKey] = useState(0);
    const navigate = useNavigate();
    const { toast } = useToast();

    const cur = (v) => formatCurrency(v, currencySymbol);

    const load = () => {
        api.get('/suppliers', { params: { per_page: 200 } }).then(res => {
            setSuppliers(extractRows(res.data?.data || res.data));
            setReloadKey(k => k + 1);
        }).catch(() => {}).finally(() => setLoading(false));
    };
    useEffect(() => { load(); }, []);

    const set = (key) => (e) => setForm(f => ({ ...f, [key]: e.target.value }));

    const openAdd = () => { setEditing(null); setForm(emptyForm()); setErrors({}); setFormError(''); setShowModal(true); };
    const openEdit = (row) => {
        setEditing(row);
        setErrors({});
        setFormError('');
        setForm({
            name: row.name || '', company: row.company || '', phone: row.phone || '',
            email: row.email || '', address: row.address || '',
            opening_balance: row.opening_balance ?? '', notes: row.notes || '',
        });
        setShowModal(true);
    };

    const handleSave = async () => {
        setFormError('');
        setErrors({});

        const nextErrors = {};
        if (!form.name.trim()) nextErrors.name = 'Give the supplier a contact name.';
        if (form.email && ! /^\S+@\S+\.\S+$/.test(form.email)) nextErrors.email = 'Enter a valid email address.';

        if (Object.keys(nextErrors).length) {
            setErrors(nextErrors);
            setFormError('Please correct the highlighted fields.');
            return;
        }

        setSaving(true);
        const payload = {
            name: form.name,
            company: form.company || null,
            phone: form.phone || null,
            email: form.email || null,
            address: form.address || null,
            opening_balance: form.opening_balance ? parseFloat(form.opening_balance) : 0,
            notes: form.notes || null,
        };
        try {
            if (editing) await api.put(`/suppliers/${editing.id}`, payload);
            else await api.post('/suppliers', payload);
            toast({ title: 'Success', description: editing ? 'Supplier updated successfully' : 'Supplier created successfully', type: 'success' });
            setShowModal(false);
            setErrors({});
            setFormError('');
            load();
        } catch (err) {
            const e = err.response?.data?.errors || {};
            setErrors(e);
            setFormError(Object.values(e)[0]?.[0] || err.response?.data?.message || 'Failed to save the supplier.');
        }
        setSaving(false);
    };

    const handleDelete = async () => {
        try { await api.delete(`/suppliers/${deleteId}`); toast({ title: 'Deleted', type: 'success' }); load(); }
        catch (err) { toast({ title: 'Error', description: err.response?.data?.message || 'Delete failed', type: 'error' }); }
        setDeleteId(null);
    };

    const columns = [
        { key: 'name', label: 'Supplier / Contact', truncate: 160, render: (row) => (
            <div className="flex items-center gap-2.5">
                <div className="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold text-xs uppercase shrink-0 border border-indigo-100 dark:border-indigo-800">
                    <Truck className="w-4 h-4" />
                </div>
                <div className="min-w-0">
                    <p className="font-medium text-gray-900 dark:text-white truncate">{row.name}</p>
                    <p className="text-xs text-gray-500 truncate">{row.company || 'Private Supplier'}</p>
                </div>
            </div>
        )},
        { key: 'phone', label: 'Phone', render: (row) => row.phone || '—' },
        { key: 'email', label: 'Email', truncate: 150, hideBelow: 'lg', render: (row) => row.email || '—' },
        { key: 'outstanding_balance', label: 'Balance Owed', render: (row) => {
            const b = parseFloat(row.outstanding_balance || 0);
            return <span className={`font-semibold ${b > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-gray-600 dark:text-gray-400'}`}>{cur(b)}</span>;
        }},
        { key: 'actions', label: 'Actions', sticky: true, render: (row) => (
            <div className="flex gap-1" onClick={(e) => e.stopPropagation()}>
                <button onClick={() => openEdit(row)} title="Edit supplier" className="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition-colors"><Edit className="w-4 h-4" /></button>
                <button onClick={() => setDeleteId(row.id)} title="Delete supplier" className="p-1.5 rounded-lg hover:bg-red-50 dark:hover:bg-red-950/30 text-red-500 transition-colors"><Trash2 className="w-4 h-4" /></button>
            </div>
        )},
    ];

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Suppliers & Vendors</h1>
                    <p className="text-gray-500 text-sm mt-0.5">Manage stock suppliers, company details and payable balances</p>
                </div>
                <div className="flex items-center gap-2 w-full sm:w-auto">
                    <ExportButtons endpoint="/suppliers/export" />
                    <button onClick={openAdd} className="btn-primary flex items-center justify-center gap-2 text-sm shadow-sm flex-1 sm:flex-none"><Plus className="w-4 h-4" /> Add Supplier</button>
                </div>
            </div>

            <DataTable
                key={reloadKey}
                columns={columns}
                data={suppliers}
                loading={loading}
                rowClick={(row) => navigate(`/suppliers/${row.id}`)}
                searchPlaceholder="Search suppliers by name or company..."
                onSearch={(term, cfg) => api.get('/suppliers', cfg)}
                rowsPerPage={15}
            />

            {/* Restyled Sleek Modal Form */}
            <Modal
                open={showModal}
                onClose={() => setShowModal(false)}
                title={editing ? 'Edit Supplier' : 'Add New Supplier'}
                subtitle={editing ? `Update details for ${editing.name}` : 'Register a new stock supplier or vendor.'}
                icon={Truck}
                size="md"
                footer={
                    <>
                        <button onClick={() => setShowModal(false)} className="btn-secondary text-sm py-2 px-4">Cancel</button>
                        <button onClick={handleSave} disabled={saving} className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50 shadow-sm">
                            {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                            {saving ? 'Saving...' : (editing ? 'Update Supplier' : 'Create Supplier')}
                        </button>
                    </>
                }
            >
                <div className="space-y-4">
                    <FormError>{formError}</FormError>

                    <FormGrid gap="gap-3">
                        <Field label="Contact Person" required error={errors.name}>
                            <TextInput value={form.name} onChange={set('name')} error={errors.name} placeholder="e.g. John Accessories" />
                        </Field>
                        <Field label="Company / Business Name" error={errors.company}>
                            <TextInput value={form.company} onChange={set('company')} error={errors.company} placeholder="e.g. Hong Kong Global Ltd" />
                        </Field>
                    </FormGrid>

                    <FormGrid gap="gap-3">
                        <Field label="Phone Number" error={errors.phone}>
                            <TextInput value={form.phone} onChange={set('phone')} error={errors.phone} placeholder="+234 700 000 0000" />
                        </Field>
                        <Field label="Email Address" error={errors.email}>
                            <TextInput type="email" value={form.email} onChange={set('email')} error={errors.email} placeholder="vendor@supplier.com" />
                        </Field>
                    </FormGrid>

                    <Field label="Office / Warehouse Address" error={errors.address}>
                        <TextAreaInput value={form.address} onChange={set('address')} error={errors.address} rows={2} placeholder="Full address details..." />
                    </Field>

                    <FormGrid gap="gap-3">
                        <Field label="Opening Balance" hint="Amount owed to supplier at start">
                            <MoneyInput value={form.opening_balance} onChange={set('opening_balance')} symbol={currencySymbol} placeholder="0.00" />
                        </Field>
                        <Field label="Notes / Reference">
                            <TextInput value={form.notes} onChange={set('notes')} placeholder="Payment terms or account details" />
                        </Field>
                    </FormGrid>
                </div>
            </Modal>

            <ConfirmDialog isOpen={!!deleteId} onClose={() => setDeleteId(null)} onConfirm={handleDelete} title="Delete Supplier" message="Are you sure you want to delete this supplier?" confirmText="Delete" />
        </div>
    );
};

export default SupplierList;
