import React from 'react';

const LoadingSpinner = ({ size = 'md', text }) => {
    const sizeMap = { sm: 'w-6 h-6', md: 'w-10 h-10', lg: 'w-16 h-16' };
    const spinnerSize = sizeMap[size] || sizeMap.md;

    return (
        <div className="flex flex-col items-center justify-center p-8">
            <div className="relative">
                <div className={`${spinnerSize} rounded-full border-[3px] border-primary/15`} />
                <div className={`absolute inset-0 ${spinnerSize} rounded-full border-[3px] border-primary border-t-transparent animate-spin`} />
            </div>
            {text && <span className="mt-3 text-sm text-muted-foreground">{text}</span>}
        </div>
    );
};

export default LoadingSpinner;
