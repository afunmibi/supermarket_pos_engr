import React, { useId } from 'react';
import { AlertCircle } from 'lucide-react';

/**
 * Shared form primitives.
 *
 * Every form in the app is built from these so that labels, hints, required
 * markers, validation errors and the currency unit all look and behave the
 * same way. Labels are bound to their control with htmlFor, so clicking a
 * label focuses the field, and a field in error is marked for assistive
 * technology as well as drawn with a red border.
 */

export const inputCls = "input";

const controlCls = (error, extra = '') => [
    inputCls,
    error ? 'border-red-400 focus:border-red-500 focus:ring-red-500/25' : '',
    extra,
].filter(Boolean).join(' ');

/**
 * Wrap a control in a labelled group with an optional hint and error.
 */
export const Field = ({ label, required, children, hint, error, htmlFor, className = '' }) => (
    <div className={className}>
        {label && (
            <label htmlFor={htmlFor} className="block text-[13px] font-medium text-zinc-700 dark:text-zinc-200 mb-1">
                {label}
                {required && <span className="text-red-500 ml-0.5" aria-hidden="true">*</span>}
            </label>
        )}
        {children}
        {error ? (
            <p className="flex items-center gap-1.5 text-[11px] text-red-600 dark:text-red-400 mt-1" role="alert">
                <AlertCircle className="w-3.5 h-3.5 shrink-0" />
                {error}
            </p>
        ) : (
            hint && <p className="text-[11px] text-muted-foreground mt-1">{hint}</p>
        )}
    </div>
);

/**
 * A group of related fields with a heading and an optional description.
 */
export const FormSection = ({ title, description, children, className = '' }) => (
    <section className={className}>
        {(title || description) && (
            <div className="mb-3">
                {title && <h3 className="text-sm font-semibold text-zinc-900 dark:text-white">{title}</h3>}
                {description && <p className="text-[11px] text-muted-foreground mt-0.5">{description}</p>}
            </div>
        )}
        {children}
    </section>
);

/**
 * A responsive grid of form fields. `cols` is the number of columns from the
 * medium breakpoint upwards.
 */
export const FormGrid = ({ cols = 2, gap = 'gap-3', children, className = '' }) => {
    const colsCls = { 1: 'grid-cols-1', 2: 'grid-cols-1 sm:grid-cols-2', 3: 'grid-cols-1 sm:grid-cols-3' }[cols] || 'grid-cols-1 sm:grid-cols-2';

    return <div className={`grid ${colsCls} ${gap} ${className}`}>{children}</div>;
};

export const TextInput = ({ error, className = '', ...props }) => (
    <input
        {...props}
        aria-invalid={error ? 'true' : undefined}
        className={controlCls(error, className)}
    />
);

export const NumberInput = ({ error, className = '', ...props }) => (
    <input
        type="number"
        inputMode="decimal"
        {...props}
        aria-invalid={error ? 'true' : undefined}
        className={controlCls(error, className)}
    />
);

export const SelectInput = ({ children, error, className = '', ...props }) => (
    <select
        {...props}
        aria-invalid={error ? 'true' : undefined}
        className={controlCls(error, `pr-9 ${className}`)}
        style={{
            backgroundImage: "url(\"data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%2364748b' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e\")",
            backgroundRepeat: 'no-repeat',
            backgroundPosition: 'right 0.7rem center',
            backgroundSize: '16px',
        }}
    >
        {children}
    </select>
);

export const TextAreaInput = ({ error, className = '', ...props }) => (
    <textarea
        {...props}
        aria-invalid={error ? 'true' : undefined}
        className={controlCls(error, `resize-y min-h-[80px] ${className}`)}
    />
);

/**
 * A number field that shows the currency unit inside the control, so the
 * person filling it always knows which currency they are typing.
 */
export const MoneyInput = ({ error, symbol = '₦', className = '', ...props }) => (
    <div className="relative">
        <span className="absolute left-3 top-1/2 -translate-y-1/2 text-sm text-muted-foreground pointer-events-none select-none">
            {symbol}
        </span>
        <input
            type="number"
            inputMode="decimal"
            step="0.01"
            min="0"
            {...props}
            aria-invalid={error ? 'true' : undefined}
            className={controlCls(error, `pl-8 ${className}`)}
        />
    </div>
);

/**
 * A switch. It is a real button with switch semantics so it can be operated
 * with the keyboard and announced correctly.
 */
export const Toggle = ({ checked, onChange, label, desc, disabled, id }) => (
    <button
        type="button"
        id={id}
        role="switch"
        aria-checked={!!checked}
        disabled={disabled}
        onClick={() => onChange(!checked)}
        className="flex items-start gap-3 text-left w-full group disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ring/40 focus-visible:ring-offset-2 rounded-lg"
    >
        <span className={`mt-0.5 w-11 h-6 rounded-full relative transition-colors shrink-0 ${checked ? 'bg-primary' : 'bg-zinc-300 dark:bg-zinc-700 group-hover:bg-zinc-400 dark:group-hover:bg-zinc-600'}`}>
            <span className={`absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all ${checked ? 'left-[26px]' : 'left-1'}`} />
        </span>
        <span>
            <span className="block text-sm font-medium text-zinc-800 dark:text-zinc-100">{label}</span>
            {desc && <span className="block text-xs text-muted-foreground mt-0.5">{desc}</span>}
        </span>
    </button>
);

/**
 * A form-level error, shown above the fields so a submission failure is
 * never silently swallowed.
 */
export const FormError = ({ children }) => {
    if (!children) return null;

    return (
        <div role="alert" className="flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 dark:bg-red-950/30 dark:border-red-900 px-3.5 py-2.5 text-sm text-red-700 dark:text-red-300">
            <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
            <span>{children}</span>
        </div>
    );
};

/**
 * The action row of a form. Submit is on the right, matching the order the
 * eye reads, and the primary action is always the last one.
 */
export const FormActions = ({ children, className = '' }) => (
    <div className={`flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-1 ${className}`}>
        {children}
    </div>
);

/**
 * A hidden-friendly wrapper that gives a field an id and links its label,
 * without every call site having to invent one.
 */
export const useFieldId = (explicit) => {
    const generated = useId();

    return explicit || generated;
};
