import React, { useCallback, useEffect, useMemo, useState } from 'react';
import api from '../../services/api';
import Modal from '../../components/Modal';
import ConfirmDialog from '../../components/ConfirmDialog';
import { Field, TextInput, SelectInput, Toggle } from '../../components/FormField';
import { useToast } from '../../context/ToastContext';
import { useAuth } from '../../context/AuthContext';
import {
    Landmark, Plus, Save, Loader2, Trash2, Pencil, Lock, RefreshCw,
    Building2, Star, ShieldCheck,
} from 'lucide-react';

const emptyForm = () => ({
    branch_id: '',
    bank_name: '',
    account_name: '',
    account_number: '',
    is_primary: false,
});

/**
 * Bank accounts per outlet. The head office may bank with any supported bank;
 * every branch office is paid into Moniepoint, permanently.
 */
const BankAccountsPage = () => {
    const { toast } = useToast();
    const { hasPermission } = useAuth();
    const canView = hasPermission('branches.view');
    const canManage = hasPermission('branches.manage');

    const [accounts, setAccounts] = useState([]);
    const [meta, setMeta] = useState({ banks: [], branches: [] });
    const [loading, setLoading] = useState(true);
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [form, setForm] = useState(emptyForm());
    const [saving, setSaving] = useState(false);
    const [formError, setFormError] = useState('');
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [restoring, setRestoring] = useState(false);

    const load = useCallback(async () => {
        try {
            const res = await api.get('/bank-accounts');
            setAccounts(Array.isArray(res.data?.data) ? res.data.data : []);
            setMeta({
                banks: res.data?.meta?.banks || [],
                branches: res.data?.meta?.branches || [],
            });
        } catch {
            toast({ title: 'Error', description: 'Failed to load bank accounts', type: 'error' });
        } finally {
            setLoading(false);
        }
    }, [toast]);

    useEffect(() => { load(); }, [load]);

    const selectedBranch = useMemo(
        () => meta.branches.find((branch) => String(branch.id) === String(form.branch_id)) || null,
        [meta.branches, form.branch_id],
    );

    // A branch office gets Moniepoint only; the head office gets the full list.
    const bankOptions = selectedBranch ? selectedBranch.banks : meta.banks;

    const openAdd = () => {
        const firstBranch = meta.branches[0];
        setEditing(null);
        setForm({
            ...emptyForm(),
            branch_id: firstBranch ? String(firstBranch.id) : '',
            bank_name: firstBranch?.banks?.[0] || '',
        });
        setFormError('');
        setShowModal(true);
    };

    const openEdit = (account) => {
        setEditing(account);
        setForm({
            branch_id: String(account.branch_id),
            bank_name: account.bank_name,
            account_name: account.account_name || '',
            account_number: account.account_number || '',
            is_primary: !!account.is_primary,
        });
        setFormError('');
        setShowModal(true);
    };

    const handleBranchChange = (value) => {
        const branch = meta.branches.find((item) => String(item.id) === String(value));
        setForm((prev) => ({
            ...prev,
            branch_id: value,
            bank_name: branch?.banks?.includes(prev.bank_name) ? prev.bank_name : (branch?.banks?.[0] || ''),
        }));
    };

    const branchIsAllowed = useMemo(
        () => {
            if (!form.branch_id) return true;
            const branch = meta.branches.find((b) => String(b.id) === String(form.branch_id));
            return branch ? branch.banks.includes(form.bank_name) : true;
        },
        [form.branch_id, form.bank_name, meta.branches],
    );

    const handleSave = async () => {
        if (!form.branch_id) return setFormError('Choose the outlet this account belongs to.');
        if (!form.bank_name) return setFormError('Choose the bank.');
        if (!form.account_name.trim()) return setFormError('Enter the account name.');
        if (!branchIsAllowed) return setFormError('This outlet can only hold the banks shown for it.');
        if (editing && form.bank_name && !meta.branches.some((b) => String(b.id) === String(form.branch_id) && b.banks.includes(form.bank_name))) {
            return setFormError('This outlet can only hold the banks shown for it.');
        }

        setSaving(true);
        setFormError('');
        try {
            if (editing) {
                await api.put(`/bank-accounts/${editing.id}`, {
                    bank_name: form.bank_name,
                    account_name: form.account_name,
                    account_number: form.account_number,
                    is_primary: form.is_primary,
                });
            } else {
                await api.post('/bank-accounts', form);
            }
            toast({ title: 'Saved', description: editing ? 'Bank account updated' : 'Bank account added', type: 'success' });
            setShowModal(false);
            load();
        } catch (err) {
            setFormError(Object.values(err.response?.data?.errors || {})[0]?.[0] || err.response?.data?.message || 'Failed to save the bank account.');
        }
        setSaving(false);
    };

    const remove = async () => {
        try {
            await api.delete(`/bank-accounts/${deleteTarget.id}`);
            toast({ title: 'Removed', description: 'Bank account deleted', type: 'success' });
            setDeleteTarget(null);
            load();
        } catch (err) {
            toast({ title: 'Not allowed', description: err.response?.data?.message || 'Could not delete the account', type: 'error' });
            setDeleteTarget(null);
        }
    };

    const restoreBranchAccounts = async () => {
        setRestoring(true);
        try {
            const res = await api.post('/bank-accounts/ensure');
            toast({ title: 'Done', description: res.data?.message || 'Branch accounts checked', type: 'success' });
            load();
        } catch {
            toast({ title: 'Error', description: 'Could not restore the branch accounts', type: 'error' });
        }
        setRestoring(false);
    };

    const grouped = useMemo(() => {
        const map = new Map();
        accounts.forEach((account) => {
            const key = account.branch_id;
            if (!map.has(key)) {
                map.set(key, {
                    branch_id: key,
                    branch_name: account.branch_name || 'Unknown outlet',
                    is_head_office: account.is_head_office,
                    accounts: [],
                });
            }
            map.get(key).accounts.push(account);
        });
        return Array.from(map.values()).sort((a, b) => Number(b.is_head_office) - Number(a.is_head_office));
    }, [accounts]);

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight flex items-center gap-2">
                        <Landmark className="w-6 h-6 text-primary" /> Bank Accounts
                    </h1>
                    <p className="text-gray-500 text-sm mt-0.5">
                        The head office can bank with any supported bank. Every branch keeps a permanent Moniepoint account.
                    </p>
                </div>
                {canManage && (
                    <div className="flex items-center gap-2">
                        <button onClick={restoreBranchAccounts} disabled={restoring} className="btn-secondary text-sm py-2 px-3 flex items-center gap-2 disabled:opacity-50">
                            <RefreshCw className={`w-4 h-4 ${restoring ? 'animate-spin' : ''}`} /> Restore branch accounts
                        </button>
                        <button onClick={openAdd} className="btn-primary text-sm py-2 px-4 flex items-center gap-2">
                            <Plus className="w-4 h-4" /> Add account
                        </button>
                    </div>
                )}
            </div>

            <div className="card p-4 flex items-start gap-3 text-sm text-zinc-600">
                <ShieldCheck className="w-5 h-5 text-primary shrink-0 mt-0.5" />
                <p>
                    <span className="font-medium text-zinc-800">Banking rule:</span>{' '}
                    head office — {meta.banks.join(', ')}. Each branch is paid into Moniepoint only, and that account cannot be deleted.
                </p>
            </div>

            {loading ? (
                <div className="py-16 flex justify-center"><Loader2 className="w-6 h-6 animate-spin text-zinc-400" /></div>
            ) : grouped.length === 0 ? (
                <div className="text-center py-16 px-6 border border-dashed border-border rounded-xl bg-white/60">
                    <Landmark className="w-8 h-8 mx-auto mb-3 text-zinc-200" />
                    <p className="text-sm text-muted-foreground">No bank accounts yet. Add the first one to start receiving payments.</p>
                </div>
            ) : (
                <div className="space-y-4">
                    {grouped.map((group) => (
                        <div key={group.branch_id} className="card p-5">
                            <div className="flex items-center gap-2 mb-3">
                                <span className="p-2 rounded-lg bg-gradient-to-br from-sky-500 to-indigo-600 text-white">
                                    <Building2 className="w-4 h-4" />
                                </span>
                                <div>
                                    <h2 className="font-semibold leading-tight">{group.branch_name}</h2>
                                    <p className="text-xs text-muted-foreground">
                                        {group.is_head_office ? 'Head office · any supported bank' : 'Branch office · Moniepoint only'}
                                    </p>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                                {group.accounts.map((account) => (
                                    <div key={account.id} className="rounded-xl border border-border p-3 bg-white">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="text-sm font-semibold truncate flex items-center gap-1.5">
                                                    {account.bank_name}
                                                    {account.is_primary && <Star className="w-3.5 h-3.5 text-amber-500 fill-amber-500" />}
                                                </p>
                                                <p className="text-xs text-zinc-600 truncate">{account.account_name}</p>
                                                <p className="text-xs font-mono text-zinc-500 mt-0.5">{account.account_number || 'No number yet'}</p>
                                            </div>
                                            <div className="flex items-center gap-1 shrink-0">
                                                {account.is_locked ? (
                                                    <span title="Every branch must keep its Moniepoint account" className="p-1.5 text-zinc-400">
                                                        <Lock className="w-4 h-4" />
                                                    </span>
                                                ) : canManage && canView ? (
                                                    <button onClick={() => setDeleteTarget(account)} title="Delete account" className="p-1.5 rounded-lg text-zinc-400 hover:bg-red-50 hover:text-red-500">
                                                        <Trash2 className="w-4 h-4" />
                                                    </button>
                                                ) : null}
                                                {canManage && (
                                                    <button onClick={() => openEdit(account)} title="Edit account" className="p-1.5 rounded-lg text-zinc-500 hover:bg-zinc-100">
                                                        <Pencil className="w-4 h-4" />
                                                    </button>
                                                )}
                                            </div>
                                        </div>
                                        {account.is_locked && (
                                            <p className="mt-2 text-[11px] text-amber-600">Permanent Moniepoint account</p>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
            )}

            <Modal
                open={showModal}
                onClose={() => setShowModal(false)}
                title={editing ? 'Edit bank account' : 'Add bank account'}
                subtitle={editing ? `${editing.bank_name} · ${editing.branch_name}` : 'Choose an outlet and the bank it can hold.'}
                icon={Landmark}
                size="sm"
                footer={
                    <>
                        <button onClick={() => setShowModal(false)} className="btn-secondary text-sm py-2 px-4">Cancel</button>
                        <button
                            onClick={handleSave}
                            disabled={saving || !form.branch_id || !form.bank_name || !form.account_name.trim() || !branchIsAllowed}
                            className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50"
                        >
                            {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                            {saving ? 'Saving...' : 'Save'}
                        </button>
                    </>
                }
            >
                <div className="space-y-3 text-sm">
                    {formError && <p className="text-sm text-red-600">{formError}</p>}

                    <Field label="Outlet" required>
                        <SelectInput
                            value={form.branch_id}
                            onChange={(e) => handleBranchChange(e.target.value)}
                            disabled={!!editing}
                        >
                            <option value="">Choose an outlet</option>
                            {meta.branches.map((branch) => (
                                <option key={branch.id} value={branch.id}>
                                    {branch.name}{branch.is_head_office ? ' (head office)' : ''}
                                </option>
                            ))}
                        </SelectInput>
                    </Field>

                    <Field
                        label="Bank"
                        required
                        hint={selectedBranch && !selectedBranch.is_head_office ? 'Branch offices are paid into Moniepoint only.' : 'Any supported bank.'}
                    >
                        <SelectInput
                            value={form.bank_name}
                            onChange={(e) => setForm((f) => ({ ...f, bank_name: e.target.value }))}
                        >
                            <option value="">Choose a bank</option>
                            {bankOptions.map((bank) => <option key={bank} value={bank}>{bank}</option>)}
                        </SelectInput>
                    </Field>

                    <Field label="Account name" required>
                        <TextInput
                            value={form.account_name}
                            onChange={(e) => setForm((f) => ({ ...f, account_name: e.target.value }))}
                            placeholder="Name on the account"
                        />
                    </Field>

                    <Field label="Account number">
                        <TextInput
                            value={form.account_number}
                            onChange={(e) => setForm((f) => ({ ...f, account_number: e.target.value }))}
                            placeholder="10 digits"
                        />
                    </Field>

                    <Toggle
                        checked={form.is_primary}
                        onChange={(value) => setForm((f) => ({ ...f, is_primary: value }))}
                        label="Primary account"
                        desc="Used by default when this outlet receives payment"
                    />
                </div>
            </Modal>

            <ConfirmDialog
                isOpen={!!deleteTarget}
                onClose={() => setDeleteTarget(null)}
                onConfirm={remove}
                title="Delete this bank account?"
                message={deleteTarget ? `${deleteTarget.bank_name} · ${deleteTarget.branch_name} will be removed.` : ''}
                confirmText="Delete"
            />
        </div>
    );
};

export default BankAccountsPage;
