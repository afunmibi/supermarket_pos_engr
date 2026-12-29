import React, { useState, useEffect, useRef } from 'react';
import api from '../../services/api';
import { formatCurrency } from '../../utils/helpers';
import { useSettings } from '../../context/SettingsContext';
import { ShoppingCart, Plus, Minus, Trash2, Search, X, CreditCard, ScanLine, Package, CheckCircle, Loader2, User } from 'lucide-react';
import { useToast } from '../../context/ToastContext';
import { useAuth } from '../../context/AuthContext';
import ReceiptModal from '../../components/ReceiptModal';
import {
    isCartonProduct, piecesInSellUnit, sellUnitLabel, sellUnitDescription,
} from '../../utils/units';

const UNIT_ORDER = ['piece', 'three_piece', 'six_piece', 'carton'];

/**
 * The four ways stock leaves the shelf. The colours are deliberately different
 * so the cashier can see the active sale type from across the counter, and the
 * words always include the number of pieces - "carton" alone is too easy to
 * mistake for one bottle.
 */
const UNIT_META = {
    piece: {
        label: '1 piece',
        short: '1 pc',
        hint: 'Single bottle / can',
        icon: '▮',
        pieces: 1,
        description: 'Retail price. Every item in this cart is priced as a single piece.',
        panel: 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100',
        soft: 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200 dark:hover:bg-emerald-950/60',
        active: 'border-emerald-600 bg-emerald-600 text-white',
        chip: 'border-emerald-200 bg-emerald-100 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
        price: 'text-emerald-700 dark:text-emerald-300',
    },
    three_piece: {
        label: '3 pieces',
        short: '3 pcs',
        hint: '3-piece pack',
        icon: '▮▮▮',
        pieces: 3,
        description: 'Semi-wholesale price. Every item in this cart is priced as a 3-piece pack.',
        panel: 'border-blue-300 bg-blue-50 text-blue-900 dark:border-blue-800 dark:bg-blue-950/40 dark:text-blue-100',
        soft: 'border-blue-200 bg-blue-50 text-blue-800 hover:bg-blue-100 dark:border-blue-800 dark:bg-blue-950/30 dark:text-blue-200 dark:hover:bg-blue-950/60',
        active: 'border-blue-600 bg-blue-600 text-white',
        chip: 'border-blue-200 bg-blue-100 text-blue-700 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300',
        price: 'text-blue-700 dark:text-blue-300',
    },
    six_piece: {
        label: '6 pieces',
        short: '6 pcs',
        hint: '6-piece pack',
        icon: '▮▮▮',
        pieces: 6,
        description: 'Semi-wholesale price. Every item in this cart is priced as a 6-piece pack.',
        panel: 'border-orange-300 bg-orange-50 text-orange-900 dark:border-orange-800 dark:bg-orange-950/40 dark:text-orange-100',
        soft: 'border-orange-200 bg-orange-50 text-orange-800 hover:bg-orange-100 dark:border-orange-800 dark:bg-orange-950/30 dark:text-orange-200 dark:hover:bg-orange-950/60',
        active: 'border-orange-600 bg-orange-600 text-white',
        chip: 'border-orange-200 bg-orange-100 text-orange-700 dark:border-orange-800 dark:bg-orange-950/60 dark:text-orange-300',
        price: 'text-orange-700 dark:text-orange-300',
    },
    carton: {
        label: 'Carton',
        short: 'Carton',
        hint: 'Full carton',
        icon: '▦',
        pieces: null,
        description: 'Wholesale price. Each carton line shows how many pieces it contains.',
        panel: 'border-violet-300 bg-violet-50 text-violet-900 dark:border-violet-800 dark:bg-violet-950/40 dark:text-violet-100',
        soft: 'border-violet-200 bg-violet-50 text-violet-800 hover:bg-violet-100 dark:border-violet-800 dark:bg-violet-950/30 dark:text-violet-200 dark:hover:bg-violet-950/60',
        active: 'border-violet-600 bg-violet-600 text-white',
        chip: 'border-violet-200 bg-violet-100 text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300',
        price: 'text-violet-700 dark:text-violet-300',
    },
};

/** "2 cartons", "3 pieces", "4 6-piece packs" - used in stock hints. */
const unitCountLabel = (unit, quantity) => {
    const count = Number(quantity) || 0;

    if (unit === 'carton') return `${count} carton${count === 1 ? '' : 's'}`;
    if (unit === 'piece') return `${count} piece${count === 1 ? '' : 's'}`;

    return `${count} ${unit === 'six_piece' ? '6-piece' : '3-piece'} pack${count === 1 ? '' : 's'}`;
};

