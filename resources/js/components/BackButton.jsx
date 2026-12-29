import React, { useEffect, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { ArrowLeft } from 'lucide-react';

/**
 * The back button that sits in the top bar, so every page has one.
 *
 * It returns to the page the user came from and falls back to the list a page
 * belongs to when the app was opened straight on that page. The path the app
 * was on before is tracked outside the component, so a page that is reached
 * from another one always goes back to the right place.
 */
let lastPath = null;

/**
 * The list a page belongs to, used when there is no history to go back to.
 */
const parentPaths = {
    '/products': '/products',
    '/customers': '/customers',
    '/suppliers': '/suppliers',
    '/sales': '/sales',
    '/purchases': '/purchases',
};

const parentFor = (pathname) => {
    const prefix = Object.keys(parentPaths).find((key) => pathname.startsWith(`${key}/`));

    return prefix ? parentPaths[prefix] : '/dashboard';
};

const BackButton = ({ to, label = 'Back' }) => {
    const location = useLocation();
    const navigate = useNavigate();
    const [previousPath, setPreviousPath] = useState(null);

    useEffect(() => {
        setPreviousPath(lastPath);
        lastPath = location.pathname;
    }, [location.pathname]);

    // The root route only redirects to the dashboard, so it is not a page the
    // user can be sent back to.
    const hasHistory = Boolean(previousPath)
        && previousPath !== '/'
        && previousPath !== location.pathname;
    const fallback = to ?? parentFor(location.pathname);

    const goBack = () => {
        if (hasHistory) {
            navigate(previousPath);
            return;
        }

        if (fallback !== location.pathname) {
            navigate(fallback);
            return;
        }

        // The dashboard has no page of its own to return to, so the browser's
        // own history is used.
        window.history.back();
    };

    return (
        <button
            type="button"
            onClick={goBack}
            title="Go back"
            aria-label="Go back"
            className="inline-flex items-center gap-1.5 shrink-0 rounded-lg border border-border bg-white px-2.5 py-1.5
                text-sm font-medium text-zinc-600 hover:bg-muted hover:text-zinc-900 transition-colors
                dark:bg-transparent dark:text-zinc-300 dark:hover:text-white"
        >
            <ArrowLeft className="w-4 h-4" />
            <span className="hidden sm:inline">{label}</span>
        </button>
    );
};

export default BackButton;
