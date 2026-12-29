import React from 'react';
import { AlertTriangle, RefreshCw } from 'lucide-react';

/**
 * Catches rendering errors anywhere below it so a single broken page cannot
 * leave staff staring at a blank white screen during a shift.
 *
 * A full reload is the safest recovery here: it discards whatever state caused
 * the crash. The technical detail is shown only while debugging.
 */
class ErrorBoundary extends React.Component {
    constructor(props) {
        super(props);
        this.state = { error: null };
    }

    static getDerivedStateFromError(error) {
        return { error };
    }

    componentDidCatch(error, info) {
        // Kept for the browser console; the user only sees the friendly panel.
        console.error('Unhandled UI error:', error, info);
    }

    render() {
        const { error } = this.state;

        if (!error) {
            return this.props.children;
        }

        return (
            <div className="min-h-screen flex items-center justify-center p-6 bg-gray-50 dark:bg-gray-900">
                <div className="max-w-md w-full text-center">
                    <div className="w-16 h-16 rounded-2xl bg-amber-50 dark:bg-amber-950/40 flex items-center justify-center mx-auto mb-4">
                        <AlertTriangle className="w-8 h-8 text-amber-500" />
                    </div>
                    <h1 className="text-lg font-semibold text-gray-900 dark:text-white mb-1">
                        Something went wrong
                    </h1>
                    <p className="text-sm text-gray-500 mb-6">
                        This screen ran into an unexpected problem. Reloading usually fixes it —
                        the sale you just recorded is already saved on the server.
                    </p>
                    <button
                        onClick={() => window.location.reload()}
                        className="btn-primary inline-flex items-center justify-center gap-2 mx-auto"
                    >
                        <RefreshCw className="w-4 h-4" /> Reload the page
                    </button>
                    {import.meta.env.DEV && (
                        <pre className="mt-6 text-left text-xs text-red-600 bg-red-50 dark:bg-red-950/30 rounded-lg p-3 overflow-auto">
                            {String(error?.stack || error?.message || error)}
                        </pre>
                    )}
                </div>
            </div>
        );
    }
}

export default ErrorBoundary;
