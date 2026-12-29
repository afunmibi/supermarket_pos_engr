import React, { useCallback, useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import api from '../../services/api';
import Modal from '../../components/Modal';
import ConfirmDialog from '../../components/ConfirmDialog';
import { Field, TextInput, SelectInput, Toggle, FormGrid } from '../../components/FormField';
import { formatCurrency, formatDateTime } from '../../utils/helpers';
import { useSettings } from '../../context/SettingsContext';
import { useToast } from '../../context/ToastContext';
import { useAuth } from '../../context/AuthContext';
import {
    Building2, Plus, Check, Save, Loader2, Users, UserPlus, Trash2, Edit, MapPin,
    Phone, Mail, Star, TrendingUp, Package, Receipt, ShieldCheck, Eye, Printer,
} from 'lucide-react';

const STAFF_ROLES = ['manager', 'cashier', 'storekeeper'];

const emptyStaff = () => ({ name: '', email: '', phone: '', password: '' });

const emptyForm = () => ({
    name: '',
    address: '',
    phone: '',
    email: '',
    manager_name: '',
    is_default: false,
    is_active: true,
    receipt_paper: '58',
    staff: {
        manager: emptyStaff(),
        cashier: emptyStaff(),
        storekeeper: emptyStaff(),
    },
});

const roleBadge = {
    manager: 'bg-indigo-50 text-indigo-700 border-indigo-100',
    cashier: 'bg-emerald-50 text-emerald-700 border-emerald-100',
    storekeeper: 'bg-amber-50 text-amber-700 border-amber-100',
};

const BranchList = () => {
    const { currencySymbol } = useSettings();
    const { toast } = useToast();
    const { user } = useAuth();

    const [branches, setBranches] = useState([]);
    const [meta, setMeta] = useState({ can_manage: false, business_wide: false });
    const [loading, setLoading] = useState(true);
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [form, setForm] = useState(emptyForm());
    const [saving, setSaving] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [detail, setDetail] = useState(null);
    const [loadingDetail, setLoadingDetail] = useState(false);
    const [staffModalBranch, setStaffModalBranch] = useState(null);
    // Which team roles are being created with the branch. Nothing is expanded
    // until a role is picked, which keeps the form short.
    const [staffRoles, setStaffRoles] = useState([]);
    const [staffForm, setStaffForm] = useState({ role: 'cashier', ...emptyStaff() });
    const [savingStaff, setSavingStaff] = useState(false);
    const [searchParams, setSearchParams] = useSearchParams();

    const cur = (value) => formatCurrency(value, currencySymbol);

    const roles = user?.roles?.map((role) => role.name) || [];
    const isAdmin = roles.includes('admin') || roles.includes('super_admin');
    const canManage = meta.can_manage ?? isAdmin;

    const load = useCallback(async () => {
        try {
            const res = await api.get('/branches', { params: { per_page: 100 } });
            setBranches(Array.isArray(res.data?.data) ? res.data.data : []);
            setMeta(res.data?.meta || {});
        } catch {
            toast({ title: 'Error', description: 'Failed to load branches', type: 'error' });
        } finally {
            setLoading(false);
        }
    }, [toast]);

    useEffect(() => { load(); }, [load]);

    const openAdd = () => {
        setEditing(null);
        setForm(emptyForm());
        setStaffRoles([]);
        setShowModal(true);
    };

    /** Add or remove a team role, clearing what was typed when removed. */
    const toggleStaffRole = (role) => {
        const active = staffRoles.includes(role);

        setStaffRoles((roles) => (active ? roles.filter((r) => r !== role) : [...roles, role]));
        setForm((previous) => ({
            ...previous,
            staff: { ...previous.staff, [role]: emptyStaff() },
        }));
    };

    const openEdit = (branch) => {
        setEditing(branch);
        setForm({
            name: branch.name || '',
            address: branch.address || '',
            phone: branch.phone || '',
            email: branch.email || '',
            manager_name: branch.manager_name || '',
            is_default: !!branch.is_default,
            is_active: branch.is_active !== false,
            receipt_paper: branch.receipt_paper || (branch.is_default ? '80' : '58'),
            staff: { manager: emptyStaff(), cashier: emptyStaff(), storekeeper: emptyStaff() },
        });
        setStaffRoles([]);
        setShowModal(true);
    };

    const setStaffField = (role, key) => (event) =>
        setForm((prev) => ({
            ...prev,
            staff: { ...prev.staff, [role]: { ...prev.staff[role], [key]: event.target.value } },
        }));

    const handleSave = async () => {
        if (!form.name.trim()) {
            return toast({ title: 'Check the form', description: 'Branch name is required', type: 'error' });
        }

        const staff = [];
        for (const role of STAFF_ROLES) {
            const entry = form.staff[role];
            const touched = entry.name.trim() || entry.email.trim();

            if (!touched) continue;

            if (!entry.name.trim()) {
                return toast({ title: 'Check the form', description: `${role} name is required`, type: 'error' });
            }
            if (!entry.email.trim()) {
                return toast({ title: 'Check the form', description: `${role} email is required`, type: 'error' });
            }
            if (!editing && entry.password.length < 8) {
                return toast({ title: 'Check the form', description: `${role} password must be at least 8 characters`, type: 'error' });
            }

            staff.push({
                role,
                name: entry.name.trim(),
                email: entry.email.trim(),
                phone: entry.phone.trim() || null,
                password: entry.password,
            });
        }

        setSaving(true);
        try {
            if (editing) {
                await api.put(`/branches/${editing.id}`, {
                    name: form.name,
                    address: form.address || null,
                    phone: form.phone || null,
                    email: form.email || null,
                    manager_name: form.manager_name || null,
                    is_default: form.is_default,
                    is_active: form.is_active,
                    receipt_paper: form.receipt_paper || (form.is_default ? '80' : '58'),
                });
                toast({ title: 'Success', description: 'Branch updated successfully', type: 'success' });
            } else {
                const res = await api.post('/branches', {
                    name: form.name,
                    address: form.address || null,
                    phone: form.phone || null,
                    email: form.email || null,
                    manager_name: form.manager_name || null,
                    is_default: form.is_default,
                    is_active: form.is_active,
                    receipt_paper: form.receipt_paper || (form.is_default ? '80' : '58'),
                    staff,
                });
                toast({ title: 'Branch created', description: res.data?.message || 'Branch created successfully', type: 'success' });
            }
            setShowModal(false);
            load();
        } catch (err) {
            const errors = err.response?.data?.errors || {};
            const first = Object.values(errors)[0]?.[0] || err.response?.data?.message || 'Failed to save branch';
            toast({ title: 'Error', description: first, type: 'error' });
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async () => {
        try {
            await api.delete(`/branches/${deleteTarget.id}`);
            toast({ title: 'Deleted', description: 'Branch deleted successfully', type: 'success' });
            load();
        } catch (err) {
            toast({ title: 'Error', description: err.response?.data?.message || 'Delete failed', type: 'error' });
        }
        setDeleteTarget(null);
    };

    const toggleActive = async (branch) => {
        try {
            await api.put(`/branches/${branch.id}`, { is_active: !branch.is_active });
            toast({ title: 'Updated', description: `${branch.name} ${branch.is_active ? 'deactivated' : 'activated'}`, type: 'success' });
            load();
        } catch (err) {
            toast({ title: 'Error', description: err.response?.data?.message || 'Update failed', type: 'error' });
        }
    };

    const openDetail = async (branch) => {
        setLoadingDetail(true);
        setDetail({ ...branch, recent_sales: [] });
        try {
            const res = await api.get(`/branches/${branch.id}`);
            setDetail(res.data?.data || branch);
        } catch {
            toast({ title: 'Error', description: 'Failed to load branch details', type: 'error' });
        } finally {
            setLoadingDetail(false);
        }
    };

    // Allow deep links such as /branches?branch=3 (used by the dashboard).
    const linkedBranchId = searchParams.get('branch');

    useEffect(() => {
        if (!linkedBranchId) {
            return;
        }

        const known = branches.find((branch) => String(branch.id) === String(linkedBranchId));
        openDetail(known || { id: linkedBranchId });
        // Drop the query string so closing the modal leaves a clean URL.
        setSearchParams({}, { replace: true });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [linkedBranchId, branches]);

    const openStaffModal = (branch) => {
        setStaffModalBranch(branch);
        setStaffForm({ role: 'cashier', ...emptyStaff() });
    };

    const handleAddStaff = async () => {
        if (!staffForm.name.trim() || !staffForm.email.trim()) {
            return toast({ title: 'Check the form', description: 'Name and email are required', type: 'error' });
        }
        if (staffForm.password.length < 8) {
            return toast({ title: 'Check the form', description: 'Password must be at least 8 characters', type: 'error' });
        }

        setSavingStaff(true);
        try {
            const res = await api.post(`/branches/${staffModalBranch.id}/staff`, {
                role: staffForm.role,
                name: staffForm.name,
                email: staffForm.email,
                phone: staffForm.phone || null,
                password: staffForm.password,
            });
            toast({ title: 'Staff added', description: res.data?.message || 'Staff account created', type: 'success' });
            setStaffModalBranch(null);
            load();
        } catch (err) {
            const errors = err.response?.data?.errors || {};
            const first = Object.values(errors)[0]?.[0] || err.response?.data?.message || 'Failed to add staff';
            toast({ title: 'Error', description: first, type: 'error' });
        } finally {
            setSavingStaff(false);
        }
    };

    const totals = branches.reduce(
        (acc, branch) => ({
            salesToday: acc.salesToday + (branch.sales_today || 0),
            transactions: acc.transactions + (branch.transactions_today || 0),
            staff: acc.staff + (branch.staff_count || 0),
        }),
        { salesToday: 0, transactions: 0, staff: 0 },
    );

    // Best performing branch first, so the summary reads top-down.
    const branchesBySales = [...branches].sort(
        (a, b) => (b.sales_today || 0) - (a.sales_today || 0),
    );

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight flex items-center gap-2">
                        <Building2 className="w-6 h-6 text-primary" /> Branches
                    </h1>
                    <p className="text-gray-500 text-sm mt-0.5">
                        Create a branch together with its manager, cashier and storekeeper accounts.
                    </p>
                </div>
                {canManage && (
                    <button onClick={openAdd} className="btn-primary flex items-center gap-2 text-sm shadow-sm">
                        <Plus className="w-4 h-4" /> New Branch
                    </button>
                )}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div className="card p-4">
                    <p className="text-xs uppercase tracking-wide text-muted-foreground">Branches</p>
                    <p className="text-2xl font-bold mt-1">{branches.length}</p>
                </div>
                <div className="card p-4">
                    <p className="text-xs uppercase tracking-wide text-muted-foreground">Sales today (all branches)</p>
                    <p className="text-2xl font-bold mt-1">{cur(totals.salesToday)}</p>
                </div>
                <div className="card p-4">
                    <p className="text-xs uppercase tracking-wide text-muted-foreground">Transactions today</p>
                    <p className="text-2xl font-bold mt-1">
                        {totals.transactions} <span className="text-sm font-normal text-muted-foreground">from {totals.staff} staff</span>
                    </p>
                </div>
            </div>

            {loading ? (
                <div className="py-20 flex justify-center"><Loader2 className="w-6 h-6 animate-spin text-zinc-400" /></div>
            ) : branches.length === 0 ? (
                <div className="text-center py-20 px-6 border border-dashed border-border rounded-xl bg-white/60">
                    <Building2 className="w-8 h-8 mx-auto mb-3 text-zinc-200" />
                    <p className="text-sm text-muted-foreground">No branches yet.</p>
                </div>
            ) : (
                <>
                    {/* Quick per-branch read-out before opening any details. */}
                    <section>
                        <div className="flex items-baseline justify-between gap-3 mb-3">
                            <h2 className="text-sm font-semibold uppercase tracking-wide text-muted-foreground">
                                Branch performance today
                            </h2>
                            <p className="text-xs text-muted-foreground">Select a branch for details</p>
                        </div>

                        <div className="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-3">
                            {branchesBySales.map((branch) => {
                                const sales = branch.sales_today || 0;
                                const share = totals.salesToday > 0 ? (sales / totals.salesToday) * 100 : 0;

                                return (
                                    <button
                                        key={branch.id}
                                        onClick={() => openDetail(branch)}
                                        title={`Open ${branch.name} details`}
                                        className="text-left rounded-xl border border-border bg-white p-3 hover:border-primary/50 hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 transition-all"
                                    >
                                        <div className="flex items-center gap-1.5">
                                            <p className="text-xs font-semibold text-gray-800 dark:text-white truncate">{branch.name}</p>
                                            {branch.is_default && <Star className="w-3 h-3 text-amber-500 shrink-0" />}
                                            {!branch.is_active && (
                                                <span className="shrink-0 text-[10px] font-semibold uppercase text-red-600">Inactive</span>
                                            )}
                                        </div>

                                        <p className="text-lg font-bold mt-1 leading-tight truncate">{cur(sales)}</p>
                                        <p className="text-[11px] text-muted-foreground truncate">
                                            {branch.transactions_today || 0} transaction{(branch.transactions_today || 0) === 1 ? '' : 's'}
                                        </p>

                                        <div className="mt-2 h-1 rounded-full bg-zinc-100 dark:bg-zinc-800 overflow-hidden">
                                            <div
                                                className="h-full rounded-full bg-primary"
                                                style={{ width: `${Math.min(100, share)}%` }}
                                            />
                                        </div>
                                        <p className="text-[10px] text-muted-foreground mt-1">
                                            {share > 0 ? `${share.toFixed(0)}% of today's sales` : 'No sales yet today'}
                                        </p>
                                    </button>
                                );
                            })}
                        </div>
                    </section>

                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                    {branches.map((branch) => (
                        <div key={branch.id} className="card p-5">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <div className="flex items-center gap-2 flex-wrap">
                                        <h2 className="font-semibold text-lg truncate">{branch.name}</h2>
                                        {branch.is_default && (
                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700 border border-amber-100">
                                                <Star className="w-3 h-3" /> Default
                                            </span>
                                        )}
                                        <span className={`px-2 py-0.5 rounded-full text-[11px] font-semibold ${branch.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'}`}>
                                            {branch.is_active ? 'Active' : 'Inactive'}
                                        </span>
                                        <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold ${branch.receipt_paper === '80' ? 'bg-blue-50 text-blue-700 border border-blue-100' : 'bg-teal-50 text-teal-700 border border-teal-100'}`}>
                                            <Printer className="w-3 h-3" /> {branch.receipt_paper === '80' ? '80mm Printer' : '58mm Printer'}
                                        </span>
                                    </div>
                                    <div className="mt-2 space-y-1 text-xs text-zinc-600">
                                        {branch.address && <p className="flex items-center gap-1.5"><MapPin className="w-3.5 h-3.5 text-zinc-400" /> {branch.address}</p>}
                                        {branch.phone && <p className="flex items-center gap-1.5"><Phone className="w-3.5 h-3.5 text-zinc-400" /> {branch.phone}</p>}
                                        {branch.email && <p className="flex items-center gap-1.5"><Mail className="w-3.5 h-3.5 text-zinc-400" /> {branch.email}</p>}
                                    </div>
                                </div>
                                <div className="text-right shrink-0">
                                    <p className="text-xs text-muted-foreground">Sales today</p>
                                    <p className="text-lg font-bold">{cur(branch.sales_today)}</p>
                                    <p className="text-[11px] text-muted-foreground">{branch.transactions_today} transactions</p>
                                </div>
                            </div>

                            <div className="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-3 text-center">
                                <div className="rounded-lg bg-indigo-50/70 py-2">
                                    <TrendingUp className="w-4 h-4 mx-auto text-indigo-500" />
                                    <p className="text-sm font-semibold mt-1">{cur(branch.sales_total)}</p>
                                    <p className="text-[11px] text-muted-foreground">{branch.transactions_total} sales all-time</p>
                                </div>
                                <div className="rounded-lg bg-emerald-50/70 py-2">
                                    <Package className="w-4 h-4 mx-auto text-emerald-500" />
                                    <p className="text-sm font-semibold mt-1">{branch.products_count}</p>
                                    <p className="text-[11px] text-muted-foreground">products</p>
                                </div>
                                <div className="rounded-lg bg-amber-50/70 py-2">
                                    <Users className="w-4 h-4 mx-auto text-amber-500" />
                                    <p className="text-sm font-semibold mt-1">{branch.staff_count}</p>
                                    <p className="text-[11px] text-muted-foreground">staff accounts</p>
                                </div>
                            </div>

                            <div className="mt-4">
                                <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground mb-2">Branch team</p>
                                {branch.staff?.length ? (
                                    <div className="flex flex-wrap gap-2">
                                        {branch.staff.map((member) => (
                                            <span
                                                key={member.id}
                                                title={`${member.email}${member.phone ? ` • ${member.phone}` : ''}`}
                                                className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium border ${roleBadge[member.role] || 'bg-zinc-50 text-zinc-600 border-zinc-200'}`}
                                            >
                                                <ShieldCheck className="w-3 h-3" />
                                                {member.name}
                                                <span className="capitalize opacity-70">· {member.role || 'staff'}</span>
                                            </span>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="text-xs text-muted-foreground">No staff accounts linked to this branch yet.</p>
                                )}
                            </div>

                            <div className="mt-4 pt-4 border-t border-border flex flex-wrap items-center gap-2">
                                <button onClick={() => openDetail(branch)} className="btn-secondary text-xs py-1.5 px-3 flex items-center gap-1.5">
                                    <Eye className="w-3.5 h-3.5" /> Details
                                </button>
                                {canManage && (
                                    <>
                                        <button onClick={() => openStaffModal(branch)} className="btn-secondary text-xs py-1.5 px-3 flex items-center gap-1.5">
                                            <UserPlus className="w-3.5 h-3.5" /> Add staff
                                        </button>
                                        <button onClick={() => openEdit(branch)} className="btn-secondary text-xs py-1.5 px-3 flex items-center gap-1.5">
                                            <Edit className="w-3.5 h-3.5" /> Edit
                                        </button>
                                        <button onClick={() => toggleActive(branch)} className="btn-secondary text-xs py-1.5 px-3">
                                            {branch.is_active ? 'Deactivate' : 'Activate'}
                                        </button>
                                        <button onClick={() => setDeleteTarget(branch)} className="text-xs py-1.5 px-3 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 flex items-center gap-1.5 transition-colors">
                                            <Trash2 className="w-3.5 h-3.5" /> Delete
                                        </button>
                                    </>
                                )}
                            </div>
                        </div>
                    ))}
                    </div>
                </>
            )}

            {/* Create / edit branch */}
            <Modal
                open={showModal}
                onClose={() => setShowModal(false)}
                title={editing ? `Edit ${editing.name}` : 'Create Branch'}
                subtitle={editing ? 'Update branch details and status' : 'Add a new branch with its manager, cashier and storekeeper'}
                icon={Building2}
                size="lg"
                footer={
                    <>
                        <button onClick={() => setShowModal(false)} className="btn-secondary text-sm py-2 px-4">Cancel</button>
                        <button onClick={handleSave} disabled={saving} className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50">
                            {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                            {saving ? 'Saving...' : (editing ? 'Update Branch' : 'Create Branch')}
                        </button>
                    </>
                }
            >
                <div className="space-y-3 text-sm">
                    <FormGrid cols={2}>
                        <Field label="Branch Name" required>
                            <TextInput value={form.name} onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))} placeholder="e.g. Ikeja City Mall Branch" />
                        </Field>
                        <Field label="Phone">
                            <TextInput value={form.phone} onChange={(e) => setForm((f) => ({ ...f, phone: e.target.value }))} placeholder="+234 800 000 0000" />
                        </Field>
                        <Field label="Email">
                            <TextInput type="email" value={form.email} onChange={(e) => setForm((f) => ({ ...f, email: e.target.value }))} placeholder="branch@store.com" />
                        </Field>
                        <Field label="Address">
                            <TextInput value={form.address} onChange={(e) => setForm((f) => ({ ...f, address: e.target.value }))} placeholder="Shop 24, Ikeja City Mall" />
                        </Field>
                    </FormGrid>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 rounded-xl border border-border bg-zinc-50/60 p-3">
                        <Toggle
                            checked={form.is_default}
                            onChange={(value) => setForm((f) => ({
                                ...f,
                                is_default: value,
                                receipt_paper: value ? '80' : f.receipt_paper,
                            }))}
                            label="Default branch"
                            desc="The head office used for business-wide reporting"
                        />
                        <Toggle
                            checked={form.is_active}
                            onChange={(value) => setForm((f) => ({ ...f, is_active: value }))}
                            label="Active"
                            desc="Allow this branch to record sales"
                        />
                    </div>

                    <Field
                        label="Receipt Thermal Printer Hardware Roll Size"
                        hint="Select the physical roll width installed at this branch printer (receipts will automatically format to fit this width)"
                    >
                        <SelectInput
                            value={form.receipt_paper || (form.is_default ? '80' : '58')}
                            onChange={(e) => setForm((f) => ({ ...f, receipt_paper: e.target.value }))}
                        >
                            <option value="58">58mm Thermal Roll (Standard 2-inch roll • 48mm printable width • Main Office standard)</option>
                            <option value="80">80mm Thermal Roll (Wide 3-inch roll • 72mm printable width • D'Wine Affairs & branch standard)</option>
                        </SelectInput>
                    </Field>

                    {!editing && (
                        <div className="pt-3 border-t border-border">
                            <div className="flex items-center justify-between mb-2">
                                <p className="font-semibold flex items-center gap-2 text-[13px]">
                                    <Users className="w-4 h-4 text-primary" /> Branch team
                                    <span className="font-normal text-muted-foreground">(optional)</span>
                                </p>
                                {staffRoles.length > 0 && (
                                    <span className="text-[11px] text-muted-foreground">{staffRoles.length} of {STAFF_ROLES.length} roles</span>
                                )}
                            </div>

                            {/* Roles are chosen first, so the form stays short
                                until an account is actually being created. */}
                            <div className="flex flex-wrap gap-2">
                                {STAFF_ROLES.map((role) => {
                                    const active = staffRoles.includes(role);
                                    return (
                                        <button
                                            key={role}
                                            type="button"
                                            onClick={() => toggleStaffRole(role)}
                                            aria-pressed={active}
                                            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-[12px] font-medium border transition-colors capitalize ${
                                                active
                                                    ? 'bg-primary text-white border-primary'
                                                    : 'bg-white text-zinc-600 border-border hover:border-primary/40 hover:text-primary'
                                            }`}
                                        >
                                            {active ? <Check className="w-3.5 h-3.5" /> : <Plus className="w-3.5 h-3.5" />}
                                            {role}
                                        </button>
                                    );
                                })}
                            </div>

                            {staffRoles.length === 0 && (
                                <p className="text-[11px] text-muted-foreground mt-2">
                                    Tap a role to create its login. Skip this to open the branch without staff.
                                </p>
                            )}

                            <div className="space-y-2 mt-2">
                                {STAFF_ROLES.filter((role) => staffRoles.includes(role)).map((role) => (
                                    <div key={role} className="rounded-xl border border-border p-3">
                                        <div className="flex items-center justify-between mb-2">
                                            <span className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border capitalize ${roleBadge[role]}`}>
                                                <ShieldCheck className="w-3 h-3" /> {role}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => toggleStaffRole(role)}
                                                className="text-[11px] text-zinc-500 hover:text-red-600"
                                            >
                                                Remove
                                            </button>
                                        </div>
                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                            <TextInput
                                                value={form.staff[role].name}
                                                onChange={setStaffField(role, 'name')}
                                                placeholder={`${role} full name`}
                                            />
                                            <TextInput
                                                type="email"
                                                value={form.staff[role].email}
                                                onChange={setStaffField(role, 'email')}
                                                placeholder={`${role}@store.com`}
                                            />
                                            <TextInput
                                                value={form.staff[role].phone}
                                                onChange={setStaffField(role, 'phone')}
                                                placeholder="Phone (optional)"
                                            />
                                            <TextInput
                                                type="password"
                                                value={form.staff[role].password}
                                                onChange={setStaffField(role, 'password')}
                                                placeholder="Password (min 8 chars)"
                                            />
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </Modal>

            {/* Add staff to existing branch */}
            <Modal
                open={!!staffModalBranch}
                onClose={() => setStaffModalBranch(null)}
                title={`Add staff to ${staffModalBranch?.name || 'branch'}`}
                subtitle="Create a login for a branch team member"
                icon={UserPlus}
                size="md"
                footer={
                    <>
                        <button onClick={() => setStaffModalBranch(null)} className="btn-secondary text-sm py-2 px-4">Cancel</button>
                        <button onClick={handleAddStaff} disabled={savingStaff} className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50">
                            {savingStaff ? <Loader2 className="w-4 h-4 animate-spin" /> : <UserPlus className="w-4 h-4" />}
                            {savingStaff ? 'Saving...' : 'Create Account'}
                        </button>
                    </>
                }
            >
                <div className="space-y-3.5 text-sm">
                    <Field label="Role" required>
                        <SelectInput value={staffForm.role} onChange={(e) => setStaffForm((f) => ({ ...f, role: e.target.value }))}>
                            {STAFF_ROLES.map((role) => <option key={role} value={role}>{role.toUpperCase()}</option>)}
                        </SelectInput>
                    </Field>
                    <Field label="Full Name" required>
                        <TextInput value={staffForm.name} onChange={(e) => setStaffForm((f) => ({ ...f, name: e.target.value }))} placeholder="e.g. Grace Uche" />
                    </Field>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <Field label="Email" required>
                            <TextInput type="email" value={staffForm.email} onChange={(e) => setStaffForm((f) => ({ ...f, email: e.target.value }))} placeholder="staff@store.com" />
                        </Field>
                        <Field label="Phone">
                            <TextInput value={staffForm.phone} onChange={(e) => setStaffForm((f) => ({ ...f, phone: e.target.value }))} placeholder="+234 800 000 0000" />
                        </Field>
                    </div>
                    <Field label="Password" required hint="Minimum 8 characters">
                        <TextInput type="password" value={staffForm.password} onChange={(e) => setStaffForm((f) => ({ ...f, password: e.target.value }))} placeholder="••••••••" />
                    </Field>
                </div>
            </Modal>

            {/* Branch details */}
            <Modal
                open={!!detail}
                onClose={() => setDetail(null)}
                title={detail?.name || 'Branch details'}
                subtitle={detail ? `${detail.staff_count || 0} staff • ${detail.products_count || 0} products` : ''}
                icon={Building2}
                size="lg"
                footer={detail ? (
                    <>
                        <button onClick={() => setDetail(null)} className="btn-secondary text-sm py-2 px-4">Close</button>
                        <button
                            onClick={() => {
                                const branch = detail;
                                setDetail(null);
                                openEdit(branch);
                            }}
                            className="btn-primary text-sm py-2 px-5 flex items-center gap-2"
                        >
                            <Edit className="w-4 h-4" /> Rename / Edit Branch
                        </button>
                    </>
                ) : null}
            >
                {detail && (
                    <div className="space-y-5 text-sm">
                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div className="rounded-lg bg-zinc-50 p-3">
                                <p className="text-[11px] uppercase text-muted-foreground">Sales today</p>
                                <p className="font-bold mt-0.5">{cur(detail.sales_today)}</p>
                            </div>
                            <div className="rounded-lg bg-zinc-50 p-3">
                                <p className="text-[11px] uppercase text-muted-foreground">Transactions</p>
                                <p className="font-bold mt-0.5">{detail.transactions_today}</p>
                            </div>
                            <div className="rounded-lg bg-zinc-50 p-3">
                                <p className="text-[11px] uppercase text-muted-foreground">Profit today</p>
                                <p className="font-bold mt-0.5">{cur(detail.profit_today)}</p>
                            </div>
                            <div className="rounded-lg bg-zinc-50 p-3">
                                <p className="text-[11px] uppercase text-muted-foreground">All-time sales</p>
                                <p className="font-bold mt-0.5">{cur(detail.sales_total)}</p>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border bg-zinc-50/80 p-3">
                            <div>
                                <p className="text-[11px] uppercase text-muted-foreground font-semibold">Assigned Thermal Printer</p>
                                <p className="font-bold text-zinc-900 flex items-center gap-1.5 mt-0.5">
                                    <Printer className="w-4 h-4 text-primary" />
                                    {detail.receipt_paper === '80' ? '80mm Wide Thermal Roll (72mm print width)' : '58mm Standard Thermal Roll (48mm print width)'}
                                </p>
                            </div>
                            <span className={`px-2.5 py-1 rounded-full text-xs font-semibold ${detail.receipt_paper === '80' ? 'bg-blue-100 text-blue-800' : 'bg-teal-100 text-teal-800'}`}>
                                {detail.receipt_paper === '80' ? '80mm' : '58mm'} Roll
                            </span>
                        </div>

                        <div>
                            <p className="font-semibold mb-2 flex items-center gap-2"><Users className="w-4 h-4 text-primary" /> Team</p>
                            {detail.staff?.length ? (
                                <div className="overflow-x-auto rounded-xl border border-border">
                                    <table className="min-w-full divide-y divide-border text-sm">
                                        <thead className="bg-zinc-50/80">
                                            <tr>
                                                <th className="px-3 py-2 text-left text-[11px] uppercase text-muted-foreground">Name</th>
                                                <th className="px-3 py-2 text-left text-[11px] uppercase text-muted-foreground">Role</th>
                                                <th className="px-3 py-2 text-left text-[11px] uppercase text-muted-foreground">Email</th>
                                                <th className="px-3 py-2 text-left text-[11px] uppercase text-muted-foreground">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border">
                                            {detail.staff.map((member) => (
                                                <tr key={member.id}>
                                                    <td className="px-3 py-2 font-medium">{member.name}</td>
                                                    <td className="px-3 py-2 capitalize">{(member.role || 'staff').replace('_', ' ')}</td>
                                                    <td className="px-3 py-2 text-zinc-600">{member.email}</td>
                                                    <td className="px-3 py-2">
                                                        <span className={`px-2 py-0.5 rounded-full text-[11px] font-semibold ${member.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'}`}>
                                                            {member.is_active ? 'Active' : 'Disabled'}
                                                        </span>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            ) : (
                                <p className="text-xs text-muted-foreground">No staff accounts yet.</p>
                            )}
                        </div>

                        <div>
                            <p className="font-semibold mb-2 flex items-center gap-2"><Receipt className="w-4 h-4 text-primary" /> Latest sales at this branch</p>
                            {loadingDetail ? (
                                <div className="py-6 flex justify-center"><Loader2 className="w-5 h-5 animate-spin text-zinc-400" /></div>
                            ) : detail.recent_sales?.length ? (
                                <div className="space-y-2">
                                    {detail.recent_sales.map((sale) => (
                                        <div key={sale.id} className="rounded-lg bg-zinc-50 px-3 py-2">
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="min-w-0">
                                                    <p className="font-medium truncate">{sale.receipt_number || `#${sale.id}`}</p>
                                                    <p className="text-xs text-muted-foreground truncate">
                                                        {sale.customer_name} • {sale.cashier_name || 'Cashier'} • {formatDateTime(sale.sale_date)}
                                                    </p>
                                                </div>
                                                <div className="text-right shrink-0">
                                                    <p className="font-semibold">{cur(sale.total)}</p>
                                                    <p className="text-[11px] capitalize text-muted-foreground">{sale.payment_status}</p>
                                                </div>
                                            </div>

                                            {sale.items?.length > 0 && (
                                                <p
                                                    className="mt-1 text-xs text-zinc-700 truncate"
                                                    title={sale.items.map((item) => `${item.quantity} × ${item.name}`).join(', ')}
                                                >
                                                    {sale.items.map((item) => `${item.quantity} × ${item.name}`).join(', ')}
                                                </p>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-xs text-muted-foreground">No sales recorded at this branch yet.</p>
                            )}
                        </div>
                    </div>
                )}
            </Modal>

            <ConfirmDialog
                isOpen={!!deleteTarget}
                onClose={() => setDeleteTarget(null)}
                onConfirm={handleDelete}
                title="Delete Branch"
                message={`Are you sure you want to delete "${deleteTarget?.name}"? Branches with sales or staff cannot be deleted.`}
                confirmText="Delete"
            />
        </div>
    );
};

export default BranchList;
