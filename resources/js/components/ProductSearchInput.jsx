import React, { useState, useRef, useCallback, useEffect, useMemo } from 'react';
import { Search, X } from 'lucide-react';
import { clsx } from '../utils/helpers';

const labelFor = (product) => `${product.name}${product.sku ? ` (${product.sku})` : ''}`;

/**
 * A combobox for picking one product.
 *
 * The caller keeps the selected product id in `value`; while the user types, the
 * typed text stays inside this control so a half-typed name never looks like a
 * selection. Matching runs on name, SKU and barcode, and the list narrows with
 * every keystroke, so a long catalogue can be reached by typing rather than
 * scrolling.
 */
export default function ProductSearchInput({
  value = '',
  options = [],
  placeholder = 'Search products...',
  autoFocus = false,
  className = '',
  disabled = false,
  onValueChange,
  onProductSelect,
  id,
  name,
  style,
  ...rest
}) {
  const inputRef = useRef(null);
  const [query, setQuery] = useState(null);
  const [open, setOpen] = useState(false);
  const [highlighted, setHighlighted] = useState(0);
  const optionRefs = useRef({});

  const selected = useMemo(
    () => (value ? options.find((p) => String(p.id) === String(value)) || null : null),
    [options, value]
  );

  const editing = query !== null;
  const inputDisplay = editing ? query : (selected ? labelFor(selected) : '');

  const filteredOptions = useMemo(() => {
    const term = (query || '').trim().toLowerCase();

    if (!term) return options.slice(0, 50);

    return options
      .filter((product) => (
        (product.name || '').toLowerCase().includes(term)
        || (product.sku || '').toLowerCase().includes(term)
        || (product.barcode || '').includes(term)
      ))
      .slice(0, 50);
  }, [options, query]);

  useEffect(() => {
    setHighlighted(0);
  }, [query]);

  // A cleared selection (the caller set the value back to empty) also clears
  // whatever was typed, so the field never shows a ghost product.
  useEffect(() => {
    if (!value) setQuery(null);
  }, [value]);

  useEffect(() => {
    if (!open) return;
    const product = filteredOptions[highlighted];
    if (product) optionRefs.current[String(product.id)]?.scrollIntoView({ block: 'nearest' });
  }, [open, highlighted, filteredOptions]);

  const useProduct = useCallback((product) => {
    if (!product) {
      setQuery(null);
      setOpen(false);
      onValueChange?.('');
      onProductSelect?.(null);
      inputRef.current?.focus();
      return;
    }

    setQuery(null);
    setOpen(false);
    onValueChange?.(String(product.id));
    onProductSelect?.(product);
    inputRef.current?.focus();
  }, [onValueChange, onProductSelect]);

  const handleChange = useCallback((event) => {
    const raw = event.target.value;
    setQuery(raw);
    onValueChange?.(raw);
    setOpen(true);
  }, [onValueChange]);

  const handleKeyDown = useCallback((event) => {
    if (event.key === 'Escape') {
      setOpen(false);
      return;
    }

    if (!open) {
      if (event.key === 'ArrowDown') {
        event.preventDefault();
        setOpen(true);
      }
      return;
    }

    if (event.key === 'ArrowDown') {
      event.preventDefault();
      setHighlighted((current) => Math.min(current + 1, filteredOptions.length - 1));
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      setHighlighted((current) => Math.max(current - 1, 0));
    } else if (event.key === 'Enter') {
      event.preventDefault();
      const product = filteredOptions[highlighted];
      if (product) useProduct(product);
    }
  }, [open, filteredOptions, highlighted, useProduct]);

  const listboxId = `product-listbox-${id || 'input'}`;
  const activeOption = open ? filteredOptions[highlighted] : null;

  return (
    <div className={clsx('relative', className)} style={style}>
      <div className="relative">
        <Search
          className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-muted-foreground pointer-events-none"
          aria-hidden="true"
        />
        <input
          ref={inputRef}
          type="text"
          role="combobox"
          aria-expanded={open}
          aria-haspopup="listbox"
          aria-controls={listboxId}
          aria-autocomplete="list"
          aria-activedescendant={activeOption ? `product-option-${activeOption.id}` : undefined}
          value={inputDisplay}
          onChange={handleChange}
          onFocus={() => setOpen(true)}
          onKeyDown={handleKeyDown}
          placeholder={placeholder}
          disabled={disabled}
          autoComplete="off"
          autoFocus={autoFocus}
          className="input pl-9 pr-9"
          id={id}
          name={name}
          {...rest}
        />
        {selected && !editing && (
          <button
            type="button"
            onClick={() => useProduct(null)}
            className="absolute right-3 top-1/2 -translate-y-1/2 p-0.5 rounded text-muted-foreground hover:text-foreground hover:bg-muted transition-colors"
            aria-label="Clear selection"
            tabIndex={-1}
          >
            <X className="w-4 h-4" />
          </button>
        )}
      </div>

      {open && filteredOptions.length > 0 && (
        <ul
          id={listboxId}
          role="listbox"
          aria-label="Products"
          className="absolute left-0 right-0 top-full mt-1 rounded-xl border border-border bg-white dark:bg-gray-800 shadow-lg overflow-y-auto z-50 max-h-72"
        >
          {filteredOptions.map((product, index) => {
            const isSelected = String(product.id) === String(value);

            return (
              <li
                key={product.id}
                id={`product-option-${product.id}`}
                role="option"
                aria-selected={isSelected}
                ref={(element) => {
                  if (element) optionRefs.current[String(product.id)] = element;
                }}
                onMouseDown={(event) => event.preventDefault()}
                onMouseEnter={() => setHighlighted(index)}
                onClick={() => useProduct(product)}
                className={clsx(
                  'flex items-center justify-between gap-2 px-3 py-2 cursor-pointer transition-colors',
                  index === highlighted ? 'bg-primary text-white' : 'hover:bg-muted'
                )}
              >
                <span className="font-medium truncate">{product.name}</span>
                <div className="flex items-center gap-2 shrink-0">
                  {product.sku && (
                    <span className={clsx('text-[11px] font-mono', index === highlighted ? 'text-white/80' : 'text-muted-foreground')}>
                      {product.sku}
                    </span>
                  )}
                  {product.current_stock !== undefined && (
                    <span className={clsx('text-[11px] font-mono', index === highlighted ? 'text-white/80' : 'text-muted-foreground')}>
                      {product.current_stock} in stock
                    </span>
                  )}
                </div>
              </li>
            );
          })}
        </ul>
      )}

      {open && filteredOptions.length === 0 && (
        <ul
          id={listboxId}
          role="listbox"
          aria-label="Products"
          className="absolute left-0 right-0 top-full mt-1 rounded-xl border border-border bg-white dark:bg-gray-800 shadow-lg overflow-y-auto z-50 max-h-72"
        >
          <li className="px-3 py-4 text-sm text-muted-foreground text-center">
            {options.length === 0 ? 'No products at this branch yet.' : `No products match "${query || ''}"`}
          </li>
        </ul>
      )}
    </div>
  );
}
