import React, { useId } from 'react';
import { Plus, Trash2, PackagePlus, CheckCircle2 } from 'lucide-react';
import { Field, NumberInput, MoneyInput, TextInput } from './FormField';

/**
 * The line editor shared by "New Purchase" and "Add items to a purchase".
 *
 * Stock arrives under names the catalogue may not know yet, so the product
 * cell is a text field with the catalogue as suggestions rather than a closed
 * dropdown: typing a name that is not in the list adds the product to the
 * branch catalogue when the purchase is saved.
 */

export const emptyPurchaseItem = () => ({
    product_id: '',
    product_name: '',
    quantity: 1,
    cost_price: '',
    selling_price: '',
});

export const matchProduct = (products, name) => {
    const target = (name || '').trim().toLowerCase();

    if (!target) {
        return null;
    }

    return products.find((product) => (product.name || '').trim().toLowerCase() === target) || null;
};

export const toPurchasePayload = (items) => items
    .filter((item) => (item.product_name || '').trim() && parseInt(item.quantity, 10) > 0)
    .map((item) => ({
        product_id: item.product_id || null,
        product_name: (item.product_name || '').trim() || null,
        quantity: parseInt(item.quantity, 10),
        cost_price: parseFloat(item.cost_price) || 0,
        selling_price: item.selling_price === '' ? null : parseFloat(item.selling_price),
    }));

const ProductNameInput = ({ id, products, value, onChange, disabled, placeholder }) => {
    const generatedId = useId();
    const listId = `${generatedId}-products`;

    return (
        <>
            <TextInput
                id={id}
                list={listId}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                disabled={disabled}
                placeholder={placeholder}
                autoComplete="off"
                spellCheck={false}
            />
            <datalist id={listId}>
                {products.map((product) => (
                    <option key={product.id} value={product.name} />
                ))}
            </datalist>
        </>
    );
};

const PurchaseItemRows = ({ items, products, onChange, currencySymbol = '₦', disabled = false }) => {
    const update = (index, patch) => {
        onChange(items.map((item, i) => (i === index ? { ...item, ...patch } : item)));
    };

    const setProductName = (index, name) => {
        const product = matchProduct(products, name);
        const current = items[index];

        update(index, {
            product_name: name,
            product_id: product?.id ?? '',
            // A known product brings its cost with it, so the price is only
            // typed for items the catalogue has never seen.
            cost_price: product && (current.cost_price === '' || current.cost_price == null)
                ? (product.cost_price ?? '')
                : current.cost_price,
        });
    };

    const addItem = () => onChange([...items, emptyPurchaseItem()]);

    const removeItem = (index) => onChange(
        items.length === 1 ? [emptyPurchaseItem()] : items.filter((_, i) => i !== index),
    );

    return (
        <div className="space-y-3">
            {items.map((item, index) => {
                const product = matchProduct(products, item.product_name);
                const isNew = Boolean(item.product_name.trim()) && !product;
                const lineTotal = (parseFloat(item.cost_price) || 0) * (parseInt(item.quantity, 10) || 0);

                return (
                    <div key={index} className="rounded-xl border border-border p-3.5 space-y-3 bg-muted/20">
                        <div className="grid grid-cols-1 sm:grid-cols-[1fr_110px_130px_auto] gap-3 items-end">
                            <Field label={index === 0 ? 'Product' : `Product ${index + 1}`}>
                                <ProductNameInput
                                    products={products}
                                    value={item.product_name}
                                    onChange={(name) => setProductName(index, name)}
                                    disabled={disabled}
                                    placeholder="Type a product name or pick one"
                                />
                            </Field>
                            <Field label="Quantity">
                                <NumberInput
                                    min="1"
                                    value={item.quantity}
                                    onChange={(event) => update(index, { quantity: event.target.value })}
                                    disabled={disabled}
                                />
                            </Field>
                            <Field label="Unit cost">
                                <MoneyInput
                                    value={item.cost_price}
                                    onChange={(event) => update(index, { cost_price: event.target.value })}
                                    symbol={currencySymbol}
                                    placeholder="0.00"
                                    disabled={disabled}
                                />
                            </Field>
                            <div className="flex items-end justify-end sm:pb-1">
                                <button
                                    type="button"
                                    onClick={() => removeItem(index)}
                                    title="Remove this item"
                                    disabled={disabled}
                                    className="p-2 text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 rounded-lg transition-colors disabled:opacity-30"
                                >
                                    <Trash2 className="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        {isNew && (
                            <div className="grid grid-cols-1 sm:grid-cols-[1fr_1fr] gap-3 items-end">
                                <Field
                                    label="Selling price"
                                    hint="This product is not in the catalogue yet — it is added for this branch when you save."
                                >
                                    <MoneyInput
                                        value={item.selling_price}
                                        onChange={(event) => update(index, { selling_price: event.target.value })}
                                        symbol={currencySymbol}
                                        placeholder={item.cost_price || '0.00'}
                                        disabled={disabled}
                                    />
                                </Field>
                                <p className="flex items-center gap-1.5 text-xs text-emerald-700 dark:text-emerald-400 pb-2">
                                    <PackagePlus className="w-4 h-4 shrink-0" />
                                    New product: “{(item.product_name || '').trim()}”
                                </p>
                            </div>
                        )}

                        <div className="flex items-center justify-between gap-3 text-sm">
                            <p className="text-xs text-muted-foreground truncate">
                                {product ? (
                                    <span className="flex items-center gap-1.5">
                                        <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                                        In stock now: {product.current_stock} {product.unit || 'pcs'}
                                    </span>
                                ) : isNew ? (
                                    'Will be created with the opening stock from this purchase'
                                ) : (
                                    'Type the product name, or pick one from the list'
                                )}
                            </p>
                            <p className="font-semibold text-gray-900 dark:text-white shrink-0">
                                {currencySymbol}{lineTotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                            </p>
                        </div>
                    </div>
                );
            })}

            <button
                type="button"
                onClick={addItem}
                disabled={disabled}
                className="btn-secondary text-sm flex items-center gap-1.5 disabled:opacity-40"
            >
                <Plus className="w-4 h-4" /> Add item
            </button>
        </div>
    );
};

export default PurchaseItemRows;
