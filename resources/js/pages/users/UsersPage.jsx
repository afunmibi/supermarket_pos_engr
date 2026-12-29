import React, { useState, useEffect } from 'react';
import api from '../../services/api';
import DataTable, { extractRows } from '../../components/DataTable';
import Modal from '../../components/Modal';
import { Field, TextInput, SelectInput, Toggle } from '../../components/FormField';
import { formatDate } from '../../utils/helpers';
import { Plus, Trash2, Edit, Users, Save, Loader2, ShieldCheck, UserCheck, UserX, Building2 } from 'lucide-react';
import ConfirmDialog from '../../components/ConfirmDialog';
import { useToast } from '../../context/ToastContext';

const emptyForm = { name: '', email: '', password: '', password_confirmation: '', phone: '', role: '', branch_id: '', is_active: true };

const UsersPage = () => {
    const [users, setUsers] = useState([]);
    const [loading, setLoading] = useState(true);
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [deleteId, setDeleteId] = useState(null);
    const [form, setForm] = useState(emptyForm);
    const [roles, setRoles] = useState([]);
    const [branches, setBranches] = useState([]);
    const [saving, setSaving] = useState(false);
    const [reloadKey, setReloadKey] = useState(0);
    const { toast } = useToast();

    const load = () => {
        api.get('/users', { params: { per_page: 200 } }).then(res => {
            setUsers(extractRows(res.data?.data || res.data));
            setReloadKey(k => k + 1);
        }).catch(() => {}).finally(() => setLoading(false));
    };

    useEffect(() => { load(); }, []);

    useEffect(() => {
        api.get('/users/roles').then(res => {
            setRoles(extractRows(res.data?.data || res.data));
        }).catch(() => {});
    }, []);

    useEffect(() => {
        api.get('/branches/options').then(res => {
            setBranches(extractRows(res.data?.data || res.data));
        }).catch(() => {});
    }, []);

    const defaultBranchId = branches.find(b => b.is_default)?.id || branches[0]?.id || '';

    const openAdd = () => {
        setEditing(null);
        setForm({ ...emptyForm, branch_id: defaultBranchId });
        setShowModal(true);
    };
    const openEdit = (row) => {
        setEditing(row);
        setForm({
            name: row.name, email: row.email, phone: row.phone || '',
            password: '', password_confirmation: '', role: row.roles?.[0]?.name || '',
            branch_id: row.branch_id ?? '',
            is_active: row.is_active !== 0 && row.is_active !== false,
        });
        setShowModal(true);
    };

    const toggleStatus = async (row) => {
        try {
            const res = await api.post(`/users/${row.id}/status`);
            toast({
                title: res.data?.message || (row.is_active ? 'Account deactivated' : 'Account reactivated'),
                type: 'success',
            });
            load();
        } catch (err) {
            toast({
                title: 'Error',
                description: err.response?.data?.message || 'Could not change account status',
                type: 'error',
            });
        }
    };

    const set = (key) => (e) => setForm(f => ({ ...f, [key]: e.target.type === 'checkbox' ? e.target.checked : e.target.value }));

    const validate = () => {
        if (!form.name.trim()) return 'Full name is required';
        if (!form.email.trim()) return 'Email address is required';
        if (!form.role) return 'Please select a role';
        if (!form.branch_id) return 'Please select the branch this staff member works at';
        if (!editing) {
            if (!form.password) return 'Password is required';
            if (form.password.length < 8) return 'Password must be at least 8 characters';
            if (form.password !== form.password_confirmation) return 'Passwords do not match';
        } else if (form.password) {
            if (form.password.length < 8) return 'Password must be at least 8 characters';
            if (form.password !== form.password_confirmation) return 'Passwords do not match';
        }
        return null;
    };

    const handleSave = async () => {
        const err = validate();
        if (err) return toast({ title: 'Check the form', description: err, type: 'error' });

        setSaving(true);
        const payload = {
            name: form.name,
            email: form.email,
            phone: form.phone || null,
            role: form.role,
            branch_id: form.branch_id || null,
            is_active: form.is_active,
        };
        const includePassword = (!editing || form.password);
        if (includePassword) {
            payload.password = form.password;
            payload.password_confirmation = form.password_confirmation;
        }
        try {
            if (editing) await api.put(`/users/${editing.id}`, payload);
            else await api.post('/users', payload);
            toast({ title: 'Success', description: editing ? 'User updated successfully' : 'User account created successfully', type: 'success' });
            setShowModal(false);
            load();
        } catch (err) {
            const e = err.response?.data?.errors || {};
            const firstVal = Object.values(e)[0];
            const first = Array.isArray(firstVal) ? firstVal[0] : (typeof firstVal === 'string' ? firstVal : (err.response?.data?.message || err.message || 'Failed to save user account'));
            toast({ title: 'Error', description: first, type: 'error' });
        }
        setSaving(false);
    };

    const handleDelete = async () => {
        try { await api.delete(`/users/${deleteId}`); toast({ title: 'Deleted', type: 'success' }); load(); }
        catch (err) { toast({ title: 'Error', description: err.response?.data?.message || 'Delete failed', type: 'error' }); }
        setDeleteId(null);
    };

    const columns = [
        { key: 'name', label: 'User', render: (row) => (
            <div className="flex items-center gap-2.5">
                <div className="w-8 h-8 rounded-full bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold text-xs shrink-0 border border-indigo-100 dark:border-indigo-800">
                    {(row.name || 'U').slice(0, 2).toUpperCase()}
                </div>
                <div>
                    <p className="font-medium text-gray-900 dark:text-white">{row.name}</p>
                    <p className="text-xs text-gray-500">{row.email}</p>
                </div>
            </div>
        )},
        { key: 'phone', label: 'Phone', hideBelow: 'md', render: (row) => row.phone || '—' },
        { key: 'branch', label: 'Branch', render: (row) => (
            <span className="inline-flex items-center gap-1 text-xs font-medium text-zinc-600 dark:text-zinc-300">
                <Building2 className="w-3.5 h-3.5 text-zinc-400" />
                {row.branch?.name || 'Unassigned'}
                {row.branch?.is_default && (
                    <span className="px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 dark:bg-sky-950/50 dark:text-sky-300 text-[10px] font-semibold">Main</span>
                )}
            </span>
        )},
        { key: 'roles', label: 'System Role', render: (row) => {
            const names = row.roles?.map(r => r.name) || [];
            const rName = names.length ? names.join(', ').replace(/_/g, ' ') : 'Staff';
            return (
                <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300 capitalize">
                    <ShieldCheck className="w-3 h-3" /> {rName}
                </span>
            );
        }},
        { key: 'is_active', label: 'Status', render: (row) => (
            <span className={`px-2 py-0.5 rounded-full text-xs font-semibold ${row.is_active ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-red-100 text-red-800 dark:bg-red-950/50 dark:text-red-300'}`}>
                {row.is_active ? 'Active' : 'Disabled'}
            </span>
        )},
        { key: 'created_at', label: 'Created', hideBelow: '2xl', render: (row) => formatDate(row.created_at) },
        { key: 'actions', label: 'Actions', sticky: true, render: (row) => (
            <div className="flex gap-1">
                <button onClick={() => openEdit(row)} title="Edit user" className="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition-colors"><Edit className="w-4 h-4" /></button>
                <button
                    onClick={() => toggleStatus(row)}
                    title={row.is_active ? 'Deactivate (fire) this staff member' : 'Reactivate this staff member'}
                    className={`p-1.5 rounded-lg transition-colors ${row.is_active
                        ? 'hover:bg-amber-50 dark:hover:bg-amber-950/30 text-amber-600'
                        : 'hover:bg-emerald-50 dark:hover:bg-emerald-950/30 text-emerald-600'}`}
                >
                    {row.is_active ? <UserX className="w-4 h-4" /> : <UserCheck className="w-4 h-4" />}
                </button>
                <button onClick={() => setDeleteId(row.id)} title="Delete user" className="p-1.5 rounded-lg hover:bg-red-50 dark:hover:bg-red-950/30 text-red-500 transition-colors"><Trash2 className="w-4 h-4" /></button>
            </div>
        )},
    ];

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Staff & Users</h1>
                    <p className="text-gray-500 text-sm mt-0.5">Manage employee access, POS operator accounts and roles</p>
                </div>
                <button onClick={openAdd} className="btn-primary flex items-center justify-center gap-2 text-sm shadow-sm w-full sm:w-auto"><Plus className="w-4 h-4" /> Add User</button>
            </div>

            <DataTable
                key={reloadKey}
                columns={columns}
                data={users}
                loading={loading}
                searchPlaceholder="Search by name, email or phone..."
                onSearch={(term, cfg) => api.get('/users', cfg)}
                rowsPerPage={15}
            />

            {/* Restyled Compact Sleek Modal Form */}
            <Modal
                open={showModal}
                onClose={() => setShowModal(false)}
                title={editing ? 'Edit Staff Account' : 'Add Staff Account'}
                subtitle={editing ? `Update details for ${editing.name}` : 'Create login credentials for a new employee.'}
                icon={Users}
                size="md"
                footer={
                    <>
                        <button onClick={() => setShowModal(false)} className="btn-secondary text-sm py-2 px-4">Cancel</button>
                        <button onClick={handleSave} disabled={saving} className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50 shadow-sm">
                            {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                            {saving ? 'Saving...' : (editing ? 'Update Account' : 'Create Account')}
                        </button>
                    </>
                }
            >
                <div className="space-y-3.5 text-sm">
                    <Field label="Full Name" required>
                        <TextInput value={form.name} onChange={set('name')} placeholder="e.g. Felix Manager" />
                    </Field>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <Field label="Email Address" required>
                            <TextInput type="email" value={form.email} onChange={set('email')} placeholder="staff@store.com" />
                        </Field>
                        <Field label="Phone Number">
                            <TextInput value={form.phone} onChange={set('phone')} placeholder="+234 800 000 0000" />
                        </Field>
                    </div>

                    <Field label="Branch" required hint="The outlet this staff member works and sells from.">
                        <SelectInput value={form.branch_id} onChange={set('branch_id')}>
                            <option value="">Select branch</option>
                            {branches.map(b => (
                                <option key={b.id} value={b.id}>
                                    {b.name}{b.is_default ? ' — Head Office' : ''}
                                </option>
                            ))}
                        </SelectInput>
                    </Field>

                    <Field label="System Role" required>
                        <SelectInput value={form.role} onChange={set('role')}>
                            <option value="">Select account role</option>
                            {roles.map(r => <option key={r.id || r.name} value={r.name}>{r.name.replace(/_/g, ' ').toUpperCase()}</option>)}
                        </SelectInput>
                    </Field>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <Field label={editing ? 'New Password (optional)' : 'Password'} required={!editing} hint={editing ? 'Leave blank to keep current' : 'Min 8 chars'}>
                            <TextInput type="password" value={form.password} onChange={set('password')} placeholder="••••••••" />
                        </Field>
                        <Field label="Confirm Password" required={!editing}>
                            <TextInput type="password" value={form.password_confirmation} onChange={set('password_confirmation')} placeholder="••••••••" />
                        </Field>
                    </div>

                    <div className="pt-1">
                        <Toggle checked={form.is_active} onChange={(v) => setForm(f => ({ ...f, is_active: v }))} label="Active Account" desc="Allow user to log in and operate POS" />
                    </div>
                </div>
            </Modal>

            <ConfirmDialog isOpen={!!deleteId} onClose={() => setDeleteId(null)} onConfirm={handleDelete} title="Delete User" message="Are you sure you want to delete this staff account?" confirmText="Delete" />
        </div>
    );
};

export default UsersPage;
