import React, { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { Printer, CheckCircle, X, ShoppingCart, FileText, Loader2, MapPin } from 'lucide-react';
import { formatDate, amountInWords, normalizeCurrencySymbol, isNairaSymbol } from '../utils/helpers';
import { useSettings } from '../context/SettingsContext';
import { useToast } from '../context/ToastContext';
import { useAuth } from '../context/AuthContext';
import { downloadExport } from '../services/api';
import { sellUnitDescription } from '../utils/units';

/**
 * The two permanent printer rolls.
 *
 * Width, padding and type size live here so the on-screen preview, the height
 * measurement and the actual print job can never disagree. `width` is the
 * printable width of the roll; `padding` keeps the ink clear of the cutter and
 * the paper edges.
 */
export const PAPER = {
    '58': {
        roll: 58,
        width: '48mm',
        padding: '2mm 2mm 3mm',
        fontSize: '9px',
        lineHeight: '1.3',
    },
    '80': {
        roll: 80,
        width: '72mm',
        padding: '2.5mm 3mm 3.5mm',
        fontSize: '10px',
        lineHeight: '1.3',
    },
};

export const paperSpec = (paper) => PAPER[String(paper) === '80' ? '80' : '58'];

/**
 * Permanent printer paper roll for a sale / location:
 * - Main office / Head office: permanent 80mm printer.
 * - Branch outlets: permanent 58mm XPrinter.
 */
export const getBranchPrinterPaper = (sale, user) => {
    if (sale?.branch) {
        return sale.branch.is_default === true ? '80' : '58';
    }

    if (user) {
        return user.is_main_store ? '80' : '58';
    }

    return '80';
};

/**
 * Amount without the currency symbol — used on the narrow item lines of the
 * 58mm receipt where the symbol would push the total out of the paper.
 */
const money = (value) => {
    const num = parseFloat(value || 0);
    if (isNaN(num)) return '0.00';
    return num.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
};

/**
 * The naira sign, drawn as vector paths.
 *
 * A thermal printer driver replaces the page's text with the printer's own
 * built-in font, and that device font has no ₦ glyph — which is why the naira
 * printed as "?". A drawn sign is not text: the printer receives paths only,
 * so it prints on every roll, through every driver, at both paper widths.
 */
export const NAIRA_VIEWBOX = '0 0 86 100';
export const NAIRA_PATH = 'M18.5 0 V100 M67.5 0 V100 M18.5 0 L67.5 100 M0 32 H86 M0 68 H86';

const NairaSign = () => (
    <svg
        viewBox={NAIRA_VIEWBOX}
        role="img"
        aria-label="Naira"
        focusable="false"
        style={{
            width: '0.62em',
            height: '0.72em',
            verticalAlign: '0',
            display: 'inline-block',
            flex: 'none',
        }}
        fill="none"
        stroke="currentColor"
        strokeWidth="11"
        strokeLinecap="butt"
    >
        <path d={NAIRA_PATH} />
    </svg>
);

/**
 * An amount with its currency prefix. Naira is drawn (see NairaSign); any
 * other currency keeps its normal text symbol.
 */
const CurrencyAmount = ({ value, symbol, currency }) => {
    const text = money(value);

    if (!isNairaSymbol(symbol, currency)) {
        return (
            <span className="tabular-nums">
                {normalizeCurrencySymbol(symbol, currency)}
                {text}
            </span>
        );
    }

    return (
        <span className="tabular-nums inline-flex items-baseline" style={{ gap: '0.5px' }}>
            <NairaSign />
            <span>{text}</span>
        </span>
    );
};

/**
 * One label/value line. `tabular-nums` keeps the figure column straight even
 * when the product names above it wrap.
 */
const Line = ({ label, value, strong = false, is80 = false }) => (
    <div className={`flex items-baseline justify-between gap-1 overflow-hidden ${is80 ? 'text-[9.5px]' : 'text-[8.5px]'}`}>
        <span className={`truncate min-w-0 text-black ${strong ? 'font-black' : 'font-bold'}`}>{label}</span>
        <span className={`shrink-0 text-right tabular-nums whitespace-nowrap text-black ${strong ? 'font-black' : 'font-bold'}`}>{value}</span>
    </div>
);

/**
 * The printed receipt, laid out for 58mm or 80mm thermal paper.
 *
 * Sized to safe printable widths (48mm for 58mm paper, 72mm for 80mm paper)
 * with dedicated top, bottom, and side margins/padding to prevent cutter clipping
 * and hardware edge cutoff.
 */
const ReceiptPaper = ({ sale, business, currencySymbol, currency, paper = '58' }) => {
    const is80 = String(paper) === '80';
    const spec = paperSpec(paper);
    const sectionPadding = is80 ? 'py-[1.3mm]' : 'py-[1.1mm]';

    const cashierName = sale.cashier?.name || sale.user?.name || 'Cashier';
    const customerName = sale.customer?.name || 'Walk-in Customer';
    const customerPhone = sale.customer?.phone || '';

    // Use only global business settings, not branch-specific data
    const businessName = business?.name || '';
    const businessAddress = business?.address || '';
    const businessPhone = business?.phone || '';
    const businessEmail = business?.email || '';
    
    // Branch name comes from the sale (which branch the sale was made at).
    // Only the actual branch outlets print as "a subsidiary of" the company; the
    // head office (the default branch) keeps just the business name from settings.
    const branchName = sale.branch?.name || sale.branch_name || '';
    const isHeadOffice = sale.branch?.is_default === true || (!sale.branch && !!branchName);
    const showAsSubsidiary = !!branchName && !isHeadOffice;

    const receiptNo = sale.receipt_number || sale.invoice_number || `#${sale.id}`;
    const invoiceNo = sale.invoice_number || '';

    const paymentMethods = [];
    if (Array.isArray(sale.payments) && sale.payments.length > 0) {
        sale.payments.forEach((payment) => {
            if (payment.payment_method && !paymentMethods.includes(payment.payment_method)) {
                paymentMethods.push(payment.payment_method);
            }
        });
    }
    if (paymentMethods.length === 0 && sale.payment_method) {
        paymentMethods.push(sale.payment_method);
    }

    const items = sale.items || [];
    const totalAmount = parseFloat(sale.total || sale.total_amount || 0);
    const subtotalAmount = parseFloat(sale.subtotal ?? totalAmount);
    const paidAmount = parseFloat(sale.amount_paid ?? sale.paid_amount ?? totalAmount);
    const balanceAmount = Math.max(0, totalAmount - paidAmount);
    const changeAmount = Math.max(0, paidAmount - totalAmount);
    const taxAmount = parseFloat(sale.tax_amount || sale.tax || 0);
    const discountAmount = parseFloat(sale.discount_amount || sale.discount || 0);
    const methodLabel = paymentMethods.join(', ').replace(/_/g, ' ') || 'CASH';

    return (
        <div
            className={`thermal-paper font-sans text-black font-bold mx-auto box-border overflow-hidden ${
                is80 ? 'paper-80mm text-[10px]' : 'paper-58mm text-[9px]'
            }`}
            style={{
                width: '100%',
                maxWidth: spec.width,
                padding: spec.padding,
                lineHeight: spec.lineHeight,
                wordBreak: 'break-word',
                overflowWrap: 'break-word',
                fontWeight: '700',
            }}
        >
            {/* Who is selling */}
            <header className="text-center pt-0 pb-[1.2mm]">
                {showAsSubsidiary ? (
                    <>
                        <h1 className={`${is80 ? 'text-[12.5px]' : 'text-[11px]'} font-black uppercase leading-tight tracking-tight break-words text-black`}>
                            {branchName}
                        </h1>
                        <p className={`${is80 ? 'text-[9px]' : 'text-[8px]'} font-bold capitalize leading-tight mt-0.5 break-words text-black`}>
                            A subsidiary of {businessName}
                        </p>
                    </>
                ) : (
                    <h1 className={`${is80 ? 'text-[12.5px]' : 'text-[11px]'} font-black uppercase leading-tight tracking-tight break-words text-black`}>
                        {businessName}
                    </h1>
                )}
                {businessAddress && (
                    <p className={`${is80 ? 'text-[9px]' : 'text-[8px]'} leading-tight mt-0.5 text-black break-words font-bold`}>
                        {businessAddress}
                    </p>
                )}
                {businessPhone && (
                    <p className={`${is80 ? 'text-[9px]' : 'text-[8px]'} text-black font-bold leading-tight mt-0.5`}>Tel: {businessPhone}</p>
                )}
                {businessEmail && (
                    <p className={`${is80 ? 'text-[9px]' : 'text-[8px]'} text-black break-words font-bold leading-tight`}>{businessEmail}</p>
                )}
            </header>

            <div className="border-t border-dashed border-black pt-[1mm]">
                <p className={`${is80 ? 'text-[9px]' : 'text-[8px]'} font-black uppercase tracking-[0.18em] text-center text-black`}>
                    Sales Receipt
                </p>
            </div>

            {/* The transaction */}
            <div className={`${sectionPadding} space-y-0.5 border-b border-dashed border-black`}>
                <Line label="Receipt" value={receiptNo} strong is80={is80} />
                {invoiceNo && invoiceNo !== receiptNo && (
                    <Line label="Invoice" value={invoiceNo} is80={is80} />
                )}
                <Line label="Date" value={formatDate(sale.created_at || sale.sale_date)} is80={is80} />
                {sale.sale_type && (
                    <Line
                        label="Sale type"
                        value={String(sale.sale_type).replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase())}
                        is80={is80}
                    />
                )}
                <Line label="Cashier" value={cashierName} is80={is80} />
                <Line label="Customer" value={customerName} is80={is80} />
                {customerPhone && <Line label="Phone" value={customerPhone} is80={is80} />}
            </div>

            {/* What was sold */}
            <div className={`${sectionPadding} border-b border-dashed border-black`}>
                <div className={`flex items-baseline justify-between gap-2 ${is80 ? 'text-[9px]' : 'text-[8px]'} font-black uppercase tracking-wider text-black pb-[0.7mm] mb-[1mm] border-b border-black`}>
                    <span>Item</span>
                    <span className="shrink-0 text-right">Amount</span>
                </div>

                {items.length === 0 && <p className="text-center text-black font-bold py-1">No items</p>}

                {items.map((item, idx) => {
                    const itemName = item.product?.name || item.product_name || 'Product';
                    const qty = item.quantity || 1;
                    const price = parseFloat(item.selling_price || item.unit_price || 0);
                    const lineTotal = parseFloat(item.total || item.subtotal || price * qty);
                    const soldAs = Number(item.pieces_per_unit) > 1
                        ? sellUnitDescription(item)
                        : `${qty} × ${money(price)}`;

                    return (
                        <div key={idx} className="mb-[1.4mm] last:mb-0">
                            <p className={`font-black leading-tight break-words text-black ${is80 ? 'text-[10.5px]' : 'text-[9.5px]'}`}>{itemName}</p>
                            <div className={`flex items-baseline justify-between gap-1 text-black font-bold ${is80 ? 'text-[9.5px]' : 'text-[8.5px]'}`}>
                                <span className="tabular-nums font-bold break-words min-w-0">
                                    {soldAs}{Number(item.pieces_per_unit) > 1 ? ` × ${money(price)}` : ''}
                                </span>
                                <span className="font-black text-black tabular-nums shrink-0 text-right">{money(lineTotal)}</span>
                            </div>
                        </div>
                    );
                })}
            </div>

            {/* What it cost */}
            <div className={`${sectionPadding} space-y-0.5 border-b border-dashed border-black`}>
                <Line label="Subtotal" value={money(subtotalAmount)} is80={is80} />
                {discountAmount > 0 && (
                    <Line label="Discount" value={`-${money(discountAmount)}`} is80={is80} />
                )}
                {taxAmount > 0 && (
                    <Line label={business?.tax_name || 'Tax'} value={money(taxAmount)} is80={is80} />
                )}

                <div className="flex items-baseline justify-between gap-1 border-t-2 border-black mt-[1mm] pt-[1mm] overflow-hidden">
                    <span className={`${is80 ? 'text-[12px]' : 'text-[11px]'} font-black uppercase tracking-wide truncate min-w-0 text-black`}>Total</span>
                    <span className={`${is80 ? 'text-[13.5px]' : 'text-[12.5px]'} font-black shrink-0 text-right text-black whitespace-nowrap`}>
                        <CurrencyAmount value={totalAmount} symbol={currencySymbol} currency={currency} />
                    </span>
                </div>
            </div>

            {/* The total written out, so the figure cannot be misread */}
            <div className={`${sectionPadding} border-b border-dashed border-black`}>
                <p className={`${is80 ? 'text-[8.5px]' : 'text-[7.5px]'} font-black uppercase tracking-wider text-black`}>Amount in words</p>
                <p className={`${is80 ? 'text-[9.5px]' : 'text-[8.5px]'} font-black leading-snug break-words mt-[0.6mm] text-black`}>
                    {amountInWords(totalAmount)}
                </p>
            </div>

            {/* How it was paid */}
            <div className={`${sectionPadding} space-y-0.5 border-b border-dashed border-black`}>
                <Line label="Paid" value={<CurrencyAmount value={paidAmount} symbol={currencySymbol} currency={currency} />} is80={is80} />
                {changeAmount > 0 && <Line label="Change" value={<CurrencyAmount value={changeAmount} symbol={currencySymbol} currency={currency} />} is80={is80} />}
                {balanceAmount > 0 && <Line label="Balance due" value={<CurrencyAmount value={balanceAmount} symbol={currencySymbol} currency={currency} />} strong is80={is80} />}
                <Line label="Method" value={methodLabel.toUpperCase()} strong is80={is80} />
            </div>

            {/* Credit taken at the counter */}
            {balanceAmount > 0 && (
                <div className={`${sectionPadding} space-y-0.5 border-b border-dashed border-black`}>
                    <p className={`${is80 ? 'text-[8.5px]' : 'text-[7.5px]'} font-black uppercase tracking-wider text-black`}>Part payment</p>
                    {sale.debtor_name && <Line label="Debtor" value={sale.debtor_name} is80={is80} />}
                    {sale.debtor_phone && <Line label="Phone" value={sale.debtor_phone} is80={is80} />}
                    {sale.promised_payment_date && (
                        <Line label="Promised" value={formatDate(sale.promised_payment_date)} is80={is80} />
                    )}
                    {sale.credit_reason && (
                        <p className={`leading-snug break-words font-bold text-black ${is80 ? 'text-[9.5px]' : 'text-[8.5px]'}`}>
                            <span className="font-black">Reason: </span>
                            {sale.credit_reason}
                        </p>
                    )}
                </div>
            )}

            {/* Footer */}
            <footer className="pt-[1.6mm] pb-0 text-center">
                <p className={`${is80 ? 'text-[9.5px]' : 'text-[8.5px]'} font-black whitespace-pre-line leading-snug break-words text-black`}>
                    {business?.receipt_footer || 'Thank you for your valued patronage!\nWe look forward to serving you again.'}
                </p>
            </footer>
        </div>
    );
};

