import React from 'react';
import { X } from 'lucide-react';

const ConfirmDialog = ({ isOpen, onClose, onConfirm, title, message, confirmText = 'Confirm', confirmColor = 'red' }) => {
    if (!isOpen) return null;

    const colorClasses = {
        red: 'bg-red-600 hover:bg-red-700 text-white',
        blue: 'bg-primary hover:bg-primary-dark text-white',
        green: 'bg-green-600 hover:bg-green-700 text-white',
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center">
            <div className="fixed inset-0 bg-zinc-900/50 backdrop-blur-sm" onClick={onClose} />
            <div className="relative bg-white rounded-2xl p-6 shadow-2xl shadow-zinc-900/20 max-w-md w-full mx-4 animate-in zoom-in-95 fade-in duration-200">
                <div className="flex items-center justify-between mb-3">
                    <h3 className="text-base font-semibold text-zinc-900">{title}</h3>
                    <button onClick={onClose} className="text-zinc-400 hover:text-zinc-600"><X className="w-5 h-5" /></button>
                </div>
                <p className="text-sm text-muted-foreground mb-6">{message}</p>
                <div className="flex gap-3 justify-end">
                    <button onClick={onClose} className="btn-secondary">Cancel</button>
                    <button onClick={onConfirm} className={`btn-base ${colorClasses[confirmColor] || colorClasses.red}`}>{confirmText}</button>
                </div>
            </div>
        </div>
    );
};

export default ConfirmDialog;
