import React, { useState, useEffect } from 'react';
import api from '../../services/api';
import ExportButtons from '../../components/ExportButtons';
import DataTable, { extractRows } from '../../components/DataTable';
import Modal from '../../components/Modal';
import { Field, FormGrid, FormError, TextInput, NumberInput, SelectInput, MoneyInput } from '../../components/FormField';
import { Plus, Trash2, Edit, Receipt, Save, Loader2 } from 'lucide-react';
import ConfirmDialog from '../../components/ConfirmDialog';
import { useToast } from '../../context/ToastContext';
import { formatCurrency, formatDate } from '../../utils/helpers';
import { useSettings } from '../../context/SettingsContext';

const PAYMENT_METHODS = ['cash', 'moniepoint', 'kuda', 'opay', 'palmpay', 'bank_transfer', 'card', 'pos', 'cheque', 'other'];

const emptyForm = () => ({
    description: '',
    amount: '',
    expense_category_id: '',
    payment_method: 'cash',
    expense_date: new Date().toISOString().split('T')[0],
});

const ExpenseList = () => {
    const { currencySymbol } = useSettings();
    const [expenses, setExpenses] = useState([]);
    const [categories, setCategories] = useState([]);
    const [loading, setLoading] = useState(true);
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [deleteId, setDeleteId] = useState(null);
    const [form, setForm] = useState(emptyForm());
    const [formError, setFormError] = useState('');
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);
    const { toast } = useToast();

    const cur = (v) => formatCurrency(v, currencySymbol);

    // The chosen category explains what the expense covers, so show its
    // description under the picker.
    const selectedCategory = categories.find(
        (category) => String(category.id) === String(form.expense_category_id),
    );

    const load = () => {
        api.get('/expenses', { params: { per_page: 200 } }).then(res => {
            setExpenses(extractRows(res.data?.data || res.data));
        }).catch(() => {}).finally(() => setLoading(false));
    };
    useEffect(() => {
        load();
        api.get('/expenses/categories').then(res => {
            const d = res.data?.data || res.data?.categories || res.data || [];
            setCategories(Array.isArray(d) ? d : []);
        }).catch(() => {});
    }, []);

    const set = (key) => (e) => setForm(f => ({ ...f, [key]: e.target.value }));

    const openAdd = () => { setEditing(null); setForm(emptyForm()); setErrors({}); setFormError(''); setShowModal(true); };
    const openEdit = (row) => {
        setEditing(row);
        setErrors({});
        setFormError('');
        setForm({
            description: row.description || '',
            amount: row.amount ?? '',
            expense_category_id: row.expense_category_id || '',
            payment_method: row.payment_method || 'cash',
            expense_date: (row.expense_date || row.date || '').split(' ')[0] || new Date().toISOString().split('T')[0],
        });
        setShowModal(true);
    };

    const handleSave = async () => {
        setFormError('');
        setErrors({});

        const nextErrors = {};
        if (!form.description.trim()) nextErrors.description = 'Describe what this expense was for.';
        if (!form.amount || Number(form.amount) <= 0) nextErrors.amount = 'Enter an amount greater than zero.';
        if (!form.expense_category_id) nextErrors.expense_category_id = 'Choose a category.';

        if (Object.keys(nextErrors).length) {
            setErrors(nextErrors);
            setFormError('Please correct the highlighted fields.');
            return;
        }

        setSaving(true);
        const payload = {
            description: form.description,
            amount: form.amount,
            expense_category_id: form.expense_category_id,
            payment_method: form.payment_method,
            expense_date: form.expense_date,
        };
        try {
            if (editing) await api.put(`/expenses/${editing.id}`, payload);
            else await api.post('/expenses', payload);
            toast({ title: 'Success', description: editing ? 'Expense updated' : 'Expense recorded', type: 'success' });
            setShowModal(false);
            setErrors({});
            setFormError('');
            load();
        } catch (err) {
            const e = err.response?.data?.errors || {};
            setErrors(e);
            setFormError(Object.values(e)[0]?.[0] || err.response?.data?.message || 'Failed to save the expense.');
        }
        setSaving(false);
    };

    const handleDelete = async () => {
        try { await api.delete(`/expenses/${deleteId}`); toast({ title: 'Deleted', type: 'success' }); load(); }
        catch (err) { toast({ title: 'Error', description: err.response?.data?.message || 'Delete failed', type: 'error' }); }
        setDeleteId(null);
    };

    const columns = [
        { key: 'description', label: 'Description', truncate: 220, render: (row) => (
            <div className="flex items-center gap-2.5 min-w-0">
                <div className="w-8 h-8 rounded-lg bg-rose-50 dark:bg-rose-950/50 text-rose-600 dark:text-rose-400 flex items-center justify-center font-bold text-xs shrink-0 border border-rose-100 dark:border-rose-800">
                    <Receipt className="w-4 h-4" />
                </div>
                <p className="font-medium text-gray-900 dark:text-white truncate">{row.description}</p>
            </div>
        )},
        { key: 'amount', label: 'Amount', render: (row) => <span className="font-semibold text-gray-900 dark:text-white">{cur(row.amount)}</span> },
        { key: 'category', label: 'Category', render: (row) => <span className="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300">{row.category?.name || '—'}</span> },
        { key: 'expense_date', label: 'Date', render: (row) => formatDate(row.expense_date || row.date || row.created_at) },
        { key: 'payment_method', label: 'Payment', hideBelow: 'lg', render: (row) => <span className="capitalize text-xs font-medium text-gray-600 dark:text-gray-400">{(row.payment_method || '—').replace('_', ' ')}</span> },
        { key: 'actions', label: 'Actions', sticky: true, render: (row) => (
            <div className="flex gap-1">
                <button onClick={() => openEdit(row)} title="Edit expense" className="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition-colors"><Edit className="w-4 h-4" /></button>
                <button onClick={() => setDeleteId(row.id)} title="Delete expense" className="p-1.5 rounded-lg hover:bg-red-50 dark:hover:bg-red-950/30 text-red-500 transition-colors"><Trash2 className="w-4 h-4" /></button>
            </div>
        )},
    ];

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-bold tracking-tight">Expenses</h1>
                        <a href="/salaries" className="text-sm text-violet-600 dark:text-violet-400 hover:underline">Salaries</a>
                    </div>
                    <p className="text-gray-500 text-sm mt-0.5">Record and monitor business operational expenses</p>
                </div>
                <div className="flex items-center gap-2 w-full sm:w-auto">
                    <ExportButtons endpoint="/expenses/export" />
                    <button onClick={openAdd} className="btn-primary flex items-center justify-center gap-2 text-sm shadow-sm flex-1 sm:flex-none"><Plus className="w-4 h-4" /> Add Expense</button>
                </div>
            </div>

            <DataTable
                columns={columns}
                data={expenses}
                loading={loading}
                searchPlaceholder="Search expenses by description..."
                onSearch={(term, cfg) => api.get('/expenses', cfg)}
                rowsPerPage={15}
            />

            {/* Restyled Sleek Modal Form */}
            <Modal
                open={showModal}
                onClose={() => setShowModal(false)}
                title={editing ? 'Edit Expense' : 'Record Expense'}
                subtitle={editing ? `Update entry for ${editing.description}` : 'Fill in the expense details below.'}
                icon={Receipt}
                size="md"
                footer={
                    <>
                        <button onClick={() => setShowModal(false)} className="btn-secondary text-sm py-2 px-4">Cancel</button>
                        <button onClick={handleSave} disabled={saving} className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50 shadow-sm">
                            {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                            {saving ? 'Saving...' : (editing ? 'Update Expense' : 'Save Expense')}
                        </button>
                    </>
                }
            >
                <div className="space-y-4 text-sm">
                    <FormError>{formError}</FormError>

                    <Field label="Description / Title" required error={errors.description}>
                        <TextInput value={form.description} onChange={set('description')} error={errors.description} placeholder="e.g. Shop Rent / Electricity Bill" />
                    </Field>

                    <FormGrid gap="gap-3">
                        <Field label="Amount" required error={errors.amount}>
                            <MoneyInput value={form.amount} onChange={set('amount')} error={errors.amount} symbol={currencySymbol} placeholder="0.00" />
                        </Field>
                        <Field label="Expense Category" required error={errors.expense_category_id} hint={selectedCategory?.description}>
                            <SelectInput value={form.expense_category_id} onChange={set('expense_category_id')} error={errors.expense_category_id}>
                                <option value="">Select category</option>
                                {categories.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </SelectInput>
                        </Field>
                    </FormGrid>

                    <FormGrid gap="gap-3">
                        <Field label="Payment Method" required error={errors.payment_method}>
                            <SelectInput value={form.payment_method} onChange={set('payment_method')} error={errors.payment_method}>
                                {PAYMENT_METHODS.map(m => <option key={m} value={m}>{m.replace('_', ' ').toUpperCase()}</option>)}
                            </SelectInput>
                        </Field>
                        <Field label="Expense Date" required error={errors.expense_date}>
                            <TextInput type="date" value={form.expense_date} onChange={set('expense_date')} error={errors.expense_date} />
                        </Field>
                    </FormGrid>
                </div>
            </Modal>

            <ConfirmDialog isOpen={!!deleteId} onClose={() => setDeleteId(null)} onConfirm={handleDelete} title="Delete Expense" message="Are you sure you want to delete this expense record?" confirmText="Delete" />
        </div>
    );
};

export default ExpenseList;