const ReceiptModal = ({ sale, onClose, onNewSale }) => {
    const { business, currencySymbol, currency, refresh, settings } = useSettings();
    const { user } = useAuth();
    const { toast } = useToast();
    const [printRoot, setPrintRoot] = useState(null);
    const [pdfBusy, setPdfBusy] = useState(false);

    // Permanent printer roll size for this location (58mm XPrinter at branches, 80mm at main office)
    const paper = getBranchPrinterPaper(sale, user);
    const isBranchOutlet = paper === '58';
    const locationPrinterLabel = isBranchOutlet
        ? 'Branch Outlet (Permanent 58mm XPrinter)'
        : 'Main Office (Permanent 80mm Printer)';

    useEffect(() => {
        try {
            localStorage.removeItem('receipt_paper');
        } catch {}
    }, [sale?.id]);

    useEffect(() => {
        if (typeof refresh === 'function') {
            refresh();
        }
    }, [refresh]);

    /**
     * The print copy lives outside the application root so the browser prints the
     * receipt alone — the modal chrome and the rest of the app stay out of the way.
     */
    useEffect(() => {
        const node = document.createElement('div');
        node.id = 'thermal-print-root';
        document.body.appendChild(node);
        setPrintRoot(node);

        return () => {
            node.remove();
        };
    }, []);

    if (!sale) return null;

    const handlePrint = () => {
        const spec = paperSpec(paper);
        const rollWidthMm = spec.roll;
        const contentWidthMm = parseFloat(spec.width);
        const contentPadding = spec.padding;
        const fontSize = spec.fontSize;

        /*
         * ONE source of truth for the receipt typography. The same PAPER entry
         * that renders the preview also measures the page height and prints the
         * receipt, so the printed content can never be taller than the page.
         */
        const receiptCss = `
            #thermal-print-root .thermal-paper {
                width: 100% !important;
                max-width: ${spec.width} !important;
                margin: 0 auto !important;
                padding: ${contentPadding} !important;
                box-sizing: border-box !important;
                background: #ffffff !important;
                color: #000000 !important;
                font-family: 'DejaVu Sans', 'Segoe UI', Arial, -apple-system, BlinkMacSystemFont, sans-serif !important;
                font-size: ${fontSize} !important;
                font-weight: 700 !important;
                line-height: ${spec.lineHeight} !important;
                word-break: break-word !important;
                overflow-wrap: break-word !important;
            }
            #thermal-print-root * {
                color: #000000 !important;
                font-weight: 700 !important;
            }
            #thermal-print-root h1,
            #thermal-print-root .font-black,
            #thermal-print-root .font-extrabold {
                font-weight: 900 !important;
            }
            #thermal-print-root .border-dashed {
                border-color: #000000 !important;
            }
        `;

        // Thermal paper is a continuous roll, so the page must be sized cleanly.
        // Measure the real receipt using the exact width, safe margins and the
        // same typography it will print with — nothing else may differ.
        const measureStyle = document.createElement('style');
        measureStyle.textContent = `
            #thermal-print-root {
                display: block !important;
                position: absolute !important;
                top: 0 !important;
                left: -10000px !important;
                visibility: hidden !important;
                width: ${contentWidthMm}mm !important;
            }
            ${receiptCss}
        `;
        document.head.appendChild(measureStyle);

        const receiptNode = printRoot?.querySelector('.thermal-paper')
            || document.querySelector('#thermal-print-root .thermal-paper');
        const receiptHeightPx = receiptNode?.getBoundingClientRect().height || 0;
        measureStyle.remove();

        // CSS pixels are 1/96in. The measured node is the receipt itself, so
        // the page height is the ink height. The extra 1mm (rounded up to the
        // next 0.1mm) only absorbs sub-pixel rounding so the last line can
        // never spill onto a second page — the printer cuts within that
        // tolerance anyway.
        const pageHeightMm = receiptHeightPx > 0
            ? Math.ceil(((receiptHeightPx / 96) * 25.4 + 1) * 10) / 10
            : 200;

        // The print page size is set for the selected roll (58mm or 80mm),
        // using the identical receipt rules that measured it.
        const style = document.createElement('style');
        style.textContent = `
            @media print {
                @page {
                    size: ${rollWidthMm}mm ${pageHeightMm}mm;
                    margin: 0mm;
                }
                html, body {
                    width: ${rollWidthMm}mm !important;
                    max-width: ${rollWidthMm}mm !important;
                    height: auto !important;
                    margin: 0 auto !important;
                    padding: 0 !important;
                    background: #ffffff !important;
                    color: #000000 !important;
                    font-weight: 700 !important;
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                }
                #thermal-print-root {
                    display: block !important;
                    position: static !important;
                    width: 100% !important;
                    margin: 0 auto !important;
                    padding: 0 !important;
                    height: auto !important;
                }
                ${receiptCss}
            }
        `;
        document.head.appendChild(style);

        const cleanup = () => {
            style.remove();
            window.removeEventListener('afterprint', cleanup);
        };

        window.addEventListener('afterprint', cleanup);
        window.print();
        // Keep style long enough that slow print dialogs don't lose the page size
        window.setTimeout(cleanup, 60000);
    };

    /**
     * Download the same receipt as a PDF straight from the server, so the saved
     * copy matches the printed one (branch header, units, payments, credit).
     */
    const handlePdf = async () => {
        setPdfBusy(true);
        try {
            await downloadExport(`/sales/${sale.id}/receipt-pdf?paper=${paper}`);
        } catch {
            toast({
                title: 'PDF download failed',
                description: 'Could not generate the receipt PDF. Please try again.',
                type: 'error',
            });
        } finally {
            setPdfBusy(false);
        }
    };

    return (
        <div className="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto">
            <div className={`bg-white dark:bg-gray-900 rounded-2xl shadow-2xl ${paper === '80' ? 'max-w-md' : 'max-w-sm'} w-full border border-gray-100 dark:border-gray-800 overflow-hidden flex flex-col max-h-[90vh] transition-all duration-200`}>
                {/* Modal Header */}
                <div className="p-4 bg-gradient-to-r from-emerald-600 to-teal-600 text-white flex items-center justify-between no-print">
                    <div className="flex items-center gap-2">
                        <CheckCircle className="w-5 h-5" />
                        <h2 className="font-bold text-base">Sale Completed</h2>
                    </div>
                    <button onClick={onClose} className="p-1 rounded-lg hover:bg-white/20 transition-colors">
                        <X className="w-5 h-5" />
                    </button>
                </div>

                {/* On screen preview of the receipt roll with realistic paper width, padding, and borders */}
                <div
                    className="p-3 sm:p-4 overflow-auto bg-gray-100 dark:bg-gray-800 flex justify-center items-start w-full"
                    style={{ maxHeight: '60vh' }}
                >
                    <div
                        className="bg-white text-gray-900 shadow-md border border-gray-200 rounded-sm transition-all duration-200 flex justify-center shrink-0"
                        style={{
                            width: paper === '80' ? '80mm' : '58mm',
                            maxWidth: '100%',
                            minHeight: '120px',
                            paddingTop: '2mm',
                            paddingBottom: '2mm',
                        }}
                    >
                        <ReceiptPaper sale={sale} business={business} currencySymbol={currencySymbol} currency={currency} paper={paper} />
                    </div>
                </div>

                {/* Modal Action Buttons */}
                <div className="p-3 bg-gray-50 dark:bg-gray-800 border-t border-gray-100 dark:border-gray-800 flex flex-col gap-2 no-print">
                    <div className="flex items-center justify-between gap-3 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-2">
                        <div className="min-w-0">
                            <span className="text-[10px] font-extrabold uppercase tracking-wider text-gray-500 block">
                                Assigned Hardware Printer
                            </span>
                            <span className="text-xs font-bold text-gray-900 dark:text-gray-100 flex items-center gap-1.5 truncate">
                                <span className={`inline-block w-2 h-2 rounded-full shrink-0 ${isBranchOutlet ? 'bg-indigo-500' : 'bg-emerald-500'}`} />
                                <span className="truncate">{locationPrinterLabel}</span>
                            </span>
                        </div>
                        <span className={`px-3 py-1.5 rounded-lg text-xs font-bold shrink-0 ${
                            isBranchOutlet
                                ? 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200'
                                : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200'
                        }`}>
                            {paper}mm Locked
                        </span>
                    </div>
                    <div className="flex flex-col sm:flex-row gap-2">
                        <button
                            onClick={handlePrint}
                            className="flex-1 btn-primary py-2.5 flex items-center justify-center gap-2 font-bold text-xs shadow-md"
                        >
                            <Printer className="w-4 h-4" />
                            {isBranchOutlet ? 'Print 58mm XPrinter Receipt' : 'Print 80mm Thermal Receipt'}
                        </button>
                        <button
                            onClick={handlePdf}
                            disabled={pdfBusy}
                            className="px-3 py-2.5 rounded-xl border border-red-200 text-red-700 hover:bg-red-50 font-bold text-xs transition-colors flex items-center justify-center gap-1.5 disabled:opacity-60"
                        >
                            {pdfBusy ? <Loader2 className="w-4 h-4 animate-spin" /> : <FileText className="w-4 h-4" />}
                            {pdfBusy ? 'Saving...' : `Save PDF (${paper}mm)`}
                        </button>
                        {onNewSale && (
                            <button
                                onClick={() => { onClose(); onNewSale(); }}
                                className="px-3 py-2.5 rounded-xl border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 font-medium text-xs transition-colors flex items-center justify-center gap-1.5"
                            >
                                <ShoppingCart className="w-4 h-4" />
                                New Sale
                            </button>
                        )}
                    </div>
                </div>
            </div>

            {printRoot && createPortal(
                <ReceiptPaper sale={sale} business={business} currencySymbol={currencySymbol} currency={currency} paper={paper} />,
                printRoot
            )}
        </div>
    );
};

export default ReceiptModal;