const POS = () => {
    const { currencySymbol } = useSettings();
    const { user } = useAuth();
    const isMainStore = Boolean(user?.is_main_store);

    // The sale starts at the safest unit (one piece). If wholesale/pack pricing
    // is available for a product, the cashier can sell in that unit.
    const [saleMode, setSaleMode] = useState('piece');

    const saleModeUnit = (mode = saleMode) => (
        ['carton', 'six_piece', 'three_piece'].includes(mode) ? mode : 'piece'
    );

    const saleTypeForMode = (mode = saleMode) => {
        if (mode === 'carton') return 'wholesale';
        if (mode === 'six_piece' || mode === 'three_piece') return 'semi_wholesale';
        return 'retail';
    };

    const saleModeLabel = (mode = saleMode) => ({
        carton: 'carton',
        six_piece: '6 pieces',
        three_piece: '3 pieces',
        piece: '1 piece',
    }[mode] || mode);

    /**
     * A product can only be sold in a mode/unit whose price is actually set.
     * Legacy products use the wholesale price when sold in wholesale (carton) mode.
     */
    const supportsModeUnit = (product, mode = saleMode) => {
        if (!isCartonProduct(product)) {
            if (mode === 'carton') return Number(product.wholesale_price) > 0;
            return mode === 'piece';
        }

        if (mode === 'carton') return Number(product.carton_price) > 0;
        if (mode === 'six_piece') return Number(product.six_piece_price) > 0;
        if (mode === 'three_piece') return Number(product.three_piece_price) > 0;

        return true;
    };

    // A cart line keeps both prices: `selling_price` is the one being charged,
    // `retail_price` remembers the shelf price so switching mode can re-price it.
    // For legacy (non-carton-priced) products, wholesale mode charges the wholesale price.
    const unitPrice = (product, mode = saleMode) => {
        const wholesale = Number(product?.wholesale_price) || 0;
        const retail = Number(product?.retail_price ?? product?.selling_price) || 0;

        return mode === 'carton' && wholesale > 0 ? wholesale : retail;
    };

    /**
     * The catalogue price of a carton product's piece, 3-piece pack or carton.
     * Carton products carry their own explicit prices; the retail/wholesale
     * toggle only applies to legacy products.
     */
    const sellUnitPrice = (product, sellUnit, mode = saleMode) => {
        if (!isCartonProduct(product)) {
            return unitPrice(product, mode);
        }

        if (sellUnit === 'carton') {
            return Number(product.carton_price) || 0;
        }

        if (sellUnit === 'six_piece') {
            return Number(product.six_piece_price) || 0;
        }

        if (sellUnit === 'three_piece') {
            return Number(product.three_piece_price) || 0;
        }

        // A cart line carries the price of its current unit in `selling_price`,
        // so the original shelf price is kept in `retail_price`. Read that one
        // first or switching a 6-piece line back to 1 piece would charge the
        // 6-piece pack price for every piece.
        return Number(product.retail_price ?? product.selling_price) || 0;
    };

    /**
     * Whether this product has a real price for the requested unit.
     */
    const supportsSellUnit = (product, unit) => {
        if (!isCartonProduct(product)) return unit === 'piece';
        return Number(sellUnitPrice(product, unit, unit)) > 0;
    };

    /** Whether a non-carton product also has a wholesale price set. */
    const hasLegacyWholesale = (product) => (
        !isCartonProduct(product) && Number(product?.wholesale_price) > 0
    );

    const lineKeyFor = (product, sellUnit, priceTier = null) => (
        priceTier ? `${product.id}:${sellUnit}:${priceTier}` : `${product.id}:${sellUnit}`
    );

    const [products, setProducts] = useState([]);
    const [cart, setCart] = useState([]);
    const [search, setSearch] = useState('');
    const [searchResults, setSearchResults] = useState(null);
    const [searching, setSearching] = useState(false);
    const [productsRefresh, setProductsRefresh] = useState(0);
    const [barcode, setBarcode] = useState('');
    const [loading, setLoading] = useState(true);
    const [scanning, setScanning] = useState(false);
    const [customers, setCustomers] = useState([]);
    const [selectedCustomer, setSelectedCustomer] = useState(null);
    const [customerName, setCustomerName] = useState('');
    const [customerPhone, setCustomerPhone] = useState('');
    const [paymentMethod, setPaymentMethod] = useState('cash');
    const [paymentMode, setPaymentMode] = useState('full');
    const [amountPaid, setAmountPaid] = useState('');
    const [debtorName, setDebtorName] = useState('');
    const [debtorPhone, setDebtorPhone] = useState('');
    const [creditReason, setCreditReason] = useState('');
    const [promisedDate, setPromisedDate] = useState(() =>
        new Date(Date.now() + 7 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10)
    );
    const { toast } = useToast();

    const barcodeRef = useRef(null);
    const cartRef = useRef(null);
    const cur = (v) => formatCurrency(v, currencySymbol);
    const tierPrice = (v) => (Number(v) > 0 ? cur(v) : '—');

    const loadProducts = () => {
        api.get('/products', { params: { per_page: 200 } }).then(res => {
            const page = res.data?.data;
            const items = Array.isArray(page) ? page : (page?.data || []);
            setProducts(items);
        }).catch(() => {}).finally(() => setLoading(false));
    };

    const loadCustomers = () => {
        api.get('/customers', { params: { per_page: 200 } }).then(res => {
            const page = res.data?.data;
            const c = Array.isArray(page) ? page : (page?.data || []);
            setCustomers(c);
        }).catch(() => {});
    };

    useEffect(() => {
        loadProducts();
        loadCustomers();
    }, []);

    /**
     * Search the whole catalogue on the server as the cashier types.
     *
     * The grid only holds the first page of products, so a local filter would
     * never find a newly added item beyond that page. The server search is
     * debounced, and the local matches stay visible until its results arrive so
     * typing never feels stuck.
     */
    useEffect(() => {
        const term = search.trim();

        if (!term) {
            setSearchResults(null);
            setSearching(false);
            return;
        }

        setSearchResults(null);
        let cancelled = false;

        const timer = setTimeout(() => {
            setSearching(true);

            api.get('/products', { params: { search: term, per_page: 500 } })
                .then(res => {
                    if (cancelled) return;
                    const page = res.data?.data;
                    const items = Array.isArray(page) ? page : (page?.data || []);
                    setSearchResults(items);
                })
                .catch(() => {
                    if (!cancelled) setSearchResults([]);
                })
                .finally(() => {
                    if (!cancelled) setSearching(false);
                });
        }, 250);

        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    }, [search, productsRefresh]);

    // Auto-focus barcode input on mount, but don't steal focus from other inputs
    useEffect(() => {
        const isEditable = (el) => {
            if (!el || !(el instanceof Element)) return false;
            const tag = el.tagName;
            return tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA' || el.isContentEditable;
        };
        const focus = (target) => {
            // A unit picker or checkout review is open; keep the keyboard in
            // the dialog instead of pulling focus back to the barcode input.
            if (document.querySelector('[data-pos-modal="true"]')) return;
            if (!target || !isEditable(target)) barcodeRef.current?.focus();
        };
        focus();
        window.addEventListener('focus', focus);
        document.addEventListener('click', (e) => focus(e.target), true);
        return () => {
            window.removeEventListener('focus', focus);
            document.removeEventListener('click', focus, true);
        };
    }, []);

    const stockOf = (p) => p.current_stock ?? p.stock_quantity ?? 0;

    /** Pieces needed by a cart line, e.g. 2 cartons of 12 need 24 pieces. */
    const linePieces = (line) => (
        (Number(line.quantity) || 0) * (Number(line.pieces_per_unit) || 1)
    );

    /** Pieces of the same product already sitting in other cart lines. */
    const otherPiecesInCart = (line) => cart
        .filter(item => item.id === line.id && item.line_key !== line.line_key)
        .reduce((sum, item) => sum + linePieces(item), 0);

    /**
     * How many more selling units of this line still fit in the stock, taking
     * the same product's other cart lines (cartons/pieces) into account.
     */
    const maxUnitsFor = (productOrLine, sellUnit) => {
        const perUnit = piecesInSellUnit(productOrLine, sellUnit);
        const available = stockOf(productOrLine) - otherPiecesInCart(productOrLine);
        return Math.max(0, Math.floor(available / perUnit));
    };

    /**
     * Move every cart line into the requested selling unit without losing the
     * pieces already in the cart. This is a pure check: it returns the new
     * lines or a reason the switch would be unsafe. It never silently drops a
     * line, because dropping a line is how a cashier loses a sale.
     */
    const convertCartToMode = (lines, mode) => {
        const next = [];

        for (const line of lines) {
            if (isCartonProduct(line)) {
                const perUnit = piecesInSellUnit(line, mode);
                const price = sellUnitPrice(line, mode, mode);

                if (price <= 0) {
                    return { ok: false, reason: `${line.name} has no ${saleModeLabel(mode)} price.` };
                }

                const quantity = Math.floor(linePieces(line) / perUnit);

                if (quantity < 1) {
                    return {
                        ok: false,
                        reason: `${line.name} has fewer than one ${sellUnitLabel(mode)} in the cart.`,
                    };
                }

                const maxQty = Math.max(0, Math.floor(stockOf(line) / perUnit));

                if (maxQty < 1 || quantity > maxQty) {
                    return {
                        ok: false,
                        reason: `Not enough stock to sell ${line.name} as ${sellUnitLabel(mode)}.`,
                    };
                }

                const key = lineKeyFor(line, mode);
                const existing = next.find(item => item.line_key === key);

                if (existing) {
                    existing.quantity += quantity;
                    continue;
                }

                next.push({
                    ...line,
                    line_key: key,
                    sell_unit: mode,
                    pieces_per_unit: perUnit,
                    selling_price: price,
                    quantity,
                });

                continue;
            }

            // Plain products only have a piece price. They can join a retail
            // sale, or a wholesale sale when a wholesale price is available.
            if (mode === 'three_piece' || mode === 'six_piece') {
                return { ok: false, reason: `${line.name} is only sold by the piece.` };
            }

            if (mode === 'carton' && Number(line.wholesale_price ?? 0) <= 0) {
                return { ok: false, reason: `${line.name} has no wholesale price.` };
            }

            const key = lineKeyFor(line, 'piece');
            const existing = next.find(item => item.line_key === key);

            if (existing) {
                existing.quantity += Number(line.quantity) || 0;
                continue;
            }

            next.push({
                ...line,
                line_key: key,
                sell_unit: 'piece',
                pieces_per_unit: 1,
                selling_price: unitPrice(line, mode),
                quantity: Number(line.quantity) || 0,
            });
        }

        return { ok: true, lines: next };
    };

    /**
     * Change the sale type without losing the pieces already in the cart.
     * The switch is refused when any line has no price for the new unit or
     * does not hold enough pieces for one of the new units.
     */
    const changeSaleMode = (mode) => {
        if (mode === saleMode) return;

        const converted = convertCartToMode(cart, mode);

        if (!converted.ok) {
            toast({
                title: `Cannot switch to ${saleModeLabel(mode)}`,
                description: `${converted.reason} Remove that line or keep the current sale type.`,
                type: 'error',
            });
            return;
        }

        setSaleMode(mode);
        setCart(converted.lines);
        setCheckoutType(null);
    };

    const [unitPicker, setUnitPicker] = useState(null);

    const addToCart = (product, sellUnit = 'piece') => {
        if (!product) return false;

        const price = sellUnitPrice(product, sellUnit, sellUnit);
        const perUnit = piecesInSellUnit(product, sellUnit);
        const stock = stockOf(product);
        const lineKey = lineKeyFor(product, sellUnit);
        const existing = cart.find(c => c.line_key === lineKey);
        const otherPieces = cart
            .filter(c => c.id === product.id && c.line_key !== lineKey)
            .reduce((sum, c) => sum + linePieces(c), 0);
        const nextPieces = otherPieces + ((Number(existing?.quantity) || 0) + 1) * perUnit;

        if (nextPieces > stock) {
            const unitName = sellUnit === 'carton'
                ? `1 carton (${perUnit} pcs)`
                : sellUnit === 'six_piece'
                    ? '1 six-piece pack (6 pcs)'
                    : sellUnit === 'three_piece'
                        ? '1 three-piece pack (3 pcs)'
                        : '1 piece';
            toast({
                title: 'Not enough stock',
                description: `Cannot add ${unitName} of "${product.name}" — only ${stock} piece${stock === 1 ? '' : 's'} left.`,
                type: 'error',
            });
            return false;
        }

        if (existing) {
            setCart(cart.map(c => (
                c.line_key === lineKey ? { ...c, quantity: c.quantity + 1 } : c
            )));
            return true;
        }

        setCart([...cart, {
            ...product,
            line_key: lineKey,
            sell_unit: sellUnit,
            pieces_per_unit: perUnit,
            retail_price: Number(product.retail_price ?? product.selling_price) || 0,
            selling_price: price > 0 ? price : '',
            quantity: 1,
        }]);

        if (price <= 0) {
            toast({
                title: 'Enter price in cart',
                description: `${product.name} has no price set. Type the selling price directly in the cart.`,
                type: 'info',
            });
        }
        return true;
    };

    /**
     * Add a product in the unit the cashier explicitly chose in the picker.
     * Each cart line maintains its own unit, allowing mixed units (cartons,
     * packs and pieces) in the same cart.
     */
    const chooseProductUnit = (product, unit, priceTier = null) => {
        if (!product) return false;

        const isLegacyWholesaleTier = !isCartonProduct(product) && priceTier === 'wholesale';
        const resolvedUnit = isCartonProduct(product) ? unit : 'piece';
        const price = isLegacyWholesaleTier
            ? Number(product.wholesale_price) || 0
            : sellUnitPrice(product, resolvedUnit, resolvedUnit);
        const perUnit = piecesInSellUnit(product, resolvedUnit);
        const lineKey = lineKeyFor(product, resolvedUnit, isLegacyWholesaleTier ? 'wholesale' : null);
        const existing = cart.find(c => c.line_key === lineKey);
        const otherPieces = cart
            .filter(c => c.id === product.id && c.line_key !== lineKey)
            .reduce((sum, c) => sum + linePieces(c), 0);
        const nextPieces = otherPieces + ((Number(existing?.quantity) || 0) + 1) * perUnit;

        if (nextPieces > stockOf(product)) {
            toast({
                title: 'Not enough stock',
                description: `Cannot add ${sellUnitDescription({ ...product, sell_unit: resolvedUnit, quantity: 1, pieces_per_unit: perUnit })} of "${product.name}" — only ${stockOf(product)} piece${stockOf(product) === 1 ? '' : 's'} left.`,
                type: 'error',
            });
            return false;
        }

        let finalCart;

        if (existing) {
            finalCart = cart.map(c => (
                c.line_key === lineKey ? { ...c, quantity: Number(c.quantity) + 1 } : c
            ));
        } else {
            finalCart = [...cart, {
                ...product,
                line_key: lineKey,
                sell_unit: resolvedUnit,
                price_tier: isLegacyWholesaleTier ? 'wholesale' : 'retail',
                pieces_per_unit: perUnit,
                retail_price: Number(product.retail_price ?? product.selling_price) || 0,
                selling_price: price > 0 ? price : '',
                quantity: 1,
            }];
        }

        setCart(finalCart);
        setCheckoutType(null);
        setUnitPicker(null);
        const label = isLegacyWholesaleTier ? 'Wholesale' : sellUnitLabel(resolvedUnit);
        toast({
            title: 'Added',
            description: `${product.name} (${label}) added${price <= 0 ? ' — enter price in cart' : ''}`,
            type: price > 0 ? 'success' : 'info',
        });
        return true;
    };

    /**
     * A carton/pack product or a product with wholesale pricing opens the unit
     * picker so the manager or cashier explicitly chooses how it is sold.
     * A plain retail-only product is added straight away.
     */
    const chooseProduct = (product) => {
        if (!product) return;

        const stock = stockOf(product);

        if (stock <= 0) {
            toast({
                title: 'Out of stock',
                description: `${product.name} has no stock remaining.`,
                type: 'error',
            });
            return;
        }

        if (isCartonProduct(product) || hasLegacyWholesale(product)) {
            setUnitPicker(product);
            return;
        }

        addToCart(product, 'piece');
    };

    const handleBarcode = async () => {
        const code = barcode.trim();
        if (!code) return;
        setScanning(true);
        try {
            setBarcode('');
            const res = await api.get(`/products/barcode/${encodeURIComponent(code)}`);
            const p = res.data?.data;
            if (p) {
                if (stockOf(p) <= 0) {
                    toast({ title: 'Out of stock', description: `${p.name} has no stock remaining.`, type: 'error' });
                } else if (isCartonProduct(p) || hasLegacyWholesale(p)) {
                    // Scanning is still a product choice. A carton or wholesale
                    // product goes through the same picker as a product card.
                    setUnitPicker(p);
                } else {
                    const added = addToCart(p, 'piece');

                    if (added) {
                        toast({ title: 'Scanned', description: `${p.name} added`, type: 'success' });
                    }
                }
            } else {
                toast({ title: 'Not found', description: 'No product with that barcode', type: 'error' });
            }
        } catch (err) {
            if (err.response?.status === 404) {
                toast({ title: 'Not found', description: `No product with barcode "${code}"`, type: 'error' });
            } else {
                toast({ title: 'Error', description: 'Could not scan barcode', type: 'error' });
            }
        }
        setScanning(false);
        if (!document.querySelector('[data-pos-modal="true"]')) {
            barcodeRef.current?.focus();
        }
    };

    const updateQuantity = (lineKey, delta) => {
        setCart(cart.map(c => {
            if (c.line_key === lineKey) {
                const newQty = c.quantity + delta;
                if (newQty <= 0) return null;

                const perUnit = Number(c.pieces_per_unit) || 1;
                const otherPieces = otherPiecesInCart(c);
                if (otherPieces + newQty * perUnit > stockOf(c)) {
                    toast({
                        title: 'Max stock',
                        description: `Only ${stockOf(c)} pieces of ${c.name} available`,
                        type: 'error',
                    });
                    return c;
                }

                return { ...c, quantity: newQty };
            }
            return c;
        }).filter(Boolean));
    };

    const setExactQuantity = (lineKey, val) => {
        if (val === '') {
            setCart(cart.map(c => c.line_key === lineKey ? { ...c, quantity: '' } : c));
            return;
        }
        const qty = parseInt(val, 10);
        if (isNaN(qty)) return;
        setCart(cart.map(c => {
            if (c.line_key === lineKey) {
                const perUnit = Number(c.pieces_per_unit) || 1;
                const otherPieces = otherPiecesInCart(c);
                const maxUnits = Math.max(0, Math.floor((stockOf(c) - otherPieces) / perUnit));

                if (qty > maxUnits) {
                    toast({
                        title: 'Max stock reached',
                        description: `Only ${unitCountLabel(c.sell_unit, maxUnits)} of ${c.name} available`,
                        type: 'error',
                    });
                    return { ...c, quantity: Math.max(1, maxUnits) };
                }
                return { ...c, quantity: Math.max(1, qty) };
            }
            return c;
        }));
    };

    const updatePrice = (lineKey, val) => {
        setCart(cart.map(c => {
            if (c.line_key === lineKey) {
                return {
                    ...c,
                    selling_price: val === '' ? '' : Math.max(0, parseFloat(val) || 0),
                };
            }
            return c;
        }));
    };

    const [processing, setProcessing] = useState(false);
    const [completedSale, setCompletedSale] = useState(null);
    const [checkoutOpen, setCheckoutOpen] = useState(false);
    const [checkoutType, setCheckoutType] = useState(null);

    const removeFromCart = (lineKey) => setCart(cart.filter(c => c.line_key !== lineKey));
    const total = cart.reduce((sum, item) => sum + (parseFloat(item.selling_price || item.price || 0) * (Number(item.quantity) || 0)), 0);
    const totalPieces = cart.reduce((sum, item) => sum + linePieces(item), 0);

    const distinctSaleTypes = [...new Set(cart.map(c => {
        if (c.sell_unit === 'carton' || c.price_tier === 'wholesale') return 'wholesale';
        if (c.sell_unit === 'six_piece' || c.sell_unit === 'three_piece') return 'semi_wholesale';
        return 'retail';
    }))];
    const resolvedSaleType = distinctSaleTypes.length === 0
        ? 'retail'
        : distinctSaleTypes.length === 1
            ? distinctSaleTypes[0]
            : 'mixed';

    const saleTypeLabel = {
        retail: 'Retail (1 pc)',
        wholesale: 'Wholesale (Carton)',
        semi_wholesale: 'Semi-Wholesale (Packs)',
        mixed: 'Mixed Units (Packs & Pieces)',
    }[resolvedSaleType] || 'Retail';

    const openCheckout = () => {
        setCheckoutOpen(true);
    };

    const paidAmount = paymentMode === 'partial' ? (parseFloat(amountPaid) || 0) : total;
    const balance = Math.max(0, total - paidAmount);
    const isPartPayment = paymentMode === 'partial';
    const missingDebtorDetails = isPartPayment && (
        !debtorName.trim() || !debtorPhone.trim() || !creditReason.trim() || !promisedDate
    );
    const partPaymentBlocked = isPartPayment && (
        missingDebtorDetails || paidAmount <= 0 || paidAmount >= total
    );

    const selectCustomer = (value) => {
        const customer = customers.find(c => c.id == value) || null;
        setSelectedCustomer(customer);

        if (customer) {
            setCustomerName(customer.name || '');
            setCustomerPhone(customer.phone || '');
            setDebtorName(current => current || customer.name || '');
            setDebtorPhone(current => current || customer.phone || '');
        } else {
            setCustomerName('');
            setCustomerPhone('');
        }
    };

    const handleCustomerNameChange = (value) => {
        setCustomerName(value);
        const match = customers.find(
            c => (c.name || '').trim().toLowerCase() === value.trim().toLowerCase()
        ) || null;
        setSelectedCustomer(match);
        if (match) {
            setCustomerPhone(match.phone || '');
            setDebtorName(current => current || match.name || '');
            setDebtorPhone(current => current || match.phone || '');
        }
    };

    const processSale = async () => {
        if (cart.length === 0) return toast({ title: 'Empty cart', description: 'Add items first', type: 'error' });

        const unpricedLine = cart.find(line => Number(line.selling_price ?? line.price ?? 0) <= 0);

        if (unpricedLine) {
            return toast({
                title: 'Selling price not set',
                description: `${unpricedLine.name} has no selling price. Remove that line and set its price before completing this sale.`,
                type: 'error',
            });
        }

        if (partPaymentBlocked) {
            return toast({
                title: 'Debtor details required',
                description: 'State the reason, the customer name, the phone number and the promised payment date before completing the sale.',
                type: 'error',
            });
        }
        setProcessing(true);
        try {
            const saleData = {
                customer_id: selectedCustomer?.id || null,
                customer_name: !selectedCustomer && customerName.trim() ? customerName.trim() : null,
                customer_phone: customerPhone.trim() || null,
                sale_type: resolvedSaleType,
                items: cart.map(c => ({
                    product_id: c.id,
                    quantity: Number(c.quantity) || 1,
                    sell_unit: c.sell_unit || 'piece',
                    selling_price: parseFloat(c.selling_price || c.price || 0),
                    discount: 0,
                })),
                payments: [{
                    payment_method: paymentMethod,
                    amount: paidAmount,
                }],
                notes: '',
            };

            if (isPartPayment) {
                saleData.debtor_name = debtorName.trim();
                saleData.debtor_phone = debtorPhone.trim();
                saleData.credit_reason = creditReason.trim();
                saleData.promised_payment_date = promisedDate;
            }

            const res = await api.post('/sales', saleData);
            const createdSale = res.data?.data || res.data;
            setCompletedSale(createdSale);
            toast({
                title: 'Sale completed!',
                description: `Receipt: ${createdSale?.receipt_number || createdSale?.invoice_number || createdSale?.id || 'N/A'}`,
                type: 'success',
            });
            setCart([]);
            setSaleMode('piece');
            setSelectedCustomer(null);
            setCustomerName('');
            setCustomerPhone('');
            setPaymentMode('full');
            setAmountPaid('');
            setDebtorName('');
            setDebtorPhone('');
            setCreditReason('');
            setCheckoutOpen(false);
            setCheckoutType(null);
            loadProducts();
            loadCustomers();
            setProductsRefresh(value => value + 1);
        } catch (err) {
            const errs = err.response?.data?.errors || {};
            const firstErr = Object.values(errs)?.[0]?.[0];
            const msg = firstErr || err.response?.data?.message || err.response?.data?.error || 'Error processing sale';
            toast({
                title: 'Sale failed',
                description: msg,
                type: 'error',
            });
        } finally {
            setProcessing(false);
        }
    };

    const localMatches = products.filter(p =>
        (p.name || '').toLowerCase().includes(search.toLowerCase()) ||
        (p.sku || '').toLowerCase().includes(search.toLowerCase()) ||
        (p.barcode || '').toLowerCase().includes(search.toLowerCase())
    );

    // Server results include products outside the first page; until they
    // arrive, the local matches give instant feedback.
    const filtered = searchResults ?? (search.trim() ? localMatches : products);
    const activeUnitMeta = UNIT_META[saleMode] || UNIT_META.piece;

    return (
        <div className="flex flex-col lg:flex-row gap-3 h-auto pb-20 lg:pb-0 lg:h-[calc(100dvh-5.5rem)] lg:min-h-[520px] lg:overflow-hidden">
            {/* Products */}
            <div className="flex min-h-0 flex-1 flex-col min-w-0">
                {/* Search and barcode share one compact row so the product grid
                    gets the height instead of the controls. */}
                <div className="mb-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <div className="relative">
                        <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search products by name, SKU or barcode..."
                            className="w-full pl-10 pr-10 py-2 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:outline-none focus:ring-2 focus:ring-primary"
                        />
                        {searching && (
                            <Loader2 className="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-primary animate-spin" />
                        )}
                    </div>

                    <div className="flex items-center gap-2 rounded-lg border border-primary/25 bg-primary/5 px-3 py-1.5">
                        <ScanLine className="w-4 h-4 shrink-0 text-primary" />
                        <input
                            ref={barcodeRef}
                            type="text"
                            value={barcode}
                            onChange={(e) => setBarcode(e.target.value)}
                            onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); handleBarcode(); } }}
                            placeholder="Scan or type barcode, then Enter..."
                            className="w-full min-w-0 bg-transparent py-0.5 text-sm text-gray-900 placeholder:text-gray-500 focus:outline-none dark:text-white dark:placeholder:text-gray-400"
                        />
                        {scanning && <span className="text-xs text-primary animate-pulse shrink-0">Scanning...</span>}
                    </div>
                </div>

                <div className="grid grid-cols-2 content-start gap-2 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5 lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:pr-1">
                    {filtered.map(product => {
                        const stock = stockOf(product);
                        const isOos = stock <= 0;
                        const cartonProduct = isCartonProduct(product);
                        const legacyWholesale = hasLegacyWholesale(product);
                        const currentUnit = cartonProduct ? saleModeUnit() : 'piece';
                        const currentPrice = cartonProduct
                            ? sellUnitPrice(product, currentUnit, saleMode)
                            : unitPrice(product, saleMode);
                        const unsupportedMode = !cartonProduct && !supportsModeUnit(product);
                        const pricedUnits = cartonProduct
                            ? UNIT_ORDER.filter(unit => supportsSellUnit(product, unit))
                            : [];
                        const anyCartonUnitAvailable = cartonProduct
                            ? pricedUnits.some(unit => stock >= piecesInSellUnit(product, unit))
                            : stock > 0;
                        const cartonHasNoPrice = cartonProduct && pricedUnits.length === 0;
                        const noPrice = cartonProduct ? cartonHasNoPrice : currentPrice <= 0;
                        const unavailable = isOos || unsupportedMode || noPrice || (cartonProduct && !anyCartonUnitAvailable);
                        const statusText = isOos
                            ? 'Out of stock'
                            : unsupportedMode
                                ? 'Switch sale type to add'
                                : noPrice
                                    ? 'Set selling price first'
                                    : cartonProduct
                                        ? anyCartonUnitAvailable
                                            ? `Choose unit · ${stock} pcs`
                                            : 'Not enough stock for a priced unit'
                                        : `Stock: ${stock} pcs`;
                        const pricedTierSummary = cartonProduct
                            ? [
                                Number(product.selling_price) > 0 ? `1 pc ${cur(product.selling_price)}` : null,
                                Number(product.three_piece_price) > 0 ? `3 ${cur(product.three_piece_price)}` : null,
                                Number(product.six_piece_price) > 0 ? `6 ${cur(product.six_piece_price)}` : null,
                                Number(product.carton_price) > 0 ? `Ctn ${cur(product.carton_price)}` : null,
                            ].filter(Boolean).join(' · ')
                            : '';

                        return (
                            <div
                                key={product.id}
                                onClick={() => chooseProduct(product)}
                                className={`relative flex flex-col rounded-lg border bg-white p-2.5 transition-colors dark:bg-gray-800 ${
                                    unavailable
                                        ? 'border-amber-200 dark:border-amber-900 opacity-70 cursor-not-allowed'
                                        : 'border-gray-200 dark:border-gray-700 cursor-pointer hover:border-primary'
                                }`}
                            >
                                {unsupportedMode && (
                                    <span className="absolute top-1.5 right-1.5 rounded-full bg-amber-100 text-amber-700 text-[9px] font-semibold px-1.5 py-0.5 leading-none">
                                        switch sale type
                                    </span>
                                )}
                                {noPrice && !isOos && !unsupportedMode && (
                                    <span className="absolute top-1.5 right-1.5 rounded-full bg-amber-100 text-amber-700 text-[9px] font-semibold px-1.5 py-0.5 leading-none">
                                        no price
                                    </span>
                                )}
                                {!isOos && cartonProduct && !noPrice && !anyCartonUnitAvailable && (
                                    <span className="absolute top-1.5 right-1.5 rounded-full bg-amber-100 text-amber-700 text-[9px] font-semibold px-1.5 py-0.5 leading-none">
                                        no unit available
                                    </span>
                                )}
                                {cartonProduct && !unavailable && (
                                    <span className="absolute top-1.5 right-1.5 rounded-full bg-primary/10 text-primary text-[9px] font-semibold px-1.5 py-0.5 leading-none">
                                        {pricedUnits.length} unit{pricedUnits.length === 1 ? '' : 's'}
                                    </span>
                                )}
                                {legacyWholesale && !unavailable && (
                                    <span className="absolute top-1.5 right-1.5 rounded-full bg-violet-100 text-violet-700 text-[9px] font-semibold px-1.5 py-0.5 leading-none">
                                        Retail / Whls
                                    </span>
                                )}
                                <div className="flex min-w-0 items-start gap-2 pr-14">
                                    <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gray-100 dark:bg-gray-700">
                                        <Package className="w-4 h-4 text-gray-400" />
                                    </div>
                                    <div className="min-w-0">
                                        <p className="line-clamp-2 text-[13px] font-semibold leading-tight">{product.name}</p>
                                        <p className="mt-0.5 truncate text-[10px] text-gray-400">{product.sku || 'No SKU'}</p>
                                    </div>
                                </div>
                                <div className="mt-2 flex items-baseline justify-between gap-2">
                                    <p className={`font-bold ${currentPrice > 0 ? 'text-primary' : 'text-amber-600 text-sm'}`}>
                                        {currentPrice > 0 ? cur(currentPrice) : noPrice ? 'No price' : 'Choose unit'}
                                    </p>
                                    {cartonProduct && (
                                        <span className="text-[9px] font-semibold uppercase tracking-wide text-gray-400">
                                            per {sellUnitLabel(currentUnit)}
                                        </span>
                                    )}
                                </div>
                                {cartonProduct ? (
                                    <p className="mt-1 truncate text-[9.5px] leading-tight text-gray-500" title={pricedTierSummary || 'Unit prices are shown in the picker'}>
                                        {pricedTierSummary || 'No unit prices set'}
                                    </p>
                                ) : legacyWholesale ? (
                                    <p className="mt-1 truncate text-[9.5px] leading-tight text-gray-500">
                                        Retail {cur(product.selling_price)} · Whls {cur(product.wholesale_price)}
                                    </p>
                                ) : (
                                    <p className="mt-1 text-[9.5px] uppercase tracking-wide text-gray-400">
                                        Retail
                                    </p>
                                )}
                                <p className={`mt-auto pt-1 text-[10.5px] leading-tight ${isOos ? 'text-red-500' : unavailable ? 'text-amber-600' : 'text-gray-500'}`}>
                                    {statusText}
                                </p>
                            </div>
                        );
                    })}
                    {filtered.length === 0 && (
                        <p className="col-span-full text-center text-gray-500 py-8">
                            {searching ? 'Searching the full catalogue…' : 'No products found'}
                        </p>
                    )}
                </div>
            </div>

            {/* Cart */}
            <div ref={cartRef} className="scroll-mt-16 w-full lg:w-[clamp(20rem,30vw,28rem)] shrink-0 min-h-0 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg flex flex-col lg:h-full lg:overflow-hidden">
                <div className="shrink-0 px-3 py-2 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2 min-w-0">
                        <h2 className="font-semibold text-sm flex items-center gap-1.5 shrink-0">
                            <ShoppingCart className="w-4 h-4" /> Cart ({cart.length})
                        </h2>
                        <span className="truncate rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-bold text-primary">
                            {saleTypeLabel}
                        </span>
                    </div>
                    {cart.length > 0 && (
                        <button onClick={() => setCart([])} className="shrink-0 text-red-500 hover:text-red-600 text-xs font-medium">
                            Clear
                        </button>
                    )}
                </div>

                <div className="shrink-0 px-2.5 py-1.5 border-b border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-800/60">
                    <div className="grid grid-cols-5 gap-1.5">
                        <div className="relative col-span-3">
                            <User className="pointer-events-none absolute left-2 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400" />
                            <input
                                type="text"
                                list="pos-customers-list"
                                value={customerName}
                                onChange={(e) => handleCustomerNameChange(e.target.value)}
                                placeholder="Customer name (optional)"
                                className="w-full pl-7 pr-2 py-1 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white text-xs focus:outline-none focus:ring-1 focus:ring-primary"
                            />
                        </div>
                        <input
                            type="tel"
                            value={customerPhone}
                            onChange={(e) => setCustomerPhone(e.target.value)}
                            placeholder="Phone"
                            className="col-span-2 w-full px-2 py-1 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white text-xs focus:outline-none focus:ring-1 focus:ring-primary"
                        />
                    </div>
                    <datalist id="pos-customers-list">
                        {customers.map(c => <option key={c.id} value={c.name} />)}
                    </datalist>
                </div>

                <div className="flex-auto min-h-[240px] lg:min-h-[150px] overflow-y-auto p-2.5 space-y-2">
                    {cart.length === 0 && <p className="text-center text-gray-400 py-8">Cart is empty</p>}
                    {cart.map(item => (
                        <div key={item.line_key || item.id} className="p-2 bg-gray-50 dark:bg-gray-700/50 rounded-lg space-y-1.5 border border-gray-100 dark:border-gray-700">
                            <div className="flex items-center gap-1.5">
                                <p className="min-w-0 flex-1 truncate text-xs font-semibold text-gray-900 dark:text-white">{item.name}</p>
                                <span title={sellUnitDescription(item)} className={`shrink-0 rounded-full border px-1.5 py-0 text-[9px] font-semibold ${
                                    item.price_tier === 'wholesale'
                                        ? UNIT_META.carton.chip
                                        : (UNIT_META[item.sell_unit] || UNIT_META.piece).chip
                                }`}>
                                    {item.price_tier === 'wholesale' ? 'Whls' : (UNIT_META[item.sell_unit] || UNIT_META.piece).short}
                                </span>
                                <button onClick={() => removeFromCart(item.line_key)} className="shrink-0 text-red-500 hover:text-red-700 p-0.5" title="Remove line">
                                    <Trash2 className="w-3.5 h-3.5" />
                                </button>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-1.5 sm:gap-2">
                                <div className="flex items-center gap-1">
                                    <button onClick={() => updateQuantity(item.line_key, -1)} className="p-1 rounded bg-gray-200 dark:bg-gray-600 hover:bg-gray-300 dark:hover:bg-gray-500 transition-colors">
                                        <Minus className="w-3 h-3" />
                                    </button>
                                    <input
                                        type="number"
                                        min="1"
                                        max={maxUnitsFor(item, item.sell_unit)}
                                        value={item.quantity}
                                        onChange={(e) => setExactQuantity(item.line_key, e.target.value)}
                                        onBlur={(e) => {
                                            const val = parseInt(e.target.value, 10);
                                            if (!val || val <= 0) setExactQuantity(item.line_key, 1);
                                        }}
                                        className="w-9 sm:w-10 text-center text-xs font-bold border border-gray-300 dark:border-gray-600 rounded bg-white dark:bg-gray-800 text-gray-900 dark:text-white py-0.5 focus:outline-none focus:ring-1 focus:ring-primary shadow-inner"
                                    />
                                    <button onClick={() => updateQuantity(item.line_key, 1)} className="p-1 rounded bg-gray-200 dark:bg-gray-600 hover:bg-gray-300 dark:hover:bg-gray-500 transition-colors">
                                        <Plus className="w-3 h-3" />
                                    </button>
                                </div>

                                <div className="flex items-center gap-1">
                                    <span className="text-[10px] text-gray-400 font-medium">@</span>
                                    <input
                                        type="number"
                                        step="any"
                                        min="0"
                                        value={item.selling_price ?? ''}
                                        onChange={(e) => updatePrice(item.line_key, e.target.value)}
                                        placeholder="Price"
                                        title={`Selling price per ${sellUnitLabel(item.sell_unit)}`}
                                        className="w-16 sm:w-20 text-right text-xs font-bold border border-gray-300 dark:border-gray-600 rounded bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-1.5 py-0.5 focus:outline-none focus:ring-1 focus:ring-primary shadow-inner"
                                    />
                                </div>

                                <p className="text-xs font-bold text-gray-900 dark:text-white text-right min-w-[64px] sm:min-w-[78px] tnum">
                                    {cur((parseFloat(item.selling_price) || 0) * (Number(item.quantity) || 0))}
                                </p>
                            </div>
                        </div>
                    ))}
                </div>

                <div className="shrink-0 p-2.5 border-t border-gray-200 dark:border-gray-700 space-y-2">
                    <div className="flex items-baseline justify-between gap-2">
                        <div>
                            <span className="text-sm font-bold">Total</span>
                            <span className="ml-2 text-[11px] text-gray-500">
                                ({totalPieces} pc{totalPieces === 1 ? '' : 's'})
                            </span>
                        </div>
                        <span className="text-lg font-extrabold tnum">{cur(total)}</span>
                    </div>

                    {isMainStore ? (
                        <div className="space-y-1.5">
                            <div className="grid grid-cols-2 gap-1.5">
                                <button
                                    type="button"
                                    onClick={() => setPaymentMode('full')}
                                    className={`px-2.5 py-1 rounded-lg text-xs font-medium border transition-colors ${
                                        paymentMode === 'full'
                                            ? 'bg-primary text-white border-primary'
                                            : 'bg-white dark:bg-gray-700 border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-600'
                                    }`}
                                >
                                    Paid in full
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setPaymentMode('partial')}
                                    className={`px-2.5 py-1 rounded-lg text-xs font-medium border transition-colors ${
                                        paymentMode === 'partial'
                                            ? 'bg-amber-500 text-white border-amber-500'
                                            : 'bg-white dark:bg-gray-700 border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-600'
                                    }`}
                                >
                                    Part payment
                                </button>
                            </div>

                            {isPartPayment && (
                                <div className="max-h-[28vh] space-y-2 overflow-y-auto rounded-lg border border-amber-200 bg-amber-50/70 p-2.5">
                                    <p className="text-xs text-amber-900">
                                        Main store part payment — the balance is settled later when the customer promised.
                                    </p>

                                    <div>
                                        <label className="block text-xs font-semibold text-gray-700 mb-1">Amount paid now *</label>
                                        <input
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            value={amountPaid}
                                            onChange={(e) => setAmountPaid(e.target.value)}
                                            placeholder={String(total)}
                                            className="w-full px-2.5 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-amber-500"
                                        />
                                        <p className="mt-1 text-xs text-gray-600">
                                            Balance to settle later: <span className="font-semibold">{cur(balance)}</span>
                                        </p>
                                    </div>

                                    <div>
                                        <label className="block text-xs font-semibold text-gray-700 mb-1">Customer name *</label>
                                        <input
                                            type="text"
                                            value={debtorName}
                                            onChange={(e) => setDebtorName(e.target.value)}
                                            placeholder="Name of the debtor"
                                            className="w-full px-2.5 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-amber-500"
                                        />
                                    </div>

                                    <div>
                                        <label className="block text-xs font-semibold text-gray-700 mb-1">Phone number *</label>
                                        <input
                                            type="tel"
                                            value={debtorPhone}
                                            onChange={(e) => setDebtorPhone(e.target.value)}
                                            placeholder="Phone number of the debtor"
                                            className="w-full px-2.5 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-amber-500"
                                        />
                                    </div>

                                    <div>
                                        <label className="block text-xs font-semibold text-gray-700 mb-1">Reason for part payment *</label>
                                        <textarea
                                            rows={2}
                                            value={creditReason}
                                            onChange={(e) => setCreditReason(e.target.value)}
                                            placeholder="Why is the balance being settled later?"
                                            className="w-full px-2.5 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-amber-500 resize-y"
                                        />
                                    </div>

                                    <div>
                                        <label className="block text-xs font-semibold text-gray-700 mb-1">Promised payment date *</label>
                                        <input
                                            type="date"
                                            value={promisedDate}
                                            onChange={(e) => setPromisedDate(e.target.value)}
                                            className="w-full px-2.5 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-amber-500"
                                        />
                                    </div>
                                </div>
                            )}
                        </div>
                    ) : (
                        <p className="text-[11px] text-gray-500 truncate">
                            Full payment only at this branch.
                        </p>
                    )}

                    <div className="flex flex-wrap items-center gap-2">
                        <select value={paymentMethod} onChange={(e) => setPaymentMethod(e.target.value)} className="w-28 sm:w-32 shrink-0 px-2.5 py-2 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs font-medium">
                            <option value="cash">Cash</option>
                            <option value="moniepoint">Moniepoint</option>
                            <option value="kuda">Kuda</option>
                            <option value="opay">OPay</option>
                            <option value="palmpay">PalmPay</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="card">Card</option>
                            <option value="pos">POS Terminal</option>
                            <option value="cheque">Cheque</option>
                            <option value="other">Other</option>
                        </select>
                        <button onClick={openCheckout} disabled={cart.length === 0 || processing || partPaymentBlocked} className="min-w-[150px] flex-1 btn-primary py-2 text-xs sm:text-sm flex items-center justify-center gap-1.5 disabled:opacity-50">
                            {processing ? <span className="animate-spin text-base">⏳</span> : <CreditCard className="w-4 h-4 shrink-0" />}
                            <span className="truncate">{processing ? 'Processing...' : 'Review & Complete'}</span>
                        </button>
                    </div>
                    {isPartPayment && partPaymentBlocked && (
                        <p className="text-xs text-red-600 dark:text-red-400">
                            Complete the debtor details and the amount paid before the sale can be completed.
                        </p>
                    )}
                </div>
            </div>

            {/* Per-product unit picker — the cashier must choose how the item
                leaves the shelf before it enters the cart. The choice sets the
                whole cart's sale type so the server snapshot and receipt agree. */}
            {unitPicker && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/60 p-4 backdrop-blur-sm"
                    data-pos-modal="true"
                    onClick={(e) => { if (e.target === e.currentTarget) setUnitPicker(null); }}
                >
                    <div className="my-8 w-full max-w-lg overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-2xl dark:border-gray-800 dark:bg-gray-900">
                        <div className="bg-gradient-to-r from-[#8E1D33] to-[#E8850C] p-4 text-white">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <h2 className="flex items-center gap-2 text-base font-bold">
                                        <Package className="h-5 w-5 shrink-0" /> How is it leaving the shelf?
                                    </h2>
                                    <p className="mt-0.5 truncate text-sm font-semibold">{unitPicker.name}</p>
                                    <p className="mt-0.5 text-xs text-white/85">
                                        {stockOf(unitPicker)} {isCartonProduct(unitPicker) ? 'pieces' : (unitPicker.unit || 'pcs')} in stock
                                        {isCartonProduct(unitPicker) ? ` · ${Number(unitPicker.pieces_per_carton) || 0} pieces per carton` : ''}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setUnitPicker(null)}
                                    className="rounded-lg p-1 text-white/80 hover:bg-white/15 hover:text-white"
                                    aria-label="Close unit picker"
                                >
                                    <X className="h-5 w-5" />
                                </button>
                            </div>
                        </div>

                        <div className="max-h-[65vh] space-y-2 overflow-y-auto p-4">
                            {isCartonProduct(unitPicker) ? UNIT_ORDER.map(unit => {
                                const meta = UNIT_META[unit];
                                const price = sellUnitPrice(unitPicker, unit, unit);
                                const available = maxUnitsFor(unitPicker, unit);
                                const supported = supportsSellUnit(unitPicker, unit);
                                const disabled = !supported || price <= 0 || available < 1;
                                const reason = !supported || price <= 0
                                    ? `No ${meta.short} price`
                                    : available < 1
                                        ? 'Not enough stock'
                                        : `${unitCountLabel(unit, available)} available`;
                                const active = false;

                                return (
                                    <button
                                        key={unit}
                                        type="button"
                                        onClick={() => chooseProductUnit(unitPicker, unit)}
                                        disabled={disabled}
                                        className={`flex w-full items-center justify-between gap-3 rounded-xl border-2 px-3 py-3 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-40 ${
                                            active ? meta.active : meta.soft
                                        }`}
                                    >
                                        <span className="min-w-0">
                                            <span className="flex flex-wrap items-center gap-2">
                                                <span className="text-xs font-black">{meta.icon}</span>
                                                <span className="text-sm font-bold">
                                                    {meta.label}{unit === 'carton' ? ` (${Number(unitPicker.pieces_per_carton) || 0} pcs)` : ''}
                                                </span>
                                                {active && (
                                                    <span className="rounded-full bg-white/20 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide">
                                                        Current
                                                    </span>
                                                )}
                                            </span>
                                            <span className={`mt-0.5 block text-[11px] ${active ? 'text-white/80' : 'text-gray-500 dark:text-gray-400'}`}>
                                                {meta.hint} · {reason}
                                            </span>
                                        </span>
                                        <span className="shrink-0 text-right">
                                            <span className={`block text-sm font-bold ${active ? 'text-white' : meta.price}`}>
                                                {price > 0 ? cur(price) : '—'}
                                            </span>
                                            <span className={`block text-[9px] ${active ? 'text-white/80' : 'text-gray-400'}`}>
                                                per {sellUnitLabel(unit)}
                                            </span>
                                        </span>
                                    </button>
                                );
                            }) : [
                                {
                                    key: 'retail',
                                    label: 'Retail price',
                                    hint: `Standard ${unitPicker.unit || 'piece'} price`,
                                    price: Number(unitPicker.selling_price) || 0,
                                    meta: UNIT_META.piece,
                                },
                                {
                                    key: 'wholesale',
                                    label: 'Wholesale price',
                                    hint: `Bulk / wholesale ${unitPicker.unit || 'piece'} price`,
                                    price: Number(unitPicker.wholesale_price) || 0,
                                    meta: UNIT_META.carton,
                                },
                            ].map(option => {
                                const available = maxUnitsFor(unitPicker, 'piece');
                                const disabled = option.price <= 0 || available < 1;

                                return (
                                    <button
                                        key={option.key}
                                        type="button"
                                        onClick={() => chooseProductUnit(unitPicker, 'piece', option.key)}
                                        disabled={disabled}
                                        className={`flex w-full items-center justify-between gap-3 rounded-xl border-2 px-3 py-3 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-40 ${option.meta.soft}`}
                                    >
                                        <span className="min-w-0">
                                            <span className="flex flex-wrap items-center gap-2">
                                                <span className="text-xs font-black">{option.meta.icon}</span>
                                                <span className="text-sm font-bold">{option.label}</span>
                                            </span>
                                            <span className="mt-0.5 block text-[11px] text-gray-500 dark:text-gray-400">
                                                {option.hint} · {available < 1 ? 'Not enough stock' : `${available} available`}
                                            </span>
                                        </span>
                                        <span className="shrink-0 text-right">
                                            <span className={`block text-sm font-bold ${option.meta.price}`}>
                                                {option.price > 0 ? cur(option.price) : '—'}
                                            </span>
                                            <span className="block text-[9px] text-gray-400">
                                                per {unitPicker.unit || 'piece'}
                                            </span>
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        <div className="space-y-2 border-t border-gray-100 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-800">
                            <p className="text-[11px] leading-snug text-gray-600 dark:text-gray-300">
                                <strong>Bulk units are not pieces.</strong> A carton, a 6-piece pack and a 3-piece pack each contain multiple pieces.
                            </p>
                            <p className="text-[11px] leading-snug text-gray-500">
                                You can freely mix cartons, packs (3 or 6 pcs) and single pieces on the same receipt.
                            </p>
                            <button type="button" onClick={() => setUnitPicker(null)} className="btn-secondary w-full py-2.5 text-sm">
                                Cancel
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Final review — keep the header, totals and actions pinned so the
                items list gets full vertical space even with many lines. */}
            {checkoutOpen && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-2 sm:p-4 backdrop-blur-sm"
                    data-pos-modal="true"
                    onClick={(e) => {
                        if (e.target === e.currentTarget) {
                            setCheckoutOpen(false);
                            setCheckoutType(null);
                        }
                    }}
                >
                    <div className="flex max-h-[92dvh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-2xl dark:border-gray-800 dark:bg-gray-900">
                        <div className="shrink-0 bg-gradient-to-r from-[#8E1D33] to-[#E8850C] px-4 py-3 sm:px-5 sm:py-3.5 text-white">
                            <div className="flex items-start justify-between gap-2 sm:gap-3">
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-1.5 sm:gap-2">
                                        <h2 className="flex items-center gap-1.5 sm:gap-2 text-sm sm:text-base font-bold">
                                            <CheckCircle className="h-4 w-4 sm:h-5 sm:w-5 shrink-0" /> Confirm before you take money
                                        </h2>
                                        <span className="rounded-full bg-white/20 px-2 py-0.5 text-[10px] sm:text-[11px] font-semibold">
                                            {saleTypeLabel} · {cart.length} line{cart.length === 1 ? '' : 's'}
                                        </span>
                                    </div>
                                    <p className="mt-0.5 text-[11px] sm:text-xs text-white/85">
                                        Check every quantity and unit — a carton is not a bottle.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => { setCheckoutOpen(false); setCheckoutType(null); }}
                                    className="rounded-lg p-1 text-white/80 hover:bg-white/15 hover:text-white shrink-0"
                                    aria-label="Close sale review"
                                >
                                    <X className="h-5 w-5" />
                                </button>
                            </div>
                        </div>

                        <div className="shrink-0 border-b border-gray-200 bg-gray-50 px-4 py-2 sm:px-5 sm:py-2.5 dark:border-gray-800 dark:bg-gray-800/60">
                            <div className="flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-2">
                                <span className="text-[10px] sm:text-[11px] font-bold uppercase tracking-wide text-gray-600 dark:text-gray-300 shrink-0">
                                    Customer (optional)
                                </span>
                                <div className="grid flex-1 grid-cols-2 gap-2">
                                    <input
                                        type="text"
                                        list="pos-customers-list"
                                        value={customerName}
                                        onChange={(e) => handleCustomerNameChange(e.target.value)}
                                        placeholder="Walk-in Customer"
                                        className="w-full px-2.5 sm:px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-primary"
                                    />
                                    <input
                                        type="tel"
                                        value={customerPhone}
                                        onChange={(e) => setCustomerPhone(e.target.value)}
                                        placeholder="Phone (optional)"
                                        className="w-full px-2.5 sm:px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-primary"
                                    />
                                </div>
                            </div>
                        </div>

                        <div className="flex-auto min-h-0 overflow-y-auto px-4 sm:px-5 py-2.5 sm:py-3 divide-y divide-gray-100 dark:divide-gray-800">
                            {cart.map((item, idx) => {
                                const price = parseFloat(item.selling_price || item.price || 0);
                                const qty = Number(item.quantity) || 0;
                                const meta = UNIT_META[item.sell_unit] || UNIT_META.piece;

                                return (
                                    <div key={item.line_key || item.id} className="flex items-center justify-between gap-2.5 sm:gap-3 py-2 first:pt-0.5 last:pb-0.5">
                                        <div className="flex items-start gap-2 min-w-0 flex-1">
                                            <span className="mt-0.5 text-[11px] font-bold text-gray-400 tabular-nums shrink-0">{idx + 1}.</span>
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-xs sm:text-sm font-semibold text-gray-900 dark:text-white">{item.name}</p>
                                                <div className="mt-0.5 flex flex-wrap items-center gap-1.5">
                                                    <span className={`inline-flex items-center rounded-full border px-1.5 py-0 text-[10px] font-semibold ${meta.chip}`}>
                                                        {meta.short}
                                                    </span>
                                                    <span className="text-[11px] sm:text-xs text-gray-500">
                                                        {sellUnitDescription(item)} @ {cur(price)} per {sellUnitLabel(item.sell_unit)}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                        <p className="shrink-0 text-xs sm:text-sm font-bold tnum text-gray-900 dark:text-white">{cur(price * qty)}</p>
                                    </div>
                                );
                            })}
                        </div>

                        <div className="shrink-0 border-t border-gray-200 bg-gray-50/80 px-4 py-2.5 sm:px-5 sm:py-3 dark:border-gray-800 dark:bg-gray-800/70">
                            <div className="flex items-baseline justify-between gap-3">
                                <div>
                                    <span className="text-sm font-bold text-gray-900 dark:text-white">Total</span>
                                    <span className="ml-2 text-xs text-gray-500">
                                        {totalPieces} piece{totalPieces === 1 ? '' : 's'} · {cart.length} line{cart.length === 1 ? '' : 's'}
                                    </span>
                                </div>
                                <span className="text-lg sm:text-xl font-extrabold tnum text-gray-900 dark:text-white">{cur(total)}</span>
                            </div>
                            {isPartPayment ? (
                                <p className="mt-1 text-xs font-medium text-amber-700 dark:text-amber-400">
                                    Part payment — paid {cur(Number(amountPaid) || 0)} now, balance {cur(Math.max(0, total - (Number(amountPaid) || 0)))}
                                </p>
                            ) : (
                                <p className="mt-0.5 text-xs capitalize text-emerald-700 dark:text-emerald-400">
                                    ✓ {String(paymentMethod).replace(/_/g, ' ')} · paid in full
                                </p>
                            )}
                        </div>

                        <div className="shrink-0 flex gap-2 sm:gap-2.5 border-t border-gray-200 bg-white px-4 py-3 sm:px-5 sm:py-3.5 dark:border-gray-800 dark:bg-gray-900">
                            <button
                                onClick={() => setCheckoutOpen(false)}
                                className="flex-1 btn-secondary px-2.5 sm:px-4 py-2.5 text-xs sm:text-sm"
                            >
                                Back &amp; fix
                            </button>
                            <button
                                onClick={() => {
                                    setCheckoutOpen(false);
                                    processSale();
                                }}
                                disabled={processing || cart.length === 0}
                                className="flex flex-1 items-center justify-center gap-1.5 sm:gap-2 btn-primary px-2.5 sm:px-4 py-2.5 text-xs sm:text-sm font-bold disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <CheckCircle className="h-4 w-4 shrink-0" /> Confirm &amp; Complete
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Sticky Mobile/Tablet Cart Bar so cashiers on phones don't scroll past 50+ products to checkout */}
            <div className="lg:hidden fixed bottom-0 inset-x-0 z-30 border-t border-gray-200 dark:border-gray-700 bg-white/95 dark:bg-gray-900/95 backdrop-blur-md px-3 py-2.5 shadow-[0_-4px_16px_rgba(0,0,0,0.08)]">
                <div className="flex items-center justify-between gap-3 max-w-2xl mx-auto">
                    <div className="min-w-0">
                        <p className="text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                            Cart ({cart.length} line{cart.length === 1 ? '' : 's'} · {totalPieces} pc{totalPieces === 1 ? '' : 's'})
                        </p>
                        <p className="text-base font-extrabold text-gray-900 dark:text-white tnum truncate">
                            {cur(total)}
                        </p>
                    </div>
                    <div className="flex items-center gap-2 shrink-0">
                        <button
                            type="button"
                            onClick={() => cartRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })}
                            className="btn-secondary py-2 px-3 text-xs font-semibold"
                        >
                            View Cart
                        </button>
                        <button
                            type="button"
                            onClick={openCheckout}
                            disabled={cart.length === 0 || processing || partPaymentBlocked}
                            className="btn-primary py-2 px-3.5 text-xs font-bold flex items-center gap-1.5 disabled:opacity-50"
                        >
                            <ShoppingCart className="w-4 h-4" /> Checkout
                        </button>
                    </div>
                </div>
            </div>

            {/* Receipt Modal Popup */}
            {completedSale && (
                <ReceiptModal
                    sale={completedSale}
                    onClose={() => setCompletedSale(null)}
                    onNewSale={() => {
                        setCompletedSale(null);
                        setCart([]);
                    }}
                />
            )}
        </div>
    );
};

export default POS;
