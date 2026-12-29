import React, { useState, useEffect, useMemo, useRef, useCallback } from 'react';
import { Search, Loader2 } from 'lucide-react';
import LoadingSpinner from './LoadingSpinner';

// Extract array from either {data:{data:[...]}} paginator or plain array responses
export const extractRows = (resData) => {
    if (!resData) return [];
    if (Array.isArray(resData)) return resData;
    if (Array.isArray(resData?.data)) return resData.data;
    if (Array.isArray(resData?.data?.data)) return resData.data.data;
    if (Array.isArray(resData?.rows)) return resData.rows;
    if (Array.isArray(resData?.items)) return resData.items;
    return [];
};

// Build a searchable string from a row, honoring rendered values
const rowText = (row, columns) => {
    const parts = columns.map(col => {
        if (col.render) {
            try {
                const v = col.render(row);
                if (v === null || v === undefined) return '';
                if (typeof v === 'object' && !React.isValidElement(v)) return JSON.stringify(v);
                if (typeof v === 'string') return v;
                return String(v);
            } catch {
                return '';
            }
        }
        const raw = row[col.key];
        if (raw === null || raw === undefined) return '';
        if (typeof raw === 'object') return JSON.stringify(raw);
        return String(raw);
    });
    return parts.join(' ').toLowerCase();
};

