import React, { createContext, useContext, useState } from 'react';

const ToastContext = createContext();

export const ToastProvider = ({ children }) => {
    const [toasts, setToasts] = useState([]);

    const toast = (options) => {
        const id = Date.now() + Math.random();
        const defaultOptions = {
            id,
            title: options.title || 'Notification',
            description: options.description || '',
            type: options.type || 'info',
            action: options.action,
            autoDismiss: options.autoDismiss !== false,
            duration: options.duration || 5000,
        };

        setToasts((prev) => [...prev, defaultOptions]);

        if (defaultOptions.autoDismiss) {
            setTimeout(() => {
                setToasts((prev) => prev.filter((t) => t.id !== id));
            }, defaultOptions.duration);
        }

        return id;
    };

    const dismiss = (id) => {
        setToasts((prev) => prev.filter((t) => t.id !== id));
    };

    const dismissAll = () => setToasts([]);

    const value = { toasts, toast, dismiss, dismissAll };

    const tone = {
        success: 'border-emerald-500',
        error: 'border-red-500',
        warning: 'border-amber-500',
        info: 'border-blue-500',
    };

    return (
        <ToastContext.Provider value={value}>
            {children}
            <div className="pointer-events-none fixed right-4 top-4 z-[9999] flex w-[min(92vw,22rem)] flex-col gap-2">
                {toasts.map((item) => (
                    <div
                        key={item.id}
                        role={item.type === 'error' ? 'alert' : 'status'}
                        className={`pointer-events-auto rounded-lg border-l-4 bg-white px-4 py-3 text-gray-900 shadow-xl dark:bg-gray-800 dark:text-white ${tone[item.type] || tone.info}`}
                    >
                        <div className="flex items-start gap-3">
                            <div className="min-w-0 flex-1">
                                <p className="text-sm font-semibold">{item.title}</p>
                                {item.description && (
                                    <p className="mt-0.5 text-xs text-gray-600 dark:text-gray-300">{item.description}</p>
                                )}
                            </div>
                            <button
                                type="button"
                                onClick={() => dismiss(item.id)}
                                className="shrink-0 rounded px-1 text-lg leading-none text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
                                aria-label="Dismiss notification"
                            >
                                ×
                            </button>
                        </div>
                    </div>
                ))}
            </div>
        </ToastContext.Provider>
    );
};

export const useToast = () => useContext(ToastContext);