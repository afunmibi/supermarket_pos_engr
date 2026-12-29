import React, { useEffect } from 'react';
import { Link } from 'react-router-dom';
import { ShieldAlert } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { useToast } from '../context/ToastContext';
import LoadingSpinner from './LoadingSpinner';

/**
 * Blocks a page when the signed-in user lacks the required permission.
 *
 * The server already rejects the underlying API calls with 403; this keeps the
 * UI from rendering a screen that could only show errors, and tells the user
 * why the page is unavailable. The explanation is rendered in place instead of
 * redirecting, so the browser keeps the URL the person tried to open.
 */
const RequirePermission = ({ permission, children }) => {
    const { hasPermission, initializing } = useAuth();
    const { toast } = useToast();
    const allowed = hasPermission(permission);

    useEffect(() => {
        if (!initializing && !allowed) {
            toast({
                title: 'Access denied',
                description: 'Your role does not have permission to open that page.',
                type: 'error',
            });
        }
    }, [allowed, initializing, toast]);

    if (initializing) {
        return <LoadingSpinner text="Checking access..." />;
    }

    if (allowed) {
        return children;
    }

    return (
        <div className="flex flex-col items-center justify-center py-20 px-6 text-center">
            <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-red-50 dark:bg-red-950/40">
                <ShieldAlert className="h-8 w-8 text-red-500" />
            </div>
            <h2 className="mb-1 text-lg font-semibold text-gray-900 dark:text-white">Access denied</h2>
            <p className="max-w-sm text-sm text-gray-500">
                Your role does not have permission to open that page. Contact an administrator
                if you believe this is a mistake.
            </p>
            <Link to="/dashboard" className="btn-primary mt-5">
                Back to dashboard
            </Link>
        </div>
    );
};

export default RequirePermission;
