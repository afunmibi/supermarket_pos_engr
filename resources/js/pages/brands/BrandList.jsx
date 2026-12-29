import React, { useState, useEffect } from 'react';
import api from '../../services/api';
import ExportButtons from '../../components/ExportButtons';
import DataTable, { extractRows } from '../../components/DataTable';
import Modal from '../../components/Modal';
import { Field, FormError, TextInput, TextAreaInput } from '../../components/FormField';
import { Plus, Trash2, Edit, Award, Save, Loader2 } from 'lucide-react';
import ConfirmDialog from '../../components/ConfirmDialog';
import { useToast } from '../../context/ToastContext';

const emptyForm = { name: '', description: '' };

const BrandList = () => {
    const [brands, setBrands] = useState([]);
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
        setLoading(true);
        api.get('/brands', { params: { per_page: 200 } }).then(res => {
            setBrands(extractRows(res.data?.data || res.data));
        }).finally(() => setLoading(false));
    };
    useEffect(() => { load(); }, []);

    const set = (key) => (e) => setForm(f => ({ ...f, [key]: e.target.value }));

    const openAdd = () => { setEditing(null); setForm(emptyForm); setErrors({}); setFormError(''); setShowModal(true); };
    const openEdit = (row) => {
        setEditing(row);
        setForm({ name: row.name || '', description: row.description || '' });
        setErrors({}); setFormError('');
        setShowModal(true);
    };

    const handleSave = async () => {
        setFormError('');
        setErrors({});

        if (!form.name.trim()) {
            setErrors({ name: 'Give the brand a name.' });
            setFormError('Please correct the highlighted fields.');

            return;
        }

        setSaving(true);
        try {
            if (editing) await api.put(`/brands/${editing.id}`, form);
            else await api.post('/brands', form);
            toast({ title: 'Success', description: editing ? 'Brand updated' : 'Brand created', type: 'success' });
            setShowModal(false); setErrors({}); setFormError('');
            load();
        } catch (err) {
            const e = err.response?.data?.errors || {};
            setErrors(e);
            setFormError(Object.values(e)[0]?.[0] || err.response?.data?.message || 'Failed to save brand');
            toast({ title: 'Error', description: Object.values(e)[0]?.[0] || err.response?.data?.message || 'Failed to save brand', type: 'error' });
        }
        setSaving(false);
    };

    const handleDelete = async () => {
        try { await api.delete(`/brands/${deleteId}`); toast({ title: 'Deleted', type: 'success' }); load(); }
        catch (err) { toast({ title: 'Error', description: err.response?.data?.message || 'Delete failed', type: 'error' }); }
        setDeleteId(null);
    };

    const columns = [
        { key: 'name', label: 'Name', truncate: 150, render: (row) => <p className="font-medium truncate">{row.name}</p> },
        { key: 'description', label: 'Description', truncate: 300, hideBelow: 'lg', render: (row) => row.description || '—' },
        { key: 'products_count', label: 'Products', render: (row) => row.products_count || 0 },
        { key: 'actions', label: 'Actions', sticky: true, render: (row) => (
            <div className="flex gap-2">
                <button onClick={() => openEdit(row)} className="p-1 hover:bg-gray-100 dark:hover:bg-gray-700 rounded"><Edit className="w-4 h-4" /></button>
                <button onClick={() => setDeleteId(row.id)} className="p-1 hover:bg-red-100 text-red-500 rounded"><Trash2 className="w-4 h-4" /></button>
            </div>
        )},
    ];

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold">Brands</h1>
                    <p className="text-gray-500 text-sm mt-1">Manage brand names and manufacturer details</p>
                </div>
                <div className="flex items-center gap-2 w-full sm:w-auto">
                    <ExportButtons endpoint="/brands/export" />
                    <button onClick={openAdd} className="btn-primary flex items-center justify-center gap-2 w-full sm:w-auto"><Plus className="w-4 h-4" /> Add Brand</button>
                </div>
            </div>

            <DataTable
                columns={columns}
                data={brands}
                loading={loading}
                searchPlaceholder="Search brands..."
                onSearch={(term, cfg) => api.get('/brands', cfg)}
                rowsPerPage={15}
            />

            <Modal
                open={showModal}
                onClose={() => setShowModal(false)}
                title={editing ? 'Edit Brand' : 'Add Brand'}
                subtitle={editing ? `Update ${editing.name}` : 'Create a new manufacturer brand'}
                icon={Award}
                footer={
                    <>
                        <button onClick={() => setShowModal(false)} className="btn-secondary">Cancel</button>
                        <button onClick={handleSave} disabled={saving} className="btn-primary flex items-center gap-2 disabled:opacity-50">
                            {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />} {saving ? 'Saving...' : (editing ? 'Update Brand' : 'Create Brand')}
                        </button>
                    </>
                }
            >
                <div className="space-y-4">
                    <FormError>{formError}</FormError>
                    <Field label="Brand Name" required error={errors.name}>
                        <TextInput value={form.name} onChange={set('name')} error={errors.name} placeholder="e.g. Apple, Samsung, Anker" />
                    </Field>
                    <Field label="Description" error={errors.description} hint="Leave it blank and we will write a short one for you.">
                        <TextAreaInput value={form.description} onChange={set('description')} error={errors.description} placeholder="Short brand description" />
                    </Field>
                </div>
            </Modal>

            <ConfirmDialog isOpen={!!deleteId} onClose={() => setDeleteId(null)} onConfirm={handleDelete} title="Delete Brand" message="Are you sure you want to delete this brand?" confirmText="Delete" />
        </div>
    );
};

export default BrandList;
