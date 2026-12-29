import React, { useCallback, useEffect, useState } from 'react';
import api from '../../services/api';
import Modal from '../../components/Modal';
import ConfirmDialog from '../../components/ConfirmDialog';
import { Field, TextInput, TextAreaInput } from '../../components/FormField';
import { formatDate } from '../../utils/helpers';
import { useToast } from '../../context/ToastContext';
import {
    ListTodo, Plus, Save, Loader2, Check, Trash2, Bell, BellRing, CalendarClock,
    RotateCcw, Pencil,
} from 'lucide-react';

const emptyForm = () => ({ title: '', details: '', due_date: '' });

/**
 * A to-do is a dated reminder: it starts ringing the bell three days before
 * the date, rings again every day, and the date itself is the final alert.
 */
const countdown = (todo) => {
    if (todo.is_done) return 'Done';
    if (todo.days_left < 0) return `Overdue by ${Math.abs(todo.days_left)} day${Math.abs(todo.days_left) === 1 ? '' : 's'}`;
    if (todo.days_left === 0) return 'Due today';
    if (todo.days_left === 1) return 'Due tomorrow';
    return `Due in ${todo.days_left} days`;
};

const TodoList = ({ embedded = false, onChange }) => {
    const { toast } = useToast();
    const [todos, setTodos] = useState([]);
    const [loading, setLoading] = useState(true);
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [form, setForm] = useState(emptyForm());
    const [saving, setSaving] = useState(false);
    const [formError, setFormError] = useState('');
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [showDone, setShowDone] = useState(false);

    const load = useCallback(async () => {
        try {
            const res = await api.get('/todos', { params: { status: showDone ? 'done' : 'open' } });
            setTodos(Array.isArray(res.data?.data) ? res.data.data : []);
        } catch {
            toast({ title: 'Error', description: 'Failed to load to-dos', type: 'error' });
        } finally {
            setLoading(false);
        }
    }, [showDone, toast]);

    useEffect(() => { load(); }, [load]);

    const openAdd = () => { setEditing(null); setForm(emptyForm()); setFormError(''); setShowModal(true); };

    const openEdit = (todo) => {
        setEditing(todo);
        setForm({ title: todo.title || '', details: todo.details || '', due_date: todo.due_date || '' });
        setFormError('');
        setShowModal(true);
    };

    const handleSave = async () => {
        if (!form.title.trim()) return setFormError('Give the to-do a title.');
        if (!form.due_date) return setFormError('Pick the date this should remind you about.');

        setSaving(true);
        setFormError('');
        try {
            if (editing) await api.put(`/todos/${editing.id}`, form);
            else await api.post('/todos', form);
            toast({
                title: 'Saved',
                description: editing ? 'Reminder updated' : 'Reminder set — the bell starts three days before the date.',
                type: 'success',
            });
            setShowModal(false);
            load();
            onChange?.();
        } catch (err) {
            setFormError(Object.values(err.response?.data?.errors || {})[0]?.[0] || err.response?.data?.message || 'Failed to save the to-do.');
        }
        setSaving(false);
    };

    const toggle = async (todo) => {
        try {
            await api.post(`/todos/${todo.id}/toggle`);
            toast({ title: todo.is_done ? 'Reopened' : 'Completed', description: todo.title, type: 'success' });
            load();
            onChange?.();
        } catch {
            toast({ title: 'Error', description: 'Could not update the to-do', type: 'error' });
        }
    };

    const remove = async () => {
        try {
            await api.delete(`/todos/${deleteTarget.id}`);
            toast({ title: 'Deleted', description: 'Reminder removed', type: 'success' });
            setDeleteTarget(null);
            load();
            onChange?.();
        } catch {
            toast({ title: 'Error', description: 'Could not delete the to-do', type: 'error' });
        }
    };

    const list = (
        <div className="space-y-2">
            {loading && (
                <div className="py-10 flex justify-center"><Loader2 className="w-5 h-5 animate-spin text-zinc-400" /></div>
            )}

            {!loading && todos.length === 0 && (
                <div className="py-10 text-center text-sm text-muted-foreground">
                    {showDone ? 'Nothing completed yet.' : 'No open to-dos. Add the next thing you must not forget.'}
                </div>
            )}

            {todos.map((todo) => {
                const ringing = todo.is_due_soon;
                return (
                    <div
                        key={todo.id}
                        className={`flex items-start gap-3 rounded-xl border p-3 transition-colors ${
                            ringing && !todo.is_done
                                ? 'border-amber-300 bg-amber-50/60'
                                : 'border-border bg-white'
                        }`}
                    >
                        <button
                            onClick={() => toggle(todo)}
                            title={todo.is_done ? 'Reopen' : 'Mark as done'}
                            className={`mt-0.5 w-6 h-6 shrink-0 rounded-full border-2 flex items-center justify-center transition-colors ${
                                todo.is_done
                                    ? 'bg-emerald-500 border-emerald-500 text-white'
                                    : 'border-zinc-300 text-transparent hover:border-emerald-400'
                            }`}
                        >
                            <Check className="w-3.5 h-3.5" />
                        </button>

                        <div className="min-w-0 flex-1">
                            <div className="flex items-center gap-2">
                                <p className={`text-sm font-medium truncate ${todo.is_done ? 'line-through text-zinc-400' : 'text-zinc-900'}`}>
                                    {todo.title}
                                </p>
                                {ringing && !todo.is_done && (
                                    <span className="shrink-0 px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-700 text-[10px] font-bold uppercase tracking-wide">
                                        {todo.days_left === 0 ? 'Final alert' : 'Reminding'}
                                    </span>
                                )}
                            </div>
                            {todo.details && <p className="text-xs text-zinc-500 mt-0.5 line-clamp-2">{todo.details}</p>}
                            <p className={`text-[11px] mt-1 flex items-center gap-1.5 ${
                                todo.is_overdue ? 'text-red-600 font-medium' : 'text-zinc-500'
                            }`}>
                                <CalendarClock className="w-3 h-3" />
                                {formatDate(todo.due_date)} · {countdown(todo)}
                            </p>
                        </div>

                        <div className="flex items-center gap-1">
                            <button onClick={() => openEdit(todo)} title="Edit reminder" className="p-1.5 rounded-lg text-zinc-500 hover:bg-zinc-100">
                                <Pencil className="w-4 h-4" />
                            </button>
                            <button onClick={() => setDeleteTarget(todo)} title="Delete" className="p-1.5 rounded-lg text-zinc-400 hover:bg-red-50 hover:text-red-500">
                                <Trash2 className="w-4 h-4" />
                            </button>
                        </div>
                    </div>
                );
            })}
        </div>
    );

    const controls = (
        <div className="flex items-center gap-2">
            <div className="flex rounded-lg border border-border overflow-hidden text-xs">
                <button
                    onClick={() => setShowDone(false)}
                    className={`px-3 py-1.5 font-medium ${showDone ? 'bg-white text-zinc-600' : 'bg-primary text-white'}`}
                >
                    Open
                </button>
                <button
                    onClick={() => setShowDone(true)}
                    className={`px-3 py-1.5 font-medium ${showDone ? 'bg-primary text-white' : 'bg-white text-zinc-600'}`}
                >
                    Done
                </button>
            </div>
            <button onClick={openAdd} className="btn-primary text-sm py-2 px-3 flex items-center gap-1.5">
                <Plus className="w-4 h-4" /> Add
            </button>
        </div>
    );

    const modal = (
        <>
            <Modal
                open={showModal}
                onClose={() => setShowModal(false)}
                title={editing ? 'Edit reminder' : 'New to-do'}
                subtitle="The bell rings three days before the date, every day until it is done."
                icon={BellRing}
                size="sm"
                footer={
                    <>
                        <button onClick={() => setShowModal(false)} className="btn-secondary text-sm py-2 px-4">Cancel</button>
                        <button onClick={handleSave} disabled={saving} className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50">
                            {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                            {saving ? 'Saving...' : 'Save'}
                        </button>
                    </>
                }
            >
                <div className="space-y-3 text-sm">
                    {formError && <p className="text-sm text-red-600">{formError}</p>}
                    <Field label="What is it about?" required>
                        <TextInput
                            value={form.title}
                            onChange={(e) => setForm((f) => ({ ...f, title: e.target.value }))}
                            placeholder="e.g. Restock Heineken 60cl"
                        />
                    </Field>
                    <Field label="Date">
                        <TextInput
                            type="date"
                            value={form.due_date}
                            onChange={(e) => setForm((f) => ({ ...f, due_date: e.target.value }))}
                        />
                    </Field>
                    <Field label="Details" hint="Optional">
                        <TextAreaInput
                            value={form.details}
                            onChange={(e) => setForm((f) => ({ ...f, details: e.target.value }))}
                            rows={3}
                            placeholder="Anything you want to remember about this"
                        />
                    </Field>
                </div>
            </Modal>

            <ConfirmDialog
                isOpen={!!deleteTarget}
                onClose={() => setDeleteTarget(null)}
                onConfirm={remove}
                title="Delete this reminder?"
                message={deleteTarget ? `"${deleteTarget.title}" and its reminder will be removed.` : ''}
            />
        </>
    );

    if (embedded) {
        return (
            <>
                {controls}
                <div className="mt-3">{list}</div>
                {modal}
            </>
        );
    }

    return (
        <div className="space-y-6">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight flex items-center gap-2">
                        <ListTodo className="w-6 h-6 text-primary" /> To-dos &amp; Reminders
                    </h1>
                    <p className="text-gray-500 text-sm mt-0.5">
                        The bell starts ringing three days before each date and keeps ringing every day. The date itself is the final alert.
                    </p>
                </div>
                {controls}
            </div>

            <div className="card p-4">{list}</div>
            {modal}
        </div>
    );
};

export default TodoList;
