import React from 'react';

const EmptyState = ({ icon: Icon, title = 'No Data Found', description = '', actionText, onAction }) => {
    return (
        <div className="text-center py-16 px-6 border border-dashed border-border rounded-xl bg-white/60">
            {Icon && (
                <div className="w-14 h-14 mx-auto mb-4 rounded-2xl bg-primary-soft flex items-center justify-center">
                    <Icon className="w-6 h-6 text-primary" />
                </div>
            )}
            <h3 className="text-base font-semibold text-zinc-800 mb-1.5">{title}</h3>
            <p className="text-sm text-muted-foreground mb-6">{description}</p>
            {actionText && (
                <button onClick={onAction} className="btn-primary">{actionText}</button>
            )}
        </div>
    );
};

export default EmptyState;
