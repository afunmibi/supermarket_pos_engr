import React, { useEffect, useRef } from 'react';
import { X } from 'lucide-react';

/**
 * The shared dialog for every create/edit form.
 *
 * It is deliberately compact: each size caps the width, the panel never grows
 * beyond 85% of the viewport (92% on phones, where it slides up as a sheet) and
 * only the body scrolls, so the title and the Save button stay in reach. The
 * first control is focused on open, Escape and the backdrop close it, and the
 * page behind stops scrolling so the form never drifts.
 */
const SIZES = {
    sm: 'sm:max-w-[26rem]', // 416px — one or two fields
    md: 'sm:max-w-[34rem]', // 544px — the everyday form
    lg: 'sm:max-w-[46rem]', // 736px — forms with several groups
    xl: 'sm:max-w-[60rem]', // 960px — wide forms with several columns
};

const Modal = ({ open, title, subtitle, onClose, footer, children, size = 'md', icon: Icon }) => {
    const panelRef = useRef(null);

    useEffect(() => {
        if (!open) return;

        const onKey = (event) => {
            if (event.key === 'Escape') onClose?.();
        };

        window.addEventListener('keydown', onKey);

        // Keep the page behind the dialog still while it is open.
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        // Put the caret in the first control, unless the form opens focused.
        const focusTimer = window.setTimeout(() => {
            if (!panelRef.current?.contains(document.activeElement)) {
                panelRef.current
                    ?.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])')
                    ?.focus({ preventScroll: true });
            }
        }, 80);

        return () => {
            window.removeEventListener('keydown', onKey);
            document.body.style.overflow = previousOverflow;
            window.clearTimeout(focusTimer);
        };
    }, [open, onClose]);

    if (!open) return null;

    return (
        <div
            className="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4"
            role="dialog"
            aria-modal="true"
            aria-label={title}
        >
            <div className="modal-overlay absolute inset-0 bg-zinc-900/50 backdrop-blur-sm" onClick={onClose} />

            <div
                ref={panelRef}
                className={`modal-panel relative bg-white w-full ${SIZES[size] || SIZES.md}
                    rounded-t-2xl sm:rounded-2xl shadow-2xl shadow-zinc-900/25
                    max-h-[92vh] sm:max-h-[92vh] flex flex-col overflow-hidden`}
            >
                <div className="flex items-center gap-3 px-4 sm:px-5 py-3 border-b border-border bg-white shrink-0">
                    {Icon && (
                        <span className="w-9 h-9 shrink-0 rounded-xl bg-primary-soft flex items-center justify-center text-primary">
                            <Icon className="w-[18px] h-[18px]" />
                        </span>
                    )}
                    <div className="min-w-0 flex-1">
                        <h3 className="text-[15px] font-semibold text-zinc-900 leading-tight truncate">{title}</h3>
                        {subtitle && <p className="text-[11px] text-muted-foreground mt-0.5 truncate">{subtitle}</p>}
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Close"
                        className="shrink-0 p-1.5 rounded-lg text-zinc-400 hover:text-zinc-700 hover:bg-zinc-100 transition-colors"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                <div className="flex-1 overflow-y-auto overscroll-contain px-4 sm:px-5 py-3.5">{children}</div>

                {footer && (
                    <div className="shrink-0 flex flex-col-reverse sm:flex-row sm:justify-end gap-2 px-4 sm:px-5 py-3 border-t border-border bg-zinc-50/80 [&>*]:w-full sm:[&>*]:w-auto">
                        {footer}
                    </div>
                )}
            </div>
        </div>
    );
};

export default Modal;
