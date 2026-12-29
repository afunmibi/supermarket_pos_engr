import React, { useState, useEffect } from 'react';
import api from '../../services/api';
import DataTable, { extractRows } from '../../components/DataTable';
import Modal from '../../components/Modal';
import {
    Field,
    FormGrid,
    FormError,
    TextInput,
    NumberInput,
    SelectInput,
    MoneyInput,
} from '../../components/FormField';
import { Plus, Trash2, Edit, DollarSign, Save, Loader2, Link2 } from 'lucide-react';
import ConfirmDialog from '../../components/ConfirmDialog';
import { useToast } from '../../context/ToastContext';
import { formatCurrency, formatDate } from '../../utils/helpers';
import { useSettings } from '../../context/SettingsContext';

const PAYMENT_METHODS = [
    'cash',
    'bank_transfer',
    'card',
    'pos',
    'cheque',
    'other',
];

const emptyForm = () => ({
    employee_name: '',
    amount: '',
    expense_category_id: '',
    payment_method: 'cash',
    expense_date: new Date().toISOString().split('T')[0],
    reference: '',
    notes: '',
});

const SalaryList = () => {
    const { currencySymbol } = useSettings();
    const [salaries, setSalaries] = useState([]);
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

    const load = () => {
        api.get('/salaries', { params: { per_page: 200 } }).then((res) => {
            setSalaries(extractRows(res.data?.data || res.data));
        }).catch(() => {}).finally(() => setLoading(false));
    };

    useEffect(() => {
        load();
        api.get('/salaries/categories').then((res) => {
            const d = res.data?.data || res.data?.categories || res.data || [];
            setCategories(Array.isArray(d) ? d : []);
        }).catch(() => {});
    }, []);

    const set = (key) => (e) => setForm((f) => ({ ...f, [key]: e.target.value }));

    const openAdd = () => {
        setEditing(null);
        setForm(emptyForm());
        setErrors({});
        setFormError('');
        setShowModal(true);
    };

    const openEdit = (row) => {
        setEditing(row);
        setErrors({});
        setFormError('');
        setForm({
            employee_name: row.employee_name || '',
            amount: row.amount ?? '',
            expense_category_id: row.expense_category_id || '',
            payment_method: row.payment_method || 'cash',
            expense_date: (row.expense_date || row.date || '').split(' ')[0] || new Date().toISOString().split('T')[0],
            reference: row.reference || '',
            notes: row.notes || '',
        });
        setShowModal(true);
    };

    const handleSave = async () => {
        setFormError('');
        setErrors({});

        const nextErrors = {};
        if (!form.employee_name.trim()) nextErrors.employee_name = 'Enter the employee name.';
        if (!form.amount || Number(form.amount) <= 0) nextErrors.amount = 'Enter an amount greater than zero.';
        if (!form.expense_category_id) nextErrors.expense_category_id = 'Choose a salary category.';

        if (Object.keys(nextErrors).length) {
            setErrors(nextErrors);
            setFormError('Please correct the highlighted fields.');
            return;
        }

        setSaving(true);
        const payload = {
            employee_name: form.employee_name,
            amount: form.amount,
            expense_category_id: form.expense_category_id,
            payment_method: form.payment_method,
            expense_date: form.expense_date,
            reference: form.reference,
            notes: form.notes,
            is_salary: true,
        };

        try {
            if (editing) await api.put(`/salaries/${editing.id}`, payload);
            else await api.post('/salaries', payload);
            toast({
                title: 'Success',
                description: editing ? 'Salary updated' : 'Salary recorded',
                type: 'success',
            });
            setShowModal(false);
            setErrors({});
            setFormError('');
            load();
        } catch (err) {
            const e = err.response?.data?.errors || {};
            setErrors(e);
            setFormError(
                Object.values(e)[0]?.[0] ||
                    err.response?.data?.message ||
                    'Failed to save the salary.',
            );
        }
        setSaving(false);
    };

    const handleDelete = async () => {
        try {
            await api.delete(`/salaries/${deleteId}`);
            toast({ title: 'Deleted', type: 'success' });
            load();
        } catch (err) {
            toast({
                title: 'Error',
                description: err.response?.data?.message || 'Delete failed',
                type: 'error',
            });
        }
        setDeleteId(null);
    };

    const columns = [
        {
            key: 'employee_name',
            label: 'Employee',
            truncate: 220,
            render: (row) => (
                <div className="flex items-center gap-2.5 min-w-0">                        <div className="w-8 h-8 rounded-lg bg-violet-50 dark:bg-violet-950/50 text-violet-600 dark:text-violet-400 flex items-center justify-center font-bold text-xs shrink-0 border border-violet-100 dark:border-violet-800">
                        <DollarSign className="w-4 h-4" />
                    </div>
                    <div>
                        <p className="font-medium text-gray-900 dark:text-white truncate">
                            {row.employee_name || '—'}
                        </p>
                        {row.reference && (
                            <p className="text-xs text-gray-500 dark:text-gray-400 truncate">
                                {row.reference}
                            </p>
                        )}
                    </div>
                </div>
            ),
        },
        {
            key: 'amount',
            label: 'Amount',
            render: (row) => (
                <span className="font-semibold text-gray-900 dark:text-white">
                    {cur(row.amount)}
                </span>
            ),
        },
        {
            key: 'category',
            label: 'Category',
            render: (row) => (
                <span className="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    {row.category?.name || '—'}
                </span>
            ),
        },
        {
            key: 'expense_date',
            label: 'Date',
            render: (row) => formatDate(row.expense_date || row.date || row.created_at),
        },
        {
            key: 'payment_method',
            label: 'Payment',
            hideBelow: 'lg',
            render: (row) => (
                <span className="capitalize text-xs font-medium text-gray-600 dark:text-gray-400">
                    {(row.payment_method || '—').replace('_', ' ')}
                </span>
            ),
        },
        {
            key: 'actions',
            label: 'Actions',
            sticky: true,
            render: (row) => (
                <div className="flex gap-1">
                    <button
                        onClick={() => openEdit(row)}
                        title="Edit salary"
                        className="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition-colors"
                    >
                        <Edit className="w-4 h-4" />
                    </button>
                    <button
                        onClick={() => setDeleteId(row.id)}
                        title="Delete salary"
                        className="p-1.5 rounded-lg hover:bg-red-50 dark:hover:bg-red-950/30 text-red-500 transition-colors"
                    >
                        <Trash2 className="w-4 h-4" />
                    </button>
                </div>
            ),
        },
    ];

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Salaries</h1>
                    <p className="text-gray-500 text-sm mt-0.5">
                        Record and monitor staff salaries
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    <a
                        href="/expenses"
                        className="inline-flex items-center gap-1.5 text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200 transition-colors"
                    >
                        <Link2 className="w-4 h-4" />
                        Expenses
                    </a>
                    <button
                        onClick={openAdd}
                        className="btn-primary flex items-center justify-center gap-2 text-sm shadow-sm w-full sm:w-auto"
                    >
                        <Plus className="w-4 h-4" />
                        Add Salary
                    </button>
                </div>
            </div>

            <DataTable
                columns={columns}
                data={salaries}
                loading={loading}
                searchPlaceholder="Search salaries by employee or reference..."
                onSearch={(term, cfg) => api.get('/salaries', cfg)}
                rowsPerPage={15}
            />

            <Modal
                open={showModal}
                onClose={() => setShowModal(false)}
                title={editing ? 'Edit Salary' : 'Record Salary'}
                subtitle={
                    editing
                        ? `Update salary for ${editing.employee_name || 'this employee'}`
                        : 'Fill in the salary details below.'
                }
                icon={DollarSign}
                size="md"
                footer={
                    <>
                        <button
                            onClick={() => setShowModal(false)}
                            className="btn-secondary text-sm py-2 px-4"
                        >
                            Cancel
                        </button>
                        <button
                            onClick={handleSave}
                            disabled={saving}
                            className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50 shadow-sm"
                        >
                            {saving ? (
                                <Loader2 className="w-4 h-4 animate-spin" />
                            ) : (
                                <Save className="w-4 h-4" />
                            )}
                            {saving
                                ? 'Saving...'
                                : editing
                                    ? 'Update Salary'
                                    : 'Save Salary'}
                        </button>
                    </>
                }
            >
                <div className="space-y-4 text-sm">
                    <FormError>{formError}</FormError>

                    <Field label="Employee Name" required error={errors.employee_name}>
                        <TextInput
                            value={form.employee_name}
                            onChange={set('employee_name')}
                            error={errors.employee_name}
                            placeholder="e.g. Daniel Okafor"
                        />
                    </Field>

                    <FormGrid gap="gap-3">
                        <Field label="Amount" required error={errors.amount}>
                            <MoneyInput
                                value={form.amount}
                                onChange={set('amount')}
                                error={errors.amount}
                                symbol={currencySymbol}
                                placeholder="0.00"
                            />
                        </Field>
                        <Field
                            label="Salary Category"
                            required
                            error={errors.expense_category_id}
                        >
                            <SelectInput
                                value={form.expense_category_id}
                                onChange={set('expense_category_id')}
                                error={errors.expense_category_id}
                            >
                                <option value="">Select category</option>
                                {categories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </SelectInput>
                        </Field>
                    </FormGrid>

                    <FormGrid gap="gap-3">
                        <Field label="Payment Method" required error={errors.payment_method}>
                            <SelectInput
                                value={form.payment_method}
                                onChange={set('payment_method')}
                                error={errors.payment_method}
                            >
                                {PAYMENT_METHODS.map((m) => (
                                    <option key={m} value={m}>
                                        {m.replace('_', ' ').toUpperCase()}
                                    </option>
                                ))}
                            </SelectInput>
                        </Field>
                        <Field label="Salary Date" required error={errors.expense_date}>
                            <TextInput
                                type="date"
                                value={form.expense_date}
                                onChange={set('expense_date')}
                                error={errors.expense_date}
                            />
                        </Field>
                    </FormGrid>

                    <Field label="Reference" error={errors.reference}>
                        <TextInput
                            value={form.reference}
                            onChange={set('reference')}
                            error={errors.reference}
                            placeholder="e.g. SAL-2026-01"
                        />
                    </Field>

                    <Field label="Notes" error={errors.notes}>
                        <TextInput
                            value={form.notes}
                            onChange={set('notes')}
                            error={errors.notes}
                            placeholder="Optional notes"
                        />
                    </Field>
                </div>
            </Modal>

            <ConfirmDialog
                isOpen={!!deleteId}
                onClose={() => setDeleteId(null)}
                onConfirm={handleDelete}
                title="Delete Salary"
                message="Are you sure you want to delete this salary record?"
                confirmText="Delete"
            />
        </div>
    );
};

export default SalaryList;
