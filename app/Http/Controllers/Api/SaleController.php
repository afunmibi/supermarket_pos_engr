<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ExportsData;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\User;
use App\Notifications\SaleActivityNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SaleController extends Controller
{
    use ExportsData;

    public function export(Request $request): Response|StreamedResponse
    {
        $user = $request->user();
        $query = $this->salesQueryFor($user, $request->filled('branch_id') ? (int) $request->branch_id : null)
            ->with(['customer:id,name,phone', 'cashier:id,name', 'branch:id,name,is_default,address,phone,email,receipt_paper', 'payments']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('receipt_number', 'like', "%{$search}%")
                    ->orWhere('debtor_name', 'like', "%{$search}%")
                    ->orWhere('debtor_phone', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('payment_status')) {
            if ($request->payment_status === 'owing') {
                $query->whereIn('payment_status', ['partial', 'credit'])
                    ->where('balance', '>', 0);
            } else {
                $query->where('payment_status', $request->payment_status);
            }
        }

        $sales = $query->orderBy('created_at', 'desc')->get();
        $currency = $user->business?->currency_symbol ?: '₦';

        $export = [
            'title' => 'Sales',
            'sections' => [
                [
                    'heading' => 'Sales',
                    'columns' => ['Date', 'Invoice', 'Receipt', 'Cashier', 'Customer', 'Status', 'Paid', 'Balance', 'Method'],
                    'rows' => $sales->map(function ($s) use ($currency) {
                        $methods = $s->payments->pluck('payment_method')->unique()->map(fn ($m) => ucfirst(str_replace('_', ' ', (string) $m)))->join(', ');

                        return [
                            (string) $s->sale_date,
                            (string) $s->invoice_number,
                            $s->receipt_number ?? '—',
                            $s->cashier?->name ?? ($s->cashier_name ?? '—'),
                            $s->customer?->name ?? 'Walk-in Customer',
                            (string) $s->status,
                            $currency.number_format((float) $s->amount_paid, 2),
                            $currency.number_format((float) $s->balance, 2),
                            $methods ?: '—',
                        ];
                    })->all(),
                    'totals' => [
                        'Total', '', '', '', '', '',
                        $currency.number_format((float) $sales->sum('amount_paid'), 2),
                        $currency.number_format((float) $sales->sum('balance'), 2),
                        '',
                    ],
                ],
            ],
        ];

        return $this->respondExport($request, $export);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $query = $this->salesQueryFor($user, $request->filled('branch_id') ? (int) $request->branch_id : null)
                ->with([
                    'customer:id,name,phone',
                    'cashier:id,name',
                    'branch:id,name,is_default,address,phone,email,receipt_paper',
                    'items.product:id,name,sku',
                    'payments',
                ]);

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('invoice_number', 'like', "%{$search}%")
                        ->orWhere('receipt_number', 'like', "%{$search}%")
                        ->orWhere('debtor_name', 'like', "%{$search}%")
                        ->orWhere('debtor_phone', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($cq) use ($search) {
                            $cq->where('name', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%");
                        });
                });
            }

            if ($request->filled('customer_id')) {
                $query->where('customer_id', $request->customer_id);
            }

            if ($request->filled('user_id')) {
                $query->where('user_id', $request->user_id);
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('payment_status')) {
                if ($request->payment_status === 'owing') {
                    $query->whereIn('payment_status', ['partial', 'credit'])
                        ->where('balance', '>', 0);
                } else {
                    $query->where('payment_status', $request->payment_status);
                }
            }

            if ($request->filled('date_from')) {
                $query->where('sale_date', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $query->where('sale_date', '<=', $request->date_to.' 23:59:59');
            }

            $sales = $query->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Sales retrieved successfully.',
                'data' => $sales,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve sales.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'customer_id' => 'nullable|exists:customers,id',
                'customer_name' => 'nullable|string|max:255',
                'customer_phone' => 'nullable|string|max:50',
                // Outlets may sell in wholesale (full carton), semi-wholesale
                // (3 or 6 pieces), retail (1 piece), or mixed units whenever
                // the product has prices set for those units.
                'sale_type' => 'nullable|in:wholesale,semi_wholesale,retail,mixed',
                'price_mode' => 'nullable|in:retail,wholesale',
                'items' => 'required|array|min:1',
                'items.*.product_id' => 'required|exists:products,id',
                'items.*.product_variation_id' => 'nullable|exists:product_variations,id',
                'items.*.quantity' => 'required|integer|min:1',
                'items.*.sell_unit' => 'nullable|in:piece,three_piece,six_piece,carton',
                'items.*.selling_price' => 'nullable|numeric|min:0',
                'items.*.discount' => 'nullable|numeric|min:0',
                'payments' => 'required|array|min:1',
                'payments.*.payment_method' => 'required|string|in:cash,bank_transfer,card,pos,cheque,moniepoint,kuda,opay,palmpay,other',
                'payments.*.amount' => 'required|numeric|min:0.01',
                'payments.*.reference' => 'nullable|string|max:255',
                'discount' => 'nullable|numeric|min:0',
                'notes' => 'nullable|string|max:1000',
                'debtor_name' => 'nullable|string|max:255',
                'debtor_phone' => 'nullable|string|max:50',
                'credit_reason' => 'nullable|string|max:1000',
                'promised_payment_date' => 'nullable|date',
            ]);

            $user = $request->user();

            $saleType = $this->resolveSaleType($validated, $user);

            $resolvedCustomerId = $validated['customer_id'] ?? null;

            if ($resolvedCustomerId !== null) {
                $customer = $this->findCustomerForSale((int) $resolvedCustomerId, $user);

                if (! $customer) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Customer not found.',
                    ], 404);
                }

                if (! blank($validated['customer_phone'] ?? null) && blank($customer->phone)) {
                    $customer->update(['phone' => trim((string) $validated['customer_phone'])]);
                }
            } elseif (! blank($validated['customer_name'] ?? null)) {
                $typedName = trim((string) $validated['customer_name']);
                $typedPhone = ! blank($validated['customer_phone'] ?? null)
                    ? trim((string) $validated['customer_phone'])
                    : null;

                $existingCustomer = Customer::where('business_id', $user->business_id)
                    ->where('branch_id', $user->branch_id)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($typedName)])
                    ->first();

                if ($existingCustomer) {
                    if ($typedPhone && blank($existingCustomer->phone)) {
                        $existingCustomer->update(['phone' => $typedPhone]);
                    }
                    $resolvedCustomerId = $existingCustomer->id;
                } else {
                    $newCustomer = Customer::create([
                        'business_id' => $user->business_id,
                        'branch_id' => $user->branch_id,
                        'name' => $typedName,
                        'phone' => $typedPhone,
                        'type' => 'walk_in',
                        'status' => 'active',
                    ]);
                    $resolvedCustomerId = $newCustomer->id;
                }
            }

            $business = $user->business;

            $foreignProduct = $this->findForeignBranchProduct($validated['items'], $user);

            if ($foreignProduct) {
                return response()->json([
                    'success' => false,
                    'message' => "Product \"{$foreignProduct->name}\" belongs to another branch. Stock can only be sold from the branch that holds it.",
                ], 422);
            }

            $sale = DB::transaction(function () use ($validated, $user, $business, $saleType, $resolvedCustomerId) {
                $subtotal = 0;
                $totalCost = 0;
                $totalItemDiscount = 0;

                $calculatedItems = collect();

                foreach ($validated['items'] as $item) {
                    $product = Product::lockForUpdate()->find($item['product_id']);

                    if (! $product) {
                        throw new \Exception("Product not found: {$item['product_id']}");
                    }

                    $sellUnit = $item['sell_unit'] ?? 'piece';

                    if (! in_array($sellUnit, ['piece', 'three_piece', 'six_piece', 'carton'], true)) {
                        throw ValidationException::withMessages([
                            'items' => 'Choose a valid selling unit: piece, 3 pieces, 6 pieces or carton.',
                        ]);
                    }

                    if (! $product->hasCartonPricing() && $sellUnit !== 'piece') {
                        throw ValidationException::withMessages([
                            'items' => [
                                "\"{$product->name}\" is not set up to sell by the ".Product::sellUnitLabel($sellUnit).'.',
                            ],
                        ]);
                    }

                    // Branches can sell a product in any wholesale/pack unit it is
                    // priced for (carton, 6-piece, 3-piece) — whether transferred
                    // with carton pricing or filled in by the branch manager.
                    if ($product->hasCartonPricing() && $product->unitPriceForSellUnit($sellUnit) <= 0) {
                        throw ValidationException::withMessages([
                            'items' => [
                                "\"{$product->name}\" has no ".Product::sellUnitLabel($sellUnit).' price set. Ask the branch manager to set the price before selling it.',
                            ],
                        ]);
                    }

                    if (($validated['sale_type'] ?? null) !== null) {
                        $this->guardSellUnitForSaleType($product, $sellUnit, $saleType);
                    }

                    $piecesPerUnit = $product->piecesPerSellUnit($sellUnit);
                    $stockQuantity = $item['quantity'] * $piecesPerUnit;

                    // Every outlet prices its own stock. The head office may
                    // sell wholesale or retail, a branch always sells retail. A
                    // missing price takes the outlet's own price, and a price
                    // below it is refused so stock is never sold under it.
                    $item['selling_price'] = $this->resolveSellUnitPrice(
                        $product,
                        $user,
                        $item['selling_price'] ?? null,
                        $saleType === 'wholesale' || $sellUnit === 'carton' ? 'wholesale' : 'retail',
                        $sellUnit,
                    );

                    if (
                        ! $business->allow_negative_stock
                        && $product->current_stock < $stockQuantity
                    ) {
                        $requestedLabel = $sellUnit === 'piece'
                            ? "{$stockQuantity} pieces"
                            : "{$item['quantity']} ".Product::sellUnitLabel($sellUnit)." ({$stockQuantity} pieces)";

                        throw ValidationException::withMessages([
                            'items' => [
                                "Insufficient stock for \"{$product->name}\". ".
                                "Available: {$product->current_stock} pieces, Requested: {$requestedLabel}.",
                            ],
                        ]);
                    }

                    $itemSubtotal = $item['quantity'] * $item['selling_price'];
                    $itemDiscount = $item['discount'] ?? 0;
                    $itemTotal = $itemSubtotal - $itemDiscount;
                    $unitCost = $product->unitCostForSellUnit($sellUnit);
                    $itemCost = $item['quantity'] * $unitCost;
                    $itemProfit = $itemTotal - $itemCost;

                    $subtotal += $itemSubtotal;
                    $totalCost += $itemCost;
                    $totalItemDiscount += $itemDiscount;

                    $previousStock = $product->current_stock;
                    $newStock = $previousStock - $stockQuantity;

                    $product->update([
                        'current_stock' => $newStock,
                        'stock_status' => $this->calculateStockStatus($newStock, $product->minimum_stock),
                    ]);

                    $calculatedItems->push([
                        'product_id' => $item['product_id'],
                        'product_variation_id' => $item['product_variation_id'] ?? null,
                        'product_name' => $product->name,
                        'sku' => $product->sku,
                        'quantity' => $item['quantity'],
                        'sell_unit' => $sellUnit,
                        'pieces_per_unit' => $piecesPerUnit,
                        'stock_quantity' => $stockQuantity,
                        'cost_price' => $product->cost_price,
                        'unit_cost_price' => $unitCost,
                        'selling_price' => $item['selling_price'],
                        'discount' => $itemDiscount,
                        'subtotal' => $itemSubtotal,
                        'total' => $itemTotal,
                        'profit' => $itemProfit,
                        'product' => $product,
                        'previous_stock' => $previousStock,
                        'new_stock' => $newStock,
                    ]);
                }

                $totalDiscount = $totalItemDiscount + ($validated['discount'] ?? 0);
                $total = $subtotal - $totalDiscount;
                $amountPaid = collect($validated['payments'])->sum('amount');
                $balance = max(0, $total - $amountPaid);
                $grossProfit = $subtotal - $totalDiscount - $totalCost;

                if ($balance > 0 && $amountPaid === 0) {
                    $paymentStatus = 'credit';
                } elseif ($balance > 0 && $amountPaid > 0) {
                    $paymentStatus = 'partial';
                } else {
                    $paymentStatus = 'paid';
                }

                if ($paymentStatus !== 'paid') {
                    $this->guardPartPayment($user, $validated);
                }

                $invoiceNumber = $this->generateInvoiceNumber($user->business_id);
                $receiptNumber = $this->generateReceiptNumber($user->business_id);

                $sale = Sale::create([
                    'business_id' => $user->business_id,
                    'branch_id' => $user->branch_id,
                    'customer_id' => $resolvedCustomerId,
                    'user_id' => $user->id,
                    'invoice_number' => $invoiceNumber,
                    'receipt_number' => $receiptNumber,
                    'sale_date' => now(),
                    'subtotal' => $subtotal,
                    'discount' => $totalDiscount,
                    'tax' => 0,
                    'total' => $total,
                    'amount_paid' => $amountPaid,
                    'balance' => $balance,
                    'cost_of_goods' => $totalCost,
                    'gross_profit' => $grossProfit,
                    'status' => 'completed',
                    'payment_status' => $paymentStatus,
                    'sale_type' => $saleType,
                    'debtor_name' => $paymentStatus === 'paid' ? null : ($validated['debtor_name'] ?? null),
                    'debtor_phone' => $paymentStatus === 'paid' ? null : ($validated['debtor_phone'] ?? null),
                    'credit_reason' => $paymentStatus === 'paid' ? null : ($validated['credit_reason'] ?? null),
                    'promised_payment_date' => $paymentStatus === 'paid' ? null : ($validated['promised_payment_date'] ?? null),
                    'cashier_name' => $user->name,
                    'notes' => $validated['notes'] ?? null,
                ]);

                foreach ($calculatedItems as $item) {
                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $item['product_id'],
                        'product_variation_id' => $item['product_variation_id'],
                        'product_name' => $item['product_name'],
                        'sku' => $item['sku'],
                        'quantity' => $item['quantity'],
                        'sell_unit' => $item['sell_unit'],
                        'pieces_per_unit' => $item['pieces_per_unit'],
                        'stock_quantity' => $item['stock_quantity'],
                        'cost_price' => $item['cost_price'],
                        'unit_cost_price' => $item['unit_cost_price'],
                        'selling_price' => $item['selling_price'],
                        'discount' => $item['discount'],
                        'subtotal' => $item['subtotal'],
                        'total' => $item['total'],
                        'profit' => $item['profit'],
                    ]);

                    InventoryMovement::create([
                        'product_id' => $item['product_id'],
                        'product_variation_id' => $item['product_variation_id'],
                        'branch_id' => $user->branch_id,
                        'user_id' => $user->id,
                        'type' => 'sale',
                        'quantity' => -$item['stock_quantity'],
                        'previous_stock' => $item['previous_stock'],
                        'new_stock' => $item['new_stock'],
                        'reference_type' => Sale::class,
                        'reference_id' => $sale->id,
                        'reference_no' => $invoiceNumber,
                        'reason' => "Sale ({$invoiceNumber})",
                        'movement_date' => now(),
                    ]);
                }

                foreach ($validated['payments'] as $payment) {
                    SalePayment::create([
                        'sale_id' => $sale->id,
                        'payment_method' => $payment['payment_method'],
                        'amount' => $payment['amount'],
                        'reference' => $payment['reference'] ?? null,
                        'notes' => null,
                    ]);
                }

                return $sale;
            });

            $sale->load([
                'customer:id,name,phone',
                'cashier:id,name',
                'branch:id,name,is_default,address,phone,email,receipt_paper',
                'items.product:id,name,sku',
                'payments',
            ]);

            $this->notifySaleActivity($sale, SaleActivityNotification::completedSale($sale, $sale->items->count()));

            return response()->json([
                'success' => true,
                'message' => 'Sale completed successfully.',
                'data' => $sale,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create sale.',
            ], 500);
        }
    }

    /**
     * The sale as a printable thermal receipt PDF.
     *
     * Same layout rules as the on-screen receipt: global business details, the
     * branch only ever naming itself as "a subsidiary of" the company when it
     * is a real outlet, and one page that fits the roll.
     */
    public function receiptPdf(Request $request, int $id)
    {
        try {
            $user = $request->user();

            $sale = $this->salesQueryFor($user, null)
                ->with([
                    'customer:id,name,phone',
                    'cashier:id,name',
                    'branch:id,name,is_default,address,phone,email,receipt_paper',
                    'items.product:id,name,sku',
                    'payments',
                ])
                ->findOrFail($id);

            $business = $user->business;
            $currencySymbol = $this->receiptCurrencySymbol($business);
            $branch = $sale->branch;
            $branchName = $branch?->name ?? '';
            $showAsSubsidiary = $branchName !== '' && ! (bool) ($branch?->is_default ?? false);

            $methodLabel = strtoupper($sale->payments->pluck('payment_method')
                ->filter()
                ->unique()
                ->map(fn ($m) => ucfirst(str_replace('_', ' ', (string) $m)))
                ->implode(', ')) ?: 'CASH';

            $totalAmount = (float) $sale->total;
            $paidAmount = (float) ($sale->amount_paid ?? $totalAmount);
            $balanceAmount = max(0.0, $totalAmount - $paidAmount);
            $changeAmount = max(0.0, $paidAmount - $totalAmount);

            $items = $sale->items->map(function ($item) {
                $piecesPerUnit = (int) ($item->pieces_per_unit ?: 1);
                $quantity = (int) $item->quantity;

                return [
                    'name' => $item->product_name ?? $item->product?->name ?? 'Product',
                    'quantity' => $quantity,
                    'sell_unit' => $item->sell_unit ?: 'piece',
                    'unit_label' => Product::sellUnitLabel($item->sell_unit ?: 'piece'),
                    'pieces_per_unit' => $piecesPerUnit,
                    'pieces' => $quantity * $piecesPerUnit,
                    'price' => (float) $item->selling_price,
                    'line_total' => (float) $item->total,
                ];
            })->all();

            // Main office permanently uses 80mm printer; branch outlets permanently use 58mm XPrinter.
            $paperRoll = ($branch && ! (bool) ($branch->is_default ?? false)) ? '58' : '80';
            $paper = $paperRoll === '80' ? '80mm' : '58mm';
            $paperWidth = $paper === '80mm' ? 226.77 : 164.4;

            // The page must start where the content starts and end where the
            // content ends, exactly like the thermal roll is cut. dompdf cannot
            // size a page to its content, so the receipt is measured instead
            // of estimated: see renderReceiptPdfToContentHeight().
            $pdf = $this->renderReceiptPdfToContentHeight([
                'business' => $business,
                'businessName' => $business?->name ?? '',
                'branchName' => $branchName,
                'showAsSubsidiary' => $showAsSubsidiary,
                'receiptNo' => $sale->receipt_number ?: (string) $sale->invoice_number,
                'invoiceNo' => (string) $sale->invoice_number,
                'dateLabel' => optional($sale->sale_date ?? $sale->created_at)->format('d/m/Y H:i'),
                'saleType' => $sale->sale_type
                    ? ucfirst(str_replace('_', ' ', $sale->sale_type))
                    : null,
                'cashierName' => $sale->cashier?->name ?? ($sale->cashier_name ?? 'Cashier'),
                'customerName' => $sale->customer?->name ?? 'Walk-in Customer',
                'customerPhone' => $sale->customer?->phone ?? '',
                'items' => $items,
                'subtotalAmount' => (float) ($sale->subtotal ?? $totalAmount),
                'totalAmount' => $totalAmount,
                'discountAmount' => (float) ($sale->discount ?? 0),
                'taxAmount' => (float) ($sale->tax ?? 0),
                'taxName' => $business?->tax_name ?: 'Tax',
                'currencySymbol' => $currencySymbol,
                'paidAmount' => $paidAmount,
                'changeAmount' => $changeAmount,
                'balanceAmount' => $balanceAmount,
                'methodLabel' => $methodLabel,
                'debtorName' => $sale->debtor_name,
                'debtorPhone' => $sale->debtor_phone,
                'creditReason' => $sale->credit_reason,
                'promisedDate' => $sale->promised_payment_date
                    ? Carbon::parse($sale->promised_payment_date)->format('d/m/Y')
                    : null,
                'footer' => $business?->receipt_footer ?: "Thank you for your valued patronage!\nWe look forward to serving you again.",
                'paper' => $paper,
            ], $paperWidth);

            return $pdf->download('receipt-'.($sale->receipt_number ?: $sale->id).'.pdf');
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Sale not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to generate the receipt PDF.',
            ], 500);
        }
    }

    /**
     * The naira sign (or the configured symbol) as it must appear on paper.
     *
     * A symbol saved as an empty string or a question mark — the character that
     * survives a bad encoding round-trip — used to print on the receipt instead
     * of the naira. The currency is Naira, so a broken symbol falls back to ₦.
     */
    private function receiptCurrencySymbol(?Business $business): string
    {
        $symbol = trim((string) ($business?->currency_symbol ?? ''));
        $currency = strtoupper(trim((string) ($business?->currency ?? '')));
        $broken = $symbol === '' || $symbol === '?' || str_contains($symbol, "\u{FFFD}");

        if (! $broken) {
            return $symbol;
        }

        return $currency === '' || $currency === 'NGN' ? '₦' : $currency;
    }

    /**
     * Render the receipt PDF onto a page exactly as tall as its content.
     *
     * Thermal paper is a roll: the page has to start where the content starts
     * and end where the content ends, or the printer feeds blank paper before
     * and after the receipt. dompdf cannot size a page to its content, so the
     * receipt is measured rather than estimated:
     *
     *  - a first render on a very tall page proves the whole receipt fits on
     *    a single page;
     *  - because the page width is fixed, line breaking never changes with
     *    page height, so the page count is a reliable oracle;
     *  - a binary search finds the smallest page height that still yields a
     *    single page — that height is exactly where the content ends.
     *
     * A 2pt hair of extra height (~0.7mm) keeps floating-point rounding from
     * spilling the last line onto a second page.
     *
     * @param  array  $viewData  Data passed to the `receipts.sale` view.
     * @param  float  $paperWidth  Page width in points (164.4pt = 58mm, 226.77pt = 80mm).
     * @return \Barryvdh\DomPDF\Pdf
     */
    private function renderReceiptPdfToContentHeight(array $viewData, float $paperWidth)
    {
        $pageCountAt = function (float $height) use ($viewData, $paperWidth): int {
            $pdf = Pdf::loadView('receipts.sale', $viewData);
            $pdf->setPaper([0, 0, $paperWidth, $height], 'portrait');
            $dompdf = $pdf->getDomPDF();
            $dompdf->render();

            return (int) $dompdf->getCanvas()->get_page_count();
        };

        // Find any height the whole receipt fits on...
        $fits = 1400.0;
        while ($pageCountAt($fits) > 1 && $fits < 12000.0) {
            $fits *= 1.6;
        }

        // ...then narrow down to the smallest height that still fits.
        $tooSmall = 60.0;
        while (ceil($fits - $tooSmall) > 1) {
            $middle = (int) round(($tooSmall + $fits) / 2);
            if ($pageCountAt((float) $middle) <= 1) {
                $fits = (float) $middle;
            } else {
                $tooSmall = (float) $middle;
            }
        }

        $pdf = Pdf::loadView('receipts.sale', $viewData);
        $pdf->setPaper([0, 0, $paperWidth, ceil($fits + 2)], 'portrait');

        return $pdf;
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $sale = $this->salesQueryFor($user, $request->filled('branch_id') ? (int) $request->branch_id : null)
                ->with([
                    'customer:id,name,phone,email',
                    'cashier:id,name,email',
                    'branch:id,name,is_default,address,phone,email,receipt_paper',
                    'items.product:id,name,sku,cost_price,current_stock',
                    'items.variation:id,name,sku',
                    'payments',
                    'returns.items',
                ])
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'message' => 'Sale retrieved successfully.',
                'data' => $sale,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Sale not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve sale.',
            ], 500);
        }
    }

    public function void(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();

            $sale = $this->salesQueryFor($user, $request->filled('branch_id') ? (int) $request->branch_id : null)
                ->with(['items', 'branch:id,name,address,phone,email'])
                ->findOrFail($id);

            if ($sale->status === 'void') {
                return response()->json([
                    'success' => false,
                    'message' => 'Sale is already voided.',
                ], 422);
            }

            if ($sale->status === 'hold') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot void a held sale. Delete it instead.',
                ], 422);
            }

            DB::transaction(function () use ($sale, $user) {
                foreach ($sale->items as $item) {
                    $product = Product::lockForUpdate()->find($item->product_id);

                    if ($product) {
                        // A void reverses the pieces that actually left stock,
                        // not the selling units on the receipt (one carton may
                        // have taken twelve pieces out).
                        $stockQuantity = (int) ($item->stock_quantity ?: $item->quantity);
                        $previousStock = $product->current_stock;
                        $newStock = $previousStock + $stockQuantity;

                        $product->update([
                            'current_stock' => $newStock,
                            'stock_status' => $this->calculateStockStatus($newStock, $product->minimum_stock),
                        ]);

                        InventoryMovement::create([
                            'product_id' => $product->id,
                            'product_variation_id' => $item->product_variation_id,
                            'branch_id' => $user->branch_id,
                            'user_id' => $user->id,
                            'type' => 'sale_void',
                            'quantity' => $stockQuantity,
                            'previous_stock' => $previousStock,
                            'new_stock' => $newStock,
                            'reference_type' => Sale::class,
                            'reference_id' => $sale->id,
                            'reference_no' => $sale->invoice_number,
                            'reason' => "Sale voided ({$sale->invoice_number})",
                            'movement_date' => now(),
                        ]);
                    }
                }

                $sale->update([
                    'status' => 'void',
                ]);
            });

            $this->notifySaleActivity($sale, SaleActivityNotification::voidedSale($sale));

            return response()->json([
                'success' => true,
                'message' => 'Sale voided successfully. Stock has been reversed.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Sale not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to void sale.',
            ], 500);
        }
    }

    public function returns(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();

            $sale = $this->salesQueryFor($user, $request->filled('branch_id') ? (int) $request->branch_id : null)
                ->findOrFail($id);

            $returns = SalesReturn::with(['items.saleItem.product:id,name,sku', 'user:id,name'])
                ->where('sale_id', $sale->id)
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Returns retrieved successfully.',
                'data' => $returns,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Sale not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve returns.',
            ], 500);
        }
    }

    public function createReturn(Request $request, int $id): JsonResponse
    {
        try {
            $validated = $request->validate([
                'items' => 'required|array|min:1',
                'items.*.sale_item_id' => 'required|exists:sale_items,id',
                'items.*.quantity' => 'required|integer|min:1',
                'reason' => 'nullable|string|max:1000',
                'notes' => 'nullable|string|max:1000',
            ]);

            $user = $request->user();

            $sale = $this->salesQueryFor($user, $request->filled('branch_id') ? (int) $request->branch_id : null)
                ->with(['items', 'branch:id,name,address,phone,email'])
                ->findOrFail($id);

            if ($sale->status === 'void') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot return items from a voided sale.',
                ], 422);
            }

            $return = DB::transaction(function () use ($validated, $sale, $user) {
                $totalRefund = 0;

                $saleItemsMap = $sale->items->keyBy('id');

                $returnItems = collect();

                foreach ($validated['items'] as $item) {
                    $saleItem = $saleItemsMap->get($item['sale_item_id']);

                    if (! $saleItem) {
                        throw new \Exception("Sale item not found: {$item['sale_item_id']}");
                    }

                    $alreadyReturned = $saleItem->getReturnedQuantity();
                    $remainingQuantity = $saleItem->quantity - $alreadyReturned;

                    if ($item['quantity'] > $remainingQuantity) {
                        throw new \Exception(
                            "Return quantity ({$item['quantity']}) exceeds available quantity ".
                            "({$remainingQuantity}) for \"{$saleItem->product_name}\"."
                        );
                    }

                    $refundAmount = $item['quantity'] * $saleItem->selling_price;
                    $totalRefund += $refundAmount;

                    $piecesPerUnit = (int) ($saleItem->pieces_per_unit ?: 1);
                    $stockQuantity = $item['quantity'] * $piecesPerUnit;

                    $returnItems->push([
                        'sale_item_id' => $saleItem->id,
                        'product_id' => $saleItem->product_id,
                        'product_variation_id' => $saleItem->product_variation_id,
                        'quantity' => $item['quantity'],
                        'pieces_per_unit' => $piecesPerUnit,
                        'stock_quantity' => $stockQuantity,
                        'selling_price' => $saleItem->selling_price,
                        'cost_price' => $saleItem->cost_price,
                        'amount' => $refundAmount,
                    ]);
                }

                $reference = $this->generateReturnReference($user->business_id);

                $return = SalesReturn::create([
                    'business_id' => $user->business_id,
                    'branch_id' => $user->branch_id,
                    'sale_id' => $sale->id,
                    'user_id' => $user->id,
                    'reference' => $reference,
                    'return_date' => now(),
                    'total_refund' => $totalRefund,
                    'reason' => $validated['reason'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]);

                foreach ($returnItems as $item) {
                    SalesReturnItem::create([
                        'sales_return_id' => $return->id,
                        'sale_item_id' => $item['sale_item_id'],
                        'product_id' => $item['product_id'],
                        'product_variation_id' => $item['product_variation_id'],
                        'quantity' => $item['quantity'],
                        'selling_price' => $item['selling_price'],
                        'cost_price' => $item['cost_price'],
                        'amount' => $item['amount'],
                    ]);

                    $product = Product::lockForUpdate()->find($item['product_id']);

                    if ($product) {
                        $previousStock = $product->current_stock;
                        $newStock = $previousStock + $item['stock_quantity'];

                        $product->update([
                            'current_stock' => $newStock,
                            'stock_status' => $this->calculateStockStatus($newStock, $product->minimum_stock),
                        ]);

                        InventoryMovement::create([
                            'product_id' => $product->id,
                            'product_variation_id' => $item['product_variation_id'],
                            'branch_id' => $user->branch_id,
                            'user_id' => $user->id,
                            'type' => 'return',
                            'quantity' => $item['stock_quantity'],
                            'previous_stock' => $previousStock,
                            'new_stock' => $newStock,
                            'reference_type' => SalesReturn::class,
                            'reference_id' => $return->id,
                            'reference_no' => $reference,
                            'reason' => "Return for sale ({$sale->invoice_number})",
                            'movement_date' => now(),
                        ]);
                    }
                }

                $newAmountPaid = max(0, $sale->amount_paid - $totalRefund);
                $newBalance = max(0, $sale->total - $newAmountPaid);

                if ($newAmountPaid <= 0) {
                    $newPaymentStatus = 'credit';
                } elseif ($newBalance > 0) {
                    $newPaymentStatus = 'partial';
                } else {
                    $newPaymentStatus = 'paid';
                }

                $sale->update([
                    'amount_paid' => $newAmountPaid,
                    'balance' => $newBalance,
                    'payment_status' => $newPaymentStatus,
                    'status' => 'returned',
                ]);

                return $return;
            });

            $return->load(['items.saleItem.product:id,name,sku', 'user:id,name']);

            $this->notifySaleActivity($sale, SaleActivityNotification::returnedSale(
                $sale,
                (float) $return->total_refund,
                $return->items->count(),
            ));

            return response()->json([
                'success' => true,
                'message' => 'Return processed successfully.',
                'data' => $return,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Sale not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to process return.',
            ], 500);
        }
    }

    public function hold(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'customer_id' => 'nullable|exists:customers,id',
                'items' => 'required|array|min:1',
                'items.*.product_id' => 'required|exists:products,id',
                'items.*.product_variation_id' => 'nullable|exists:product_variations,id',
                'items.*.quantity' => 'required|integer|min:1',
                'items.*.sell_unit' => 'nullable|in:piece,three_piece,six_piece,carton',
                'items.*.selling_price' => 'required|numeric|min:0',
                'items.*.discount' => 'nullable|numeric|min:0',
                'sale_type' => 'nullable|in:wholesale,semi_wholesale,retail,mixed',
                'payments' => 'nullable|array',
                'payments.*.payment_method' => 'required_with:payments|string|in:cash,bank_transfer,card,pos,cheque,other',
                'payments.*.amount' => 'required_with:payments|numeric|min:0.01',
                'payments.*.reference' => 'nullable|string|max:255',
                'discount' => 'nullable|numeric|min:0',
                'notes' => 'nullable|string|max:1000',
            ]);

            $user = $request->user();

            $saleType = $this->resolveSaleType($validated, $user);

            if (isset($validated['customer_id'])) {
                $customer = $this->findCustomerForSale($validated['customer_id'], $user);

                if (! $customer) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Customer not found.',
                    ], 404);
                }

                if (! blank($validated['customer_phone'] ?? null) && blank($customer->phone)) {
                    $customer->update(['phone' => trim((string) $validated['customer_phone'])]);
                }
            }

            $foreignProduct = $this->findForeignBranchProduct($validated['items'], $user);

            if ($foreignProduct) {
                return response()->json([
                    'success' => false,
                    'message' => "Product \"{$foreignProduct->name}\" belongs to another branch. Stock can only be sold from the branch that holds it.",
                ], 422);
            }

            $sale = DB::transaction(function () use ($validated, $user, $saleType) {
                $subtotal = 0;
                $totalCost = 0;
                $totalItemDiscount = 0;

                $calculatedItems = collect();

                foreach ($validated['items'] as $item) {
                    $product = Product::find($item['product_id']);

                    if (! $product) {
                        throw new \Exception("Product not found: {$item['product_id']}");
                    }

                    $sellUnit = $item['sell_unit'] ?? 'piece';

                    if (! in_array($sellUnit, ['piece', 'three_piece', 'six_piece', 'carton'], true)) {
                        throw ValidationException::withMessages([
                            'items' => 'Choose a valid selling unit: piece, 3 pieces, 6 pieces or carton.',
                        ]);
                    }

                    if (! $product->hasCartonPricing() && $sellUnit !== 'piece') {
                        throw ValidationException::withMessages([
                            'items' => [
                                "\"{$product->name}\" is not set up to sell by the ".Product::sellUnitLabel($sellUnit).'.',
                            ],
                        ]);
                    }

                    // Branches can sell a product in any wholesale/pack unit it is
                    // priced for (carton, 6-piece, 3-piece) — whether transferred
                    // with carton pricing or filled in by the branch manager.
                    if ($product->hasCartonPricing() && $product->unitPriceForSellUnit($sellUnit) <= 0) {
                        throw ValidationException::withMessages([
                            'items' => [
                                "\"{$product->name}\" has no ".Product::sellUnitLabel($sellUnit).' price set. Ask the branch manager to set the price before selling it.',
                            ],
                        ]);
                    }

                    if (($validated['sale_type'] ?? null) !== null) {
                        $this->guardSellUnitForSaleType($product, $sellUnit, $saleType);
                    }

                    $piecesPerUnit = $product->piecesPerSellUnit($sellUnit);
                    $stockQuantity = $item['quantity'] * $piecesPerUnit;

                    $itemSubtotal = $item['quantity'] * $item['selling_price'];
                    $itemDiscount = $item['discount'] ?? 0;
                    $itemTotal = $itemSubtotal - $itemDiscount;
                    $unitCost = $product->unitCostForSellUnit($sellUnit);
                    $itemCost = $item['quantity'] * $unitCost;
                    $itemProfit = $itemTotal - $itemCost;

                    $subtotal += $itemSubtotal;
                    $totalCost += $itemCost;
                    $totalItemDiscount += $itemDiscount;

                    $calculatedItems->push([
                        'product_id' => $item['product_id'],
                        'product_variation_id' => $item['product_variation_id'] ?? null,
                        'product_name' => $product->name,
                        'sku' => $product->sku,
                        'quantity' => $item['quantity'],
                        'sell_unit' => $sellUnit,
                        'pieces_per_unit' => $piecesPerUnit,
                        'stock_quantity' => $stockQuantity,
                        'cost_price' => $product->cost_price,
                        'unit_cost_price' => $unitCost,
                        'selling_price' => $item['selling_price'],
                        'discount' => $itemDiscount,
                        'subtotal' => $itemSubtotal,
                        'total' => $itemTotal,
                        'profit' => $itemProfit,
                    ]);
                }

                $totalDiscount = $totalItemDiscount + ($validated['discount'] ?? 0);
                $total = $subtotal - $totalDiscount;
                $amountPaid = isset($validated['payments'])
                    ? collect($validated['payments'])->sum('amount')
                    : 0;
                $balance = max(0, $total - $amountPaid);
                $grossProfit = $subtotal - $totalDiscount - $totalCost;

                if ($balance > 0 && $amountPaid === 0) {
                    $paymentStatus = 'credit';
                } elseif ($balance > 0 && $amountPaid > 0) {
                    $paymentStatus = 'partial';
                } else {
                    $paymentStatus = 'paid';
                }

                $invoiceNumber = $this->generateInvoiceNumber($user->business_id);
                $receiptNumber = $this->generateReceiptNumber($user->business_id);

                $sale = Sale::create([
                    'business_id' => $user->business_id,
                    'branch_id' => $user->branch_id,
                    'customer_id' => $validated['customer_id'] ?? null,
                    'user_id' => $user->id,
                    'invoice_number' => $invoiceNumber,
                    'receipt_number' => $receiptNumber,
                    'sale_date' => now(),
                    'subtotal' => $subtotal,
                    'discount' => $totalDiscount,
                    'tax' => 0,
                    'total' => $total,
                    'amount_paid' => $amountPaid,
                    'balance' => $balance,
                    'cost_of_goods' => $totalCost,
                    'gross_profit' => $grossProfit,
                    'status' => 'hold',
                    'payment_status' => $paymentStatus,
                    'sale_type' => $saleType,
                    'cashier_name' => $user->name,
                    'notes' => $validated['notes'] ?? null,
                ]);

                foreach ($calculatedItems as $item) {
                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $item['product_id'],
                        'product_variation_id' => $item['product_variation_id'],
                        'product_name' => $item['product_name'],
                        'sku' => $item['sku'],
                        'quantity' => $item['quantity'],
                        'sell_unit' => $item['sell_unit'],
                        'pieces_per_unit' => $item['pieces_per_unit'],
                        'stock_quantity' => $item['stock_quantity'],
                        'cost_price' => $item['cost_price'],
                        'unit_cost_price' => $item['unit_cost_price'],
                        'selling_price' => $item['selling_price'],
                        'discount' => $item['discount'],
                        'subtotal' => $item['subtotal'],
                        'total' => $item['total'],
                        'profit' => $item['profit'],
                    ]);
                }

                if (! empty($validated['payments'])) {
                    foreach ($validated['payments'] as $payment) {
                        SalePayment::create([
                            'sale_id' => $sale->id,
                            'payment_method' => $payment['payment_method'],
                            'amount' => $payment['amount'],
                            'reference' => $payment['reference'] ?? null,
                            'notes' => null,
                        ]);
                    }
                }

                return $sale;
            });

            $sale->load([
                'customer:id,name,phone',
                'cashier:id,name',
                'items.product:id,name,sku',
                'payments',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Sale held successfully.',
                'data' => $sale,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to hold sale.',
            ], 500);
        }
    }

    public function restoreHeld(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();

            $sale = Sale::with(['items.product', 'payments', 'customer'])
                ->where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->findOrFail($id);

            if ($sale->status !== 'hold') {
                return response()->json([
                    'success' => false,
                    'message' => 'Only held sales can be restored.',
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => 'Held sale retrieved for restoration.',
                'data' => $sale,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Sale not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to restore held sale.',
            ], 500);
        }
    }

    public function todaySummary(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $today = now()->toDateString();

            $requestedBranchId = $request->filled('branch_id') ? (int) $request->branch_id : null;
            $branchId = $user->canViewAllBranches() ? $requestedBranchId : $user->branch_id;
            $scopeToBranch = $branchId !== null || ! $user->canViewAllBranches();

            $salesQuery = Sale::where('business_id', $user->business_id)
                ->when($scopeToBranch, fn ($q) => $q->where('branch_id', $branchId))
                ->whereDate('sale_date', $today)
                ->where('status', '!=', 'void');

            $totalSales = (clone $salesQuery)->sum('total');
            $totalCost = (clone $salesQuery)->sum('cost_of_goods');
            $grossProfit = (clone $salesQuery)->sum('gross_profit');
            $totalTransactions = (clone $salesQuery)->count();
            $paidTransactions = (clone $salesQuery)->where('payment_status', 'paid')->count();
            $creditTransactions = (clone $salesQuery)->where('payment_status', 'credit')->count();
            $partialTransactions = (clone $salesQuery)->where('payment_status', 'partial')->count();
            $totalAmountPaid = (clone $salesQuery)->sum('amount_paid');
            $totalBalance = (clone $salesQuery)->sum('balance');
            $totalDiscount = (clone $salesQuery)->sum('discount');

            $totalExpenses = Expense::where('business_id', $user->business_id)
                ->when($scopeToBranch, fn ($q) => $q->where('branch_id', $branchId))
                ->whereDate('expense_date', $today)
                ->sum('amount');

            $netProfit = $grossProfit - $totalExpenses;

            $salesByPaymentMethod = (clone $salesQuery)
                ->join('sale_payments', 'sales.id', '=', 'sale_payments.sale_id')
                ->selectRaw('sale_payments.payment_method, COUNT(DISTINCT sales.id) as count, SUM(sale_payments.amount) as total')
                ->groupBy('sale_payments.payment_method')
                ->get();

            $salesByBranch = $user->canViewAllBranches()
                ? (clone $salesQuery)
                    ->with('branch:id,name,address,phone,email')
                    ->selectRaw('branch_id, SUM(total) as total, COUNT(*) as transactions')
                    ->groupBy('branch_id')
                    ->orderByDesc('total')
                    ->get()
                    ->map(fn ($row) => [
                        'branch_id' => $row->branch_id,
                        'branch_name' => $row->branch->name ?? 'Unassigned',
                        'total' => (float) $row->total,
                        'transactions' => (int) $row->transactions,
                    ])
                : collect();

            $topProducts = SaleItem::whereHas('sale', function ($q) use ($today, $user, $scopeToBranch, $branchId) {
                $q->where('business_id', $user->business_id)
                    ->when($scopeToBranch, fn ($sub) => $sub->where('branch_id', $branchId))
                    ->whereDate('sale_date', $today)
                    ->where('status', '!=', 'void');
            })
                ->selectRaw('product_id, product_name, SUM(quantity) as total_quantity, SUM(total) as total_amount, SUM(profit) as total_profit')
                ->groupBy('product_id', 'product_name')
                ->orderByDesc('total_quantity')
                ->limit(10)
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Today\'s summary retrieved successfully.',
                'data' => [
                    'date' => $today,
                    'total_sales' => (float) $totalSales,
                    'total_cost' => (float) $totalCost,
                    'gross_profit' => (float) $grossProfit,
                    'total_expenses' => (float) $totalExpenses,
                    'net_profit' => (float) $netProfit,
                    'total_transactions' => $totalTransactions,
                    'paid_transactions' => $paidTransactions,
                    'credit_transactions' => $creditTransactions,
                    'partial_transactions' => $partialTransactions,
                    'total_amount_paid' => (float) $totalAmountPaid,
                    'total_balance' => (float) $totalBalance,
                    'total_discount' => (float) $totalDiscount,
                    'sales_by_payment_method' => $salesByPaymentMethod,
                    'sales_by_branch' => $salesByBranch,
                    'branch_id' => $branchId,
                    'top_products' => $topProducts,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve today\'s summary.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * The head office sells wholesale or retail, whichever the till is set to;
     * a branch office always sells at the retail price. When the client leaves
     * the price out the outlet's own price is used; a price below it is refused
     * so the outlet never gives away stock under its price list.
     */
    private function resolveUnitPrice(Product $product, User $user, mixed $requested, ?string $mode = null): float
    {
        if ($requested !== null && $requested !== '' && (float) $requested > 0) {
            return (float) $requested;
        }

        $wholesale = $this->sellsWholesale($user, $mode);
        $price = $product->unitPriceFor($wholesale);

        if ($price <= 0) {
            throw ValidationException::withMessages([
                'items' => [
                    "\"{$product->name}\" has no selling price set. Set the price before selling it.",
                ],
            ]);
        }

        return $price;
    }

    /**
     * The price of a carton product's piece, 3-piece pack or carton.
     */
    private function resolveSellUnitPrice(
        Product $product,
        User $user,
        mixed $requested,
        ?string $mode,
        string $sellUnit,
    ): float {
        if ($requested !== null && $requested !== '' && (float) $requested > 0) {
            return (float) $requested;
        }

        if (! $product->hasCartonPricing()) {
            return $this->resolveUnitPrice($product, $user, $requested, $mode);
        }

        $price = $product->unitPriceForSellUnit($sellUnit);

        if ($price <= 0) {
            throw ValidationException::withMessages([
                'items' => [
                    "\"{$product->name}\" has no ".Product::sellUnitLabel($sellUnit).' price set. Set the price before selling it.',
                ],
            ]);
        }

        return $price;
    }

    /**
     * The price list a sale is using. The head office may choose wholesale,
     * semi-wholesale or retail. Branches sell retail by default but may also
     * sell a product in any wholesale/pack unit it is priced for.
     *
     * @param  array<string, mixed>  $validated
     */
    private function resolveSaleType(array $validated, User $user): string
    {
        $requested = $validated['sale_type'] ?? null;
        $priceMode = $validated['price_mode'] ?? null;

        if (! $user->isMainStore()) {
            if ($requested !== null && $requested !== '') {
                return $requested;
            }

            if ($priceMode === 'wholesale') {
                return 'wholesale';
            }

            // Fall through to infer the sale type from the units being sold so
            // a branch selling a priced pack/carton is recorded correctly.
        } else {
            if ($requested !== null) {
                return $requested;
            }

            if ($priceMode !== null) {
                return $priceMode === 'wholesale' ? 'wholesale' : 'retail';
            }
        }

        // Read the units chosen across items:
        $units = collect($validated['items'] ?? [])->pluck('sell_unit')->filter()->unique();

        if ($units->count() === 0) {
            return 'retail';
        }

        if ($units->count() > 1) {
            return 'mixed';
        }

        if ($units->contains('carton')) {
            return 'wholesale';
        }

        if ($units->contains('three_piece') || $units->contains('six_piece')) {
            return 'semi_wholesale';
        }

        if ($units->contains('piece')) {
            return 'retail';
        }

        return 'wholesale';
    }

    /**
     * A carton product must be sold in the unit the chosen price list names:
     * wholesale is a full carton, semi-wholesale is a 3-piece or 6-piece pack,
     * and retail is one piece. This stops a caller from asking for wholesale
     * prices on single pieces or retail prices on cartons.
     * When the sale is mixed, each item line is validated against its own unit.
     */
    private function guardSellUnitForSaleType(Product $product, string $sellUnit, string $saleType): void
    {
        if ($saleType === 'mixed') {
            if (! $product->hasCartonPricing() && $sellUnit !== 'piece') {
                throw ValidationException::withMessages([
                    'items' => ["\"{$product->name}\" is not set up to sell by the ".Product::sellUnitLabel($sellUnit).'.'],
                ]);
            }

            if ($product->hasCartonPricing()) {
                $price = $product->unitPriceForSellUnit($sellUnit);
                if ($price <= 0) {
                    throw ValidationException::withMessages([
                        'items' => [
                            "\"{$product->name}\" has no ".Product::sellUnitLabel($sellUnit).' price set.',
                        ],
                    ]);
                }
            }

            return;
        }

        if (! $product->hasCartonPricing()) {
            if ($saleType === 'semi_wholesale') {
                throw ValidationException::withMessages([
                    'items' => ["\"{$product->name}\" is not set up for semi-wholesale (3 or 6 pieces)."],
                ]);
            }

            return;
        }

        if ($saleType === 'semi_wholesale') {
            if (! in_array($sellUnit, ['three_piece', 'six_piece'], true)) {
                throw ValidationException::withMessages([
                    'items' => [
                        "\"{$product->name}\" must be sold by a 3-piece or 6-piece pack when the sale is semi-wholesale.",
                    ],
                ]);
            }

            $price = $sellUnit === 'six_piece'
                ? (float) $product->six_piece_price
                : (float) $product->three_piece_price;

            if ($price <= 0) {
                throw ValidationException::withMessages([
                    'items' => [
                        "\"{$product->name}\" has no ".Product::sellUnitLabel($sellUnit).' price set.',
                    ],
                ]);
            }

            return;
        }

        $expectedUnit = $saleType === 'wholesale' ? 'carton' : 'piece';

        if ($sellUnit !== $expectedUnit) {
            throw ValidationException::withMessages([
                'items' => [
                    "\"{$product->name}\" must be sold by the ".Product::sellUnitLabel($expectedUnit).
                    ' when the sale is '.str_replace('_', '-', $saleType).'.',
                ],
            ]);
        }
    }

    /**
     * Whether a legacy (non-carton-priced) product should use its wholesale
     * price for this sale. Carton/pack products price by their explicit unit.
     */
    private function sellsWholesale(User $user, ?string $mode): bool
    {
        if ($mode === 'wholesale') {
            return true;
        }

        return $user->isMainStore() && $mode !== 'retail';
    }

    /**
     * Part payment is a main-store privilege: the branch outlets must settle in full.
     * The main office has to record who is taking the goods on credit, how to reach
     * them and why the balance is outstanding before the sale may be completed.
     *
     * @param  array<string, mixed>  $validated
     */
    private function guardPartPayment(User $user, array $validated): void
    {
        if (! $user->isMainStore()) {
            throw ValidationException::withMessages([
                'payment_status' => [
                    'Part payment is only available at the main store. This branch must settle the sale in full.',
                ],
            ]);
        }

        $missing = [];

        if (blank($validated['debtor_name'] ?? null)) {
            $missing['debtor_name'] = 'Enter the name of the customer taking the goods on credit.';
        }

        if (blank($validated['debtor_phone'] ?? null)) {
            $missing['debtor_phone'] = 'Enter the phone number of the customer taking the goods on credit.';
        }

        if (blank($validated['credit_reason'] ?? null)) {
            $missing['credit_reason'] = 'Give the reason for the part payment.';
        }

        if (blank($validated['promised_payment_date'] ?? null)) {
            $missing['promised_payment_date'] = 'Enter the date the customer promised to settle the balance.';
        }

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }
    }

    /**
     * The customer a sale is billed to.
     *
     * A customer belongs to the outlet that serves it, so a branch can never
     * bill one of the head office's customers or of another branch's.
     */
    private function findCustomerForSale(int $customerId, User $user): ?Customer
    {
        $customer = Customer::where('business_id', $user->business_id)
            ->whereKey($customerId)
            ->first();

        if (! $customer) {
            return null;
        }

        if ($user->branch_id !== null && (int) $customer->branch_id !== (int) $user->branch_id) {
            return null;
        }

        return $customer;
    }

    /**
     * Stop a sale from drawing down stock that belongs to a different branch.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function findForeignBranchProduct(array $items, User $user): ?Product
    {
        if ($user->branch_id === null) {
            return null;
        }

        return Product::whereIn('id', collect($items)->pluck('product_id')->unique()->all())
            ->where('business_id', $user->business_id)
            ->where('branch_id', '!=', $user->branch_id)
            ->first();
    }

    /**
     * Sales visible to the given user. Business-wide roles see every branch, optionally filtered.
     */
    private function salesQueryFor(User $user, ?int $requestedBranchId = null): Builder
    {
        $query = Sale::query()->where('business_id', $user->business_id);

        if ($user->canViewAllBranches()) {
            if ($requestedBranchId !== null) {
                $query->where('branch_id', $requestedBranchId);
            }

            return $query;
        }

        return $query->where('branch_id', $user->branch_id);
    }

    /**
     * Keep administrators and the branch manager informed about sale activity at every branch.
     */
    private function notifySaleActivity(Sale $sale, SaleActivityNotification $notification): void
    {
        try {
            $sale->loadMissing('branch:id,name,address,phone,email');

            $recipients = User::query()
                ->where('business_id', $sale->business_id)
                ->where('is_active', true)
                ->where(function ($query) use ($sale) {
                    $query->whereHas('roles', fn ($role) => $role->whereIn('name', ['super_admin', 'admin']))
                        ->orWhere(function ($managerQuery) use ($sale) {
                            $managerQuery->where('branch_id', $sale->branch_id)
                                ->whereHas('roles', fn ($role) => $role->where('name', 'manager'));
                        });
                })
                ->get();

            Notification::send($recipients, $notification);
        } catch (\Throwable $e) {
            Log::warning('Failed to notify administrators about branch sale activity.', [
                'sale_id' => $sale->id,
                'type' => $notification->type,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function generateInvoiceNumber(int $businessId): string
    {
        $datePrefix = 'INV-'.now()->format('Ymd').'-';
        // Soft-deleted sales (voids) still occupy their invoice number because
        // the unique index counts them, so the sequence must be derived from
        // every row, deleted or not.
        $lastSale = Sale::withTrashed()
            ->where('business_id', $businessId)
            ->where('invoice_number', 'like', $datePrefix.'%')
            ->orderByDesc('invoice_number')
            ->first();

        if ($lastSale) {
            $lastSequence = (int) substr($lastSale->invoice_number, -5);
            $nextSequence = $lastSequence + 1;
        } else {
            $nextSequence = 1;
        }

        return $datePrefix.str_pad($nextSequence, 5, '0', STR_PAD_LEFT);
    }

    private function generateReceiptNumber(int $businessId): string
    {
        $datePrefix = 'RCT-'.now()->format('Ymd').'-';
        $lastSale = Sale::withTrashed()
            ->where('business_id', $businessId)
            ->where('receipt_number', 'like', $datePrefix.'%')
            ->orderByDesc('receipt_number')
            ->first();

        if ($lastSale) {
            $lastSequence = (int) substr($lastSale->receipt_number, -5);
            $nextSequence = $lastSequence + 1;
        } else {
            $nextSequence = 1;
        }

        return $datePrefix.str_pad($nextSequence, 5, '0', STR_PAD_LEFT);
    }

    private function generateReturnReference(int $businessId): string
    {
        $datePrefix = 'RET-'.now()->format('Ymd').'-';
        $lastReturn = SalesReturn::where('business_id', $businessId)
            ->where('reference', 'like', $datePrefix.'%')
            ->orderByDesc('reference')
            ->first();

        if ($lastReturn) {
            $lastSequence = (int) substr($lastReturn->reference, -5);
            $nextSequence = $lastSequence + 1;
        } else {
            $nextSequence = 1;
        }

        return $datePrefix.str_pad($nextSequence, 5, '0', STR_PAD_LEFT);
    }

    private function calculateStockStatus(int $currentStock, int $minimumStock): string
    {
        if ($currentStock <= 0) {
            return 'out_of_stock';
        }

        if ($minimumStock > 0 && $currentStock <= $minimumStock) {
            return 'low_stock';
        }

        return 'in_stock';
    }
}
