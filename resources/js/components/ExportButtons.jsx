import React, { useState } from 'react';
import { FileDown, FileText, Loader2 } from 'lucide-react';
import { downloadExport } from '../services/api';
import { useToast } from '../context/ToastContext';

/**
 * CSV / PDF download buttons for a list page.
 *
 * Both formats hit the same guarded endpoint with a ?format= suffix, so the
 * file always mirrors exactly what the user can see. The current filter params
 * (branch, search, dates) are forwarded so the export matches the table.
 */
export default function ExportButtons({ endpoint, params = {}, label = 'Export' }) {
  const { toast } = useToast();
  const [busy, setBusy] = useState('');

  const run = async (format) => {
    setBusy(format);
    try {
      await downloadExport(endpoint, { ...params, format });
    } catch (err) {
      toast({
        title: 'Export failed',
        description: err.response?.data?.message || 'Could not download the file. Please try again.',
        type: 'error',
      });
    } finally {
      setBusy('');
    }
  };

  const base = 'inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition';

  return (
    <div className="flex items-center gap-2">
      <button type="button" onClick={() => run('csv')} disabled={!!busy} className={`${base} border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 disabled:opacity-60`}>
        {busy === 'csv' ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <FileDown className="w-3.5 h-3.5" />}
        CSV
      </button>
      <button type="button" onClick={() => run('pdf')} disabled={!!busy} className={`${base} border-red-200 dark:border-red-900 text-red-700 dark:text-red-300 hover:bg-red-50 dark:hover:bg-red-950/40 disabled:opacity-60`}>
        {busy === 'pdf' ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <FileText className="w-3.5 h-3.5" />}
        PDF
      </button>
    </div>
  );
}
