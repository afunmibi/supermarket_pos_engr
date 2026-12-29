import React, { useEffect, useMemo, useState } from 'react';
import { Loader2, Plus, Trash2 } from 'lucide-react';
import api from '../../services/api';
import Modal from '../../components/Modal';
import { extractRows } from '../../components/DataTable';
import ProductSearchInput from '../../components/ProductSearchInput';
import {
    Field,
    FormError,
    FormGrid,
    FormSection,
    NumberInput,
    SelectInput,
    TextAreaInput,
} from '../../components/FormField';
import { useAuth } from '../../context/AuthContext';
import { useSettings } from '../../context/SettingsContext';
import { useToast } from '../../context/ToastContext';
import { formatCurrency } from '../../utils/helpers';

const emptyDraft = () => ({ product_id: '', quantity: '' });

/**
 * Raise a stock transfer from one outlet to another.
 *
 * A transfer usually carries several products, so each one is picked from the
 * catalogue with its quantity and added to a list; the list is what leaves the
 * sending branch. Stock is reserved on send, and the receiving branch settles
 * the delivery later, so no product is ever counted twice.
 */
const AddStockTransferModal = ({ open, onClose, onSuccess }) => {
    const { user } = useAuth();
    const { currencySymbol } = useSettings();
    const { toast } = useToast();

    const [branches, setBranches] = useState([]);
    const [products, setProducts] = useState([]);
    const [sendingBranch, setSendingBranch] = useState('');
    const [receivingBranch, setReceivingBranch] = useState('');
    const [draft, setDraft] = useState(emptyDraft());
    const [lines, setLines] = useState([]);
    const [notes, setNotes] = useState('');
    const [loadingProducts, setLoadingProducts] = useState(false);
    const [saving, setSaving] = useState(false);
    const [formError, setFormError] = useState('');
    const [branchError, setBranchError] = useState('');

    const cur = (value) => formatCurrency(value, currencySymbol);

    useEffect(() => {
        if (!open) return;

        setSendingBranch(user?.branch_id ? String(user.branch_id) : '');
        setReceivingBranch('');
        setDraft(emptyDraft());
        setLines([]);
        setNotes('');
        setProducts([]);
        setFormError('');
        setBranchError('');

        api.get('/branches/options')
            .then((res) => setBranches(extractRows(res.data?.data)))
            .catch((err) => {
                setBranches([]);
                setBranchError(
                    err.response?.status === 403
                        ? 'Your role cannot raise stock transfers, so an administrator has to send this one.'
                        : 'The branch list could not be loaded.'
                );
            });
    }, [open, user?.branch_id]);

    useEffect(() => {
        if (!open || !sendingBranch) {
            setProducts([]);
            return;
        }

        setLoadingProducts(true);
        api.get('/products', { params: { branch_id: sendingBranch, per_page: 200 } })
            .then((res) => setProducts(extractRows(res.data?.data)))
            .catch(() => setProducts([]))
            .finally(() => setLoadingProducts(false));
    }, [open, sendingBranch]);

    const productsById = useMemo(
        () => new Map(products.map((product) => [String(product.id), product])),
        [products]
    );

    const total = lines.reduce((sum, line) => {
        const product = productsById.get(String(line.product_id));
        return product ? sum + Number(line.quantity || 0) * Number(product.cost_price || 0) : sum;
    }, 0);

    const changeRoute = (branchId) => {
        setSendingBranch(branchId);
        setReceivingBranch('');
        setDraft(emptyDraft());
        setLines([]);
        setFormError('');
    };

    const addItem = () => {
        const product = productsById.get(String(draft.product_id));
        const quantity = Number(draft.quantity);

        if (!product) {
            setFormError('Search for a product and pick it from the list.');
            return;
        }

        if (!quantity || quantity < 1) {
            setFormError('Enter how many of that product are being sent.');
            return;
        }

        const existing = lines.find((line) => String(line.product_id) === String(product.id));
        const wouldSend = (existing ? Number(existing.quantity) : 0) + quantity;
        const available = Number(product.current_stock || 0);

        if (wouldSend > available) {
            setFormError(`Only ${available} of ${product.name} left at the sending branch.`);
            return;
        }

        setLines((current) => (
            existing
                ? current.map((line) => (
                    String(line.product_id) === String(product.id) ? { ...line, quantity: wouldSend } : line
                ))
                : [...current, { product_id: String(product.id), quantity }]
        ));

        setDraft(emptyDraft());
        setFormError('');
    };

    const updateQuantity = (productId, value) => {
        setLines((current) => current.map((line) => {
            if (String(line.product_id) !== String(productId)) return line;

            const product = productsById.get(String(productId));
            const available = Number(product?.current_stock || 0);
            const quantity = Math.min(Math.max(Number(value) || 0, 0), available);

            return { ...line, quantity };
        }));
    };

    const removeItem = (productId) => {
        setLines((current) => current.filter((line) => String(line.product_id) !== String(productId)));
    };

    const save = async () => {
        if (!sendingBranch || !receivingBranch) {
            setFormError('Choose the branch sending the stock and the branch receiving it.');
            return;
        }

        if (sendingBranch === receivingBranch) {
            setFormError('The sending and receiving branch must be different.');
            return;
        }

        if (!lines.length) {
            setFormError('Add at least one product to the list before sending.');
            return;
        }

        const items = lines
            .map((line) => {
                const product = productsById.get(String(line.product_id));
                const quantity = Number(line.quantity);

                if (!product || quantity < 1) return null;

                return {
                    product_id: product.id,
                    sku: product.sku,
                    quantity,
                    cost_price: Number(product.cost_price || 0),
                    selling_price: Number(product.selling_price || 0),
                    unit: product.unit || 'pcs',
                };
            })
            .filter(Boolean);

        if (!items.length) {
            setFormError('Add at least one product with a quantity.');
            return;
        }

        setSaving(true);
        setFormError('');

        try {
            await api.post('/stock-transfers', {
                sending_branch_id: Number(sendingBranch),
                receiving_branch_id: Number(receivingBranch),
                notes: notes || null,
                items,
            });

            toast({ title: 'Transfer sent', description: 'The receiving branch will confirm the delivery.', type: 'success' });
            onSuccess();
        } catch (err) {
            const errors = err.response?.data?.errors || {};
            setFormError(
                Object.values(errors)?.[0]?.[0]
                || err.response?.data?.message
                || 'The transfer could not be created.'
            );
        } finally {
            setSaving(false);
        }
    };

    return (
        <Modal
            open={open}
            onClose={onClose}
            title="New Stock Transfer"
            subtitle="Reserve stock at the sending branch and send it to another outlet"
            size="lg"
            footer={
                <>
                    <button type="button" onClick={onClose} className="btn-secondary text-sm py-2 px-4">Cancel</button>
                    <button
                        type="button"
                        onClick={save}
                        disabled={saving || loadingProducts || Boolean(branchError)}
                        className="btn-primary text-sm py-2 px-5 flex items-center gap-2 disabled:opacity-50"
                    >
                        {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Plus className="w-4 h-4" />}
                        {saving ? 'Sending...' : 'Send transfer'}
                    </button>
                </>
            }
        >
            <div className="space-y-5">
                <FormError>{branchError || formError}</FormError>

                <FormSection title="Route" description="Stock leaves the sending branch immediately.">
                    <FormGrid>
                        <Field label="From branch" required>
                            <SelectInput
                                value={sendingBranch}
                                onChange={(event) => changeRoute(event.target.value)}
                            >
                                <option value="">Select branch...</option>
                                {branches.map((branch) => (
                                    <option key={branch.id} value={branch.id}>
                                        {branch.name}{branch.is_default ? ' (Head office)' : ''}
                                    </option>
                                ))}
                            </SelectInput>
                        </Field>

                        <Field label="To branch" required>
                            <SelectInput
                                value={receivingBranch}
                                onChange={(event) => setReceivingBranch(event.target.value)}
                                disabled={!sendingBranch}
                            >
                                <option value="">Select branch...</option>
                                {branches
                                    .filter((branch) => String(branch.id) !== String(sendingBranch))
                                    .map((branch) => (
                                        <option key={branch.id} value={branch.id}>
                                            {branch.name}{branch.is_default ? ' (Head office)' : ''}
                                        </option>
                                    ))}
                            </SelectInput>
                        </Field>
                    </FormGrid>
                </FormSection>

                <FormSection
                    title="Items to send"
                    description="Pick a product, say how many, and add it to the list. Repeat for as many products as the delivery carries."
                >
                    <div className="grid grid-cols-1 sm:grid-cols-[1fr_7rem_auto] gap-2 items-start">
                        <ProductSearchInput
                            value={draft.product_id}
                            options={products}
                            placeholder="Type a product name, SKU or barcode..."
                            disabled={!sendingBranch || loadingProducts}
                            onValueChange={(next) => {
                                if (!next) setDraft((current) => ({ ...current, product_id: '' }));
                            }}
                            onProductSelect={(product) => {
                                setDraft((current) => ({
                                    ...current,
                                    product_id: product ? String(product.id) : '',
                                }));
                            }}
                        />

                        <NumberInput
                            value={draft.quantity}
                            onChange={(event) => setDraft((current) => ({ ...current, quantity: event.target.value }))}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    addItem();
                                }
                            }}
                            min="1"
                            max={productsById.get(String(draft.product_id))?.current_stock || undefined}
                            placeholder="Qty"
                            disabled={!draft.product_id}
                        />

                        <button
                            type="button"
                            onClick={addItem}
                            disabled={!draft.product_id || !draft.quantity || loadingProducts}
                            className="btn-secondary text-sm py-2 px-4 flex items-center gap-2 disabled:opacity-50"
                        >
                            <Plus className="w-4 h-4" /> Add item
                        </button>
                    </div>

                    {loadingProducts && (
                        <p className="mt-2 flex items-center gap-2 text-xs text-muted-foreground">
                            <Loader2 className="w-3.5 h-3.5 animate-spin" /> Loading the sending branch's catalogue...
                        </p>
                    )}

                    <div className="mt-4 overflow-x-auto rounded-xl border border-border">
                        <table className="min-w-full divide-y divide-border">
                            <thead className="bg-zinc-50/80">
                                <tr>
                                    <th className="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Product</th>
                                    <th className="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Qty</th>
                                    <th className="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Cost</th>
                                    <th className="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Total</th>
                                    <th className="px-3 py-2" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border bg-white">
                                {lines.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="px-3 py-6 text-center text-muted-foreground">
                                            Nothing added yet — pick a product above and press Add item.
                                        </td>
                                    </tr>
                                )}
                                {lines.map((line) => {
                                    const product = productsById.get(String(line.product_id));
                                    const cost = Number(product?.cost_price || 0);
                                    const available = Number(product?.current_stock || 0);

                                    return (
                                        <tr key={line.product_id}>
                                            <td className="px-3 py-2">
                                                <p className="font-medium text-zinc-900">{product?.name || 'Unknown product'}</p>
                                                <p className="text-xs text-muted-foreground">
                                                    {product?.sku || 'No SKU'} · {available} available
                                                </p>
                                            </td>
                                            <td className="px-3 py-2 text-right">
                                                <input
                                                    type="number"
                                                    min="1"
                                                    max={available}
                                                    value={line.quantity}
                                                    onChange={(event) => updateQuantity(line.product_id, event.target.value)}
                                                    className="input w-20 text-right"
                                                    aria-label={`Quantity of ${product?.name || 'product'}`}
                                                />
                                            </td>
                                            <td className="px-3 py-2 text-right">{cur(cost)}</td>
                                            <td className="px-3 py-2 text-right font-medium">{cur(Number(line.quantity) * cost)}</td>
                                            <td className="px-3 py-2 text-right">
                                                <button
                                                    type="button"
                                                    onClick={() => removeItem(line.product_id)}
                                                    className="p-1.5 rounded-lg text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30"
                                                    title="Remove this item"
                                                >
                                                    <Trash2 className="w-4 h-4" />
                                                </button>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    <div className="mt-2 flex items-center justify-between text-sm">
                        <p className="text-muted-foreground">
                            {lines.length} item{lines.length === 1 ? '' : 's'} on this delivery
                        </p>
                        <p className="text-muted-foreground">
                            Value at cost: <span className="font-semibold text-zinc-900">{cur(total)}</span>
                        </p>
                    </div>
                </FormSection>

                <Field label="Note for the receiver">
                    <TextAreaInput
                        value={notes}
                        onChange={(event) => setNotes(event.target.value)}
                        placeholder="Optional note kept with the delivery"
                    />
                </Field>
            </div>
        </Modal>
    );
};

export default AddStockTransferModal;