const DataTable = ({
    columns,
    data = [],
    loading = false,
    searchPlaceholder = 'Search...',
    emptyStateProps = {},
    rowClick,
    onSearch,           // async (term) => rows | response; enables live server search
    onSearchParams,     // optional extra params for server search
    rowsPerPage: rpp = 10,
}) => {
    const [page, setPage] = useState(1);
    const [rowsPerPage, setRowsPerPage] = useState(rpp);
    const [searchTerm, setSearchTerm] = useState('');
    const [allRows, setAllRows] = useState([]);
    const [serverLoading, setServerLoading] = useState(false);
    const searchTimeout = useRef(null);
    const onSearchRef = useRef(onSearch);
    const onSearchParamsRef = useRef(onSearchParams);
    onSearchRef.current = onSearch;
    onSearchParamsRef.current = onSearchParams;

    // Sync local rows from server data when not using server search
    useEffect(() => {
        if (!onSearch) {
            setAllRows(extractRows(data));
        }
    }, [data, onSearch]);

    // Live server search with debounce
    useEffect(() => {
        const s = onSearchRef.current;
        if (!s || !searchTerm) {
            if (!searchTerm) setAllRows(extractRows(data));
            return;
        }
        if (searchTimeout.current) clearTimeout(searchTimeout.current);
        setServerLoading(true);
        searchTimeout.current = setTimeout(async () => {
            try {
                // Ask the server for the full list so client-side pagination
                // still works while a search filter is applied.
                const cfg = { params: { search: searchTerm, per_page: 200, ...(onSearchParamsRef.current || {}) } };
                const res = await s(searchTerm, cfg);
                const apiRes = res?.data;
                setAllRows(extractRows(apiRes?.data || apiRes));
            } catch {
                // fallback to whatever we have
            } finally {
                setServerLoading(false);
                setPage(1);
            }
        }, 350);
        return () => { if (searchTimeout.current) clearTimeout(searchTimeout.current); };
    }, [searchTerm, data]);

    const filteredData = useMemo(() => {
        if (onSearch) return allRows;
        if (!searchTerm) return allRows;
        const q = searchTerm.toLowerCase();
        return allRows.filter(row => rowText(row, columns).includes(q));
    }, [allRows, searchTerm, onSearch, columns]);

    const totalRows = filteredData.length;
    const totalPages = Math.max(1, Math.ceil(totalRows / rowsPerPage));
    const pageData = filteredData.slice((page - 1) * rowsPerPage, page * rowsPerPage);

    // Horizontal overflow is common in a wide table, so the scroll edge is
    // shaded while there is more to see to the right.
    const scrollRef = useRef(null);
    const [canScrollRight, setCanScrollRight] = useState(false);

    const updateScrollState = useCallback(() => {
        const el = scrollRef.current;
        if (!el) return;
        setCanScrollRight(el.scrollLeft + el.clientWidth < el.scrollWidth - 1);
    }, []);

    useEffect(() => {
        updateScrollState();
    }, [updateScrollState, pageData]);

    useEffect(() => {
        window.addEventListener('resize', updateScrollState);
        return () => window.removeEventListener('resize', updateScrollState);
    }, [updateScrollState]);

    /**
     * A column may declare:
     *   truncate:  number   — cap the cell at this many pixels and ellipsise
     *   hideBelow: 'sm'...   — drop the column below this Tailwind breakpoint
     *   sticky:    true     — keep the column pinned while the table scrolls
     */
    const columnClass = (col, extra = '') => [
        extra,
        col.hideBelow ? `hidden ${col.hideBelow}:table-cell` : '',
        col.sticky ? 'sticky right-0 z-10 shadow-[-8px_0_8px_-8px_rgba(0,0,0,0.12)]' : '',
    ].filter(Boolean).join(' ');
    const cellContent = (col, row) => {
        const content = col.render ? col.render(row) : (row[col.key] ?? '');

        if (!col.truncate) return content;

        const raw = col.titleKey ? row[col.titleKey] : row[col.key];

        return (
            <div
                className="truncate"
                style={{ maxWidth: col.truncate }}
                title={typeof raw === 'string' ? raw : undefined}
            >
                {content}
            </div>
        );
    };

    if (loading && allRows.length === 0) {
        return <LoadingSpinner text="Loading..." />;
    }

    return (
        <div className="space-y-4">
            <div className="flex flex-col sm:flex-row gap-3 sm:items-center justify-between">
                <div className="relative w-full sm:flex-1 sm:max-w-sm">
                    <Search className="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-muted-foreground" />
                    <input
                        type="text"
                        value={searchTerm}
                        onChange={(e) => { setSearchTerm(e.target.value); setPage(1); }}
                        placeholder={searchPlaceholder}
                        className="input pl-10 pr-9"
                    />
                    {(serverLoading || (searchTerm && !onSearch)) && (
                        <Loader2 className="absolute right-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-muted-foreground animate-spin" />
                    )}
                </div>
                <div className="flex items-center gap-3">
                    {totalRows > 0 && (
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <span>{totalRows} record{totalRows === 1 ? '' : 's'}</span>
                            <select
                                value={rowsPerPage}
                                onChange={(e) => { setRowsPerPage(Number(e.target.value)); setPage(1); }}
                                className="input py-1.5 w-auto"
                            >
                                {[10, 25, 50, 100].map(n => <option key={n} value={n}>{n}</option>)}
                            </select>
                        </div>
                    )}
                </div>
            </div>

            {pageData.length === 0 ? (
                <div className="text-center py-20 px-6 border border-dashed border-border rounded-xl bg-white/60">
                    {searchTerm ? (
                        <>
                            <Search className="w-8 h-8 mx-auto mb-3 text-zinc-200" />
                            <p className="text-sm text-muted-foreground">No records match your search</p>
                        </>
                    ) : (
                        <>
                            <p className="text-sm text-muted-foreground">{emptyStateProps.description || 'No records found'}</p>
                            {emptyStateProps.actionText && (
                                <button onClick={emptyStateProps.onAction} className="mt-4 btn-primary">
                                    {emptyStateProps.actionText}
                                </button>
                            )}
                        </>
                    )}
                </div>
            ) : (
                <div className="relative">
                    <div
                        ref={scrollRef}
                        onScroll={updateScrollState}
                        className="overflow-x-auto rounded-xl border border-border bg-white shadow-sm"
                    >
                        <table className="min-w-full divide-y divide-border">
                            <thead className="bg-zinc-50/80">
                                <tr>
                                    {columns.map((col) => (
                                        <th
                                            key={col.key}
                                            className={columnClass(col, 'px-2.5 py-3 text-left text-[11px] font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap')}
                                        >
                                            {col.label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="bg-white divide-y divide-border transition-colors">
                                {pageData.map((row, idx) => (
                                    <tr
                                        key={row.id ?? idx}
                                        onClick={rowClick ? () => rowClick(row) : undefined}
                                        className={`transition-colors ${rowClick ? 'cursor-pointer hover:bg-indigo-50/40' : 'hover:bg-zinc-50/70'}`}
                                    >
                                        {columns.map((col) => (
                                            <td
                                                key={col.key}
                                                className={columnClass(col, `px-2.5 py-3.5 text-sm text-zinc-700 whitespace-nowrap ${col.sticky ? 'bg-white px-1.5' : ''}`)}
                                            >
                                                {cellContent(col, row)}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {/* Hint that the table continues to the right. */}
                    {canScrollRight && (
                        <div
                            aria-hidden="true"
                            className="pointer-events-none absolute inset-y-0 right-0 w-10 rounded-r-xl bg-gradient-to-l from-black/10 to-transparent"
                        />
                    )}
                </div>
            )}

            {/* Pagination lives under the table so the controls stay in view
                after scrolling through a long list of rows. */}
            {totalRows > 0 && (
                <div className="flex flex-col sm:flex-row items-center justify-between gap-3 pt-1">
                    <span className="text-sm text-muted-foreground">
                        Showing {Math.min((page - 1) * rowsPerPage + 1, totalRows)}–{Math.min(page * rowsPerPage, totalRows)} of {totalRows}
                    </span>
                    {totalPages > 1 && (
                        <div className="flex items-center gap-1 text-sm">
                            <button onClick={() => setPage(Math.max(1, page - 1))} disabled={page === 1} className="px-3 py-1.5 rounded-lg border border-border disabled:opacity-40 hover:bg-muted transition-colors text-muted-foreground disabled:hover:bg-transparent">Prev</button>
                            <span className="px-2 font-medium text-zinc-600">{page} <span className="text-muted-foreground">/ {totalPages}</span></span>
                            <button onClick={() => setPage(Math.min(totalPages, page + 1))} disabled={page === totalPages} className="px-3 py-1.5 rounded-lg border border-border disabled:opacity-40 hover:bg-muted transition-colors text-muted-foreground disabled:hover:bg-transparent">Next</button>
                        </div>
                    )}
                </div>
            )}
        </div>
    );
};

export default DataTable;
