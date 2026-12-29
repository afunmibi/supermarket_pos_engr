import React, { useState, useEffect } from 'react';
import api from '../../services/api';
import ExportButtons from '../../components/ExportButtons';
import DataTable, { extractRows } from '../../components/DataTable';
import Modal from '../../components/Modal';
import { Field, FormError, TextInput, TextAreaInput } from '../../components/FormField';
import { Plus, Trash2, Edit, Tags, Save, Loader2, FolderTree } from 'lucide-react';
import ConfirmDialog from '../../components/ConfirmDialog';
import { useToast } from '../../context/ToastContext';

const emptyForm = { name: '', description: '' };

const CategoryList = () => {
    const [categories, setCategories] = useState([]);
    const [loading, setLoading] = useState(true);
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [deleteId, setDeleteId] = useState(null);
    const [form, setForm] = useState(emptyForm);
    const [saving, setSaving] = useState(false);
    const [formError, setFormError] = useState('');
    const [errors, setErrors] = useState({});
    const { toast } = useToast();

    const load = () => {
        api.get('/categories', { params: { per_page: 200 } }).then(res => {
            setCategories(extractRows(res.data?.data || res.data));
        }).catch(() => {}).finally(() => setLoading(false));
    };
    useEffect(() => { load(); }, []);

    const set = (key) => (e) => setForm(f => ({ ...f, [key]: e.target.value }));

    const openAdd = () => { setEditing(null); setForm(emptyForm); setErrors({}); setFormError(''); setShowModal(true); };
    const openEdit = (row) => { setEditing(row); setForm({ name: row.name, description: row.description || '' }); setErrors({}); setFormError(''); setShowModal(true); };

    const handleSave = async () => {
        setFormError('');
        setErrors({});

        if (!form.name.trim()) {
            setErrors({ name: 'Give the category a name.' });
            setFormError('Please correct the highlighted fields.');

            return;
        }

        setSaving(true);
        try {
            if (editing) await api.put(`/categories/${editing.id}`, form);
            else await api.post('/categories', form);
            toast({ title: 'Success', description: editing ? 'Category updated' : 'Category created', type: 'success' });
            setShowModal(false); setErrors({}); setFormError('');
            load();
        } catch (err) {
            const e = err.response?.data?.errors || {};
            setErrors(e);
            setFormError(Object.values(e)[0]?.[0] || err.response?.data?.message || 'Failed to save category');
            toast({ title: 'Error', description: Object.values(e)[0]?.[0] || err.response?.data?.message || 'Failed to save category', type: 'error' });
        }
        setSaving(false);
    };

    const handleDelete = async () => {
        try { await api.delete(`/categories/${deleteId}`); toast({ title: 'Deleted', type: 'success' }); load(); }
        catch (err) { toast({ title: 'Error', description: err.response?.data?.message || 'Delete failed', type: 'error' }); }
        setDeleteId(null);
    };

    const columns = [
        { key: 'name', label: 'Category Name', truncate: 160, render: (row) => (
            <div className="flex items-center gap-2.5">
                <div className="w-8 h-8 rounded-lg bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center font-bold text-xs shrink-0 border border-emerald-100 dark:border-emerald-800">
                    <FolderTree className="w-4 h-4" />
                </div>
                <p className="font-medium text-gray-900 dark:text-white truncate">{row.name}</p>
            </div>
        )},
        { key: 'description', label: 'Description', truncate: 280, hideBelow: 'lg', render: (row) => row.description || '—' },
        { key: 'products_count', label: 'Products Count', render: (row) => (
            <span className="px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                {row.products_count || 0} Items
            </span>
        )},
        { key: 'actions', label: 'Actions', sticky: true, render: (row) => (
            <div className="flex gap-1">
                <button onClick={() => openEdit(row)} title="Edit category" className="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition-colors"><Edit className="w-4 h-4" /></button>
                <button onClick={() => setDeleteId(row.id)} title="Delete category" className="p-1.5 rounded-lg hover:bg-red-50 dark:hover:bg-red-950/30 text-red-500 transition-colors"><Trash2 className="w-4 h-4" /></button>
            </div>
        )},
    ];

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Categories</h1>
                    <p className="text-gray-500 text-sm mt-0.5">Organize your drinks and beverages catalog</p>
                </div>
                <div className="flex items-center gap-2 w-full sm:w-auto">
                    <ExportButtons endpoint="/categories/export" />
                    <button onClick={openAdd} className="btn-primary flex items-center justify-center gap-2 text-sm shadow-sm flex-1 sm:flex-none"><Plus className="w-4 h-4" /> Add Category</button>
                </div>
            </div>

            <DataTable
                columns={columns}
                data={categories}
                loading={loading}
                searchPlaceholder="Search categories..."
                onSearch={(term, cfg) => api.get('/categories', cfg)}
                rowsPerPage={15}
            />

            {/* Restyled Compact Sleek Modal Form */}
            <Modal
                open={showModal}
                onClose={() => setShowModal(false)}
                title={editing ? 'Edit Category' : 'Add Category'}
                subtitle={editing ? `Update details for ${editing.name}` : 'Create a new product group.'}
                icon={Tags}
                size="sm"
                footer={
                    <>
                        <button onClick={() => setShowModal(false)} className="btn-secondary text-sm py-2 px-4">Cancel</button>
                        <button onClick={handleSave} disabled={saving} className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50 shadow-sm">
                            {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                            {saving ? 'Saving...' : (editing ? 'Update Category' : 'Save Category')}
                        </button>
                    </>
                }
            >
                <div className="space-y-4 text-sm">
                    <FormError>{formError}</FormError>

                    <Field label="Category Name" required error={errors.name}>
                        <TextInput value={form.name} onChange={set('name')} error={errors.name} placeholder="e.g. Beer / Soft Drinks" />
                    </Field>
                    <Field label="Description" error={errors.description} hint="Leave it blank and we will write a short one for you.">
                        <TextAreaInput value={form.description} onChange={set('description')} error={errors.description} rows={2} placeholder="What belongs in this category?" />
                    </Field>
                </div>
            </Modal>

            <ConfirmDialog isOpen={!!deleteId} onClose={() => setDeleteId(null)} onConfirm={handleDelete} title="Delete Category" message="Are you sure you want to delete this category? Products in this category may be unlinked." confirmText="Delete" />
        </div>
    );
};

export default CategoryList;
