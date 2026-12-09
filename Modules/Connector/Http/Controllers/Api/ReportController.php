<?php

namespace Modules\Connector\Http\Controllers\Api;

use App\Transaction;
use App\TransactionPayment;
use App\TransactionSellLine;
use App\TransactionSellLinesPurchaseLines;
use App\PurchaseLine;
use App\Contact;
use App\Restaurant\ResTable;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * @group Report management
 * @authenticated
 * Report APIs for sales, payments, product sales, and popular products.
 */
class ReportController extends ApiController
{
    protected $productUtil;

    protected $transactionUtil;

    public function __construct(ProductUtil $productUtil, TransactionUtil $transactionUtil)
    {
        $this->productUtil = $productUtil;
        $this->transactionUtil = $transactionUtil;
    }

    /**
     * List finalized sales for the authenticated business.
     *
     * @queryParam start_date string Inclusive transaction start date (YYYY-MM-DD). Example: 2026-10-01
     * @queryParam end_date string Inclusive transaction end date (YYYY-MM-DD). Example: 2026-10-31
     * @queryParam location_id integer Filter to a permitted location. Example: 1
     * @queryParam customer_id integer Filter by customer/contact ID. Example: 45
     * @queryParam payment_status string Filter by due, partial, paid, or overdue. Example: paid
     * @queryParam per_page integer Page size from 1 to 100. Defaults to 10. Example: 25
     * @response 200 {"current_page":1,"data":[{"id":123,"location_id":1,"customer":{"id":45,"name":"Example Customer","supplier_business_name":null,"contact_id":"CUST-0045"},"invoice_no":"INV-0123","transaction_date":"2026-10-25 10:30:00","total_before_tax":"100.0000","discount_amount":"0.0000","tax_amount":"5.0000","final_total":"105.0000","payment_status":"paid","payment_methods":["cash"]}],"per_page":10,"total":1}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     * @response 422 {"message":"The given data was invalid.","errors":{"start_date":["The start date does not match the format Y-m-d."]}}
     * @response 429 {"message":"Too Many Attempts."}
     */
    public function sales(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'location_id' => 'nullable|integer|min:1',
            'customer_id' => 'nullable|integer|min:1',
            'payment_status' => 'nullable|in:due,partial,paid,overdue',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $this->validateDateRange($filters);

        $user = Auth::guard('api')->user();
        if (! $user->hasAnyPermission(['sell.view', 'sell.create', 'direct_sell.access', 'view_own_sell_only'])) {
            return $this->respondUnauthorized();
        }

        $query = Transaction::query()
            ->where('transactions.business_id', $user->business_id)
            ->where('transactions.type', 'sell')
            ->where('transactions.status', 'final')
            ->with([
                'contact:id,name,supplier_business_name,contact_id',
                'payment_lines:id,transaction_id,method',
            ]);

        $this->applyLocationAccess($query, $user, 'transactions.location_id', $filters['location_id'] ?? null);

        if (! $user->hasAnyPermission(['sell.view', 'direct_sell.view'])) {
            $canViewOwnSales = $user->hasAnyPermission(['view_own_sell_only', 'access_own_shipping']);
            $canViewCommissionSales = $user->hasAnyPermission(['view_commission_agent_sell', 'access_commission_agent_shipping']);

            if ($canViewOwnSales && $canViewCommissionSales) {
                $query->where(function ($query) use ($user) {
                    $query->where('transactions.created_by', $user->id)
                        ->orWhere('transactions.commission_agent', $user->id);
                });
            } elseif ($canViewOwnSales) {
                $query->where('transactions.created_by', $user->id);
            } elseif ($canViewCommissionSales) {
                $query->where('transactions.commission_agent', $user->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        }
        if (! empty($filters['customer_id'])) {
            $query->where('transactions.contact_id', $filters['customer_id']);
        }
        if (! empty($filters['payment_status'])) {
            $query->where('transactions.payment_status', $filters['payment_status']);
        }
        $this->applyDateFilters($query, $filters, 'transactions.transaction_date');

        $sales = $query->orderByDesc('transactions.transaction_date')
            ->paginate($filters['per_page'] ?? $this->perPage);

        $sales->getCollection()->transform(function ($sale) {
            return [
                'id' => $sale->id,
                'location_id' => $sale->location_id,
                'customer' => $sale->contact,
                'invoice_no' => $sale->invoice_no,
                'transaction_date' => $sale->transaction_date,
                'total_before_tax' => $sale->total_before_tax,
                'discount_amount' => $sale->discount_amount,
                'tax_amount' => $sale->tax_amount,
                'final_total' => $sale->final_total,
                'payment_status' => $sale->payment_status,
                'payment_methods' => $sale->payment_lines->pluck('method')->unique()->values(),
            ];
        });

        return $sales;
    }

    /**
     * List payments associated with sales and opening balances.
     *
     * @queryParam start_date string Inclusive payment start date (YYYY-MM-DD). Example: 2026-10-01
     * @queryParam end_date string Inclusive payment end date (YYYY-MM-DD). Example: 2026-10-31
     * @queryParam location_id integer Filter to a permitted location. Example: 1
     * @queryParam customer_id integer Filter by customer/contact ID. Example: 45
     * @queryParam payment_method string Filter by payment method key. Example: cash
     * @queryParam per_page integer Page size from 1 to 100. Defaults to 10. Example: 25
     * @response 200 {"current_page":1,"data":[{"id":567,"amount":"105.0000","is_return":0,"method":"cash","paid_on":"2026-10-25 10:30:00","payment_ref_no":null,"transaction_no":null,"transaction_id":123,"invoice_no":"INV-0123","customer_id":45,"customer_name":"Example Customer","customer_business_name":null}],"per_page":10,"total":1}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     * @response 422 {"message":"The given data was invalid.","errors":{"start_date":["The start date does not match the format Y-m-d."]}}
     * @response 429 {"message":"Too Many Attempts."}
     */
    public function salesPayments(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'location_id' => 'nullable|integer|min:1',
            'customer_id' => 'nullable|integer|min:1',
            'payment_method' => 'nullable|string|max:50',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $this->validateDateRange($filters);

        $user = Auth::guard('api')->user();
        if (! $user->can('purchase_n_sell_report.view')) {
            return $this->respondUnauthorized();
        }
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $this->denyRestrictedSalesAccess($user);

        $businessId = $user->business_id;
        $childPayments = DB::table('transaction_payments as child_payments')
            ->join('transactions as child_transactions', 'child_payments.transaction_id', '=', 'child_transactions.id')
            ->where('child_payments.business_id', $businessId)
            ->whereNotNull('child_payments.parent_id')
            ->where('child_transactions.business_id', $businessId)
            ->whereIn('child_transactions.type', ['sell', 'opening_balance'])
            ->select('child_payments.parent_id')
            ->selectRaw('MIN(child_payments.transaction_id) as transaction_id')
            ->groupBy('child_payments.parent_id');

        $query = TransactionPayment::query()
            ->leftJoin('transactions as t', 'transaction_payments.transaction_id', '=', 't.id')
            ->leftJoinSub($childPayments, 'child_payment_transactions', function ($join) {
                $join->on('child_payment_transactions.parent_id', '=', 'transaction_payments.id');
            })
            ->leftJoin('transactions as child_t', 'child_payment_transactions.transaction_id', '=', 'child_t.id')
            ->leftJoin('contacts as c', 't.contact_id', '=', 'c.id')
            ->leftJoin('contacts as child_c', 'child_t.contact_id', '=', 'child_c.id')
            ->where('transaction_payments.business_id', $businessId)
            ->where(function ($query) use ($businessId) {
                $query->where(function ($query) use ($businessId) {
                    $query->where('t.business_id', $businessId)
                        ->whereIn('t.type', ['sell', 'opening_balance']);
                })->orWhere(function ($query) use ($businessId) {
                    $query->whereNull('t.id')
                        ->where('child_t.business_id', $businessId)
                        ->whereIn('child_t.type', ['sell', 'opening_balance']);
                });
            })
            ->select([
                'transaction_payments.id',
                'transaction_payments.amount',
                'transaction_payments.is_return',
                'transaction_payments.method',
                'transaction_payments.paid_on',
                'transaction_payments.payment_ref_no',
                'transaction_payments.transaction_no',
            ])
            ->selectRaw('COALESCE(t.id, child_t.id) as transaction_id')
            ->selectRaw('COALESCE(t.invoice_no, child_t.invoice_no) as invoice_no')
            ->selectRaw('COALESCE(c.id, child_c.id) as customer_id')
            ->selectRaw('COALESCE(c.name, child_c.name) as customer_name')
            ->selectRaw('COALESCE(c.supplier_business_name, child_c.supplier_business_name) as customer_business_name');

        $permittedLocations = $user->permitted_locations($businessId);
        if ($permittedLocations !== 'all') {
            $query->where(function ($query) use ($permittedLocations) {
                $query->where(function ($query) use ($permittedLocations) {
                    $query->whereNotNull('t.id')
                        ->whereIn('t.location_id', $permittedLocations);
                })->orWhere(function ($query) use ($permittedLocations) {
                    $query->whereNull('t.id')
                        ->whereIn('child_t.location_id', $permittedLocations);
                });
            });
        }

        if (! empty($filters['location_id'])) {
            $query->where(function ($query) use ($filters) {
                $query->where(function ($query) use ($filters) {
                    $query->whereNotNull('t.id')
                        ->where('t.location_id', $filters['location_id']);
                })->orWhere(function ($query) use ($filters) {
                    $query->whereNull('t.id')
                        ->where('child_t.location_id', $filters['location_id']);
                });
            });
        }
        if (! empty($filters['customer_id'])) {
            $query->where(function ($query) use ($filters) {
                $query->where(function ($query) use ($filters) {
                    $query->whereNotNull('t.id')
                        ->where('t.contact_id', $filters['customer_id']);
                })->orWhere(function ($query) use ($filters) {
                    $query->whereNull('t.id')
                        ->where('child_t.contact_id', $filters['customer_id']);
                });
            });
        }
        if (! empty($filters['payment_method'])) {
            $query->where('transaction_payments.method', $filters['payment_method']);
        }
        if (! empty($filters['start_date'])) {
            $query->whereDate('transaction_payments.paid_on', '>=', $filters['start_date']);
        }
        if (! empty($filters['end_date'])) {
            $query->whereDate('transaction_payments.paid_on', '<=', $filters['end_date']);
        }

        return $query->orderByDesc('transaction_payments.paid_on')
            ->paginate($filters['per_page'] ?? $this->perPage);
    }

    /**
     * List product lines sold in finalized sales.
     *
     * @queryParam start_date string Inclusive transaction start date (YYYY-MM-DD). Example: 2026-10-01
     * @queryParam end_date string Inclusive transaction end date (YYYY-MM-DD). Example: 2026-10-31
     * @queryParam location_id integer Filter to a permitted location. Example: 1
     * @queryParam customer_id integer Filter by customer/contact ID. Example: 45
     * @queryParam category_id integer Filter by product category. Example: 4
     * @queryParam brand_id integer Filter by product brand. Example: 3
     * @queryParam variation_id integer Filter by product variation. Example: 18
     * @queryParam per_page integer Page size from 1 to 100. Defaults to 10. Example: 25
     * @response 200 {"current_page":1,"data":[{"id":789,"transaction_id":123,"invoice_no":"INV-0123","transaction_date":"2026-10-25 10:30:00","location_id":1,"customer_id":45,"customer_name":"Example Customer","product_id":10,"product_name":"Example Product","sku":"SKU-0010","product_variation":"Size","variation_name":"Large","sub_sku":"SKU-0010-L","unit":"Pc(s)","unit_price":"100.0000","unit_sale_price":"105.0000","item_tax":"5.0000","sold_quantity":"1.0000","subtotal":"105.0000"}],"per_page":10,"total":1}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     * @response 422 {"message":"The given data was invalid.","errors":{"start_date":["The start date does not match the format Y-m-d."]}}
     * @response 429 {"message":"Too Many Attempts."}
     */
    public function productSales(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'location_id' => 'nullable|integer|min:1',
            'customer_id' => 'nullable|integer|min:1',
            'category_id' => 'nullable|integer|min:1',
            'brand_id' => 'nullable|integer|min:1',
            'variation_id' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $this->validateDateRange($filters);

        $user = Auth::guard('api')->user();
        if (! $user->can('purchase_n_sell_report.view')) {
            return $this->respondUnauthorized();
        }

        $query = TransactionSellLine::query()
            ->join('transactions as t', 'transaction_sell_lines.transaction_id', '=', 't.id')
            ->join('products as p', 'transaction_sell_lines.product_id', '=', 'p.id')
            ->join('variations as v', 'transaction_sell_lines.variation_id', '=', 'v.id')
            ->join('product_variations as pv', 'v.product_variation_id', '=', 'pv.id')
            ->leftJoin('units as u', 'p.unit_id', '=', 'u.id')
            ->leftJoin('contacts as c', 't.contact_id', '=', 'c.id')
            ->where('t.business_id', $user->business_id)
            ->where('p.business_id', $user->business_id)
            ->where('t.type', 'sell')
            ->where('t.status', 'final')
            ->whereNull('transaction_sell_lines.parent_sell_line_id')
            ->select([
                'transaction_sell_lines.id',
                't.id as transaction_id',
                't.invoice_no',
                't.transaction_date',
                't.location_id',
                'c.id as customer_id',
                'c.name as customer_name',
                'p.id as product_id',
                'p.name as product_name',
                'p.sku',
                'pv.name as product_variation',
                'v.name as variation_name',
                'v.sub_sku',
                'u.short_name as unit',
                'transaction_sell_lines.unit_price_before_discount as unit_price',
                'transaction_sell_lines.unit_price_inc_tax as unit_sale_price',
                'transaction_sell_lines.item_tax',
            ])
            ->selectRaw('(transaction_sell_lines.quantity - transaction_sell_lines.quantity_returned) as sold_quantity')
            ->selectRaw('((transaction_sell_lines.quantity - transaction_sell_lines.quantity_returned) * transaction_sell_lines.unit_price_inc_tax) as subtotal');

        $this->applyLocationAccess($query, $user, 't.location_id', $filters['location_id'] ?? null);
        $this->applySalesOwnership($query, $user, 't.created_by', 't.commission_agent');

        if (! empty($filters['customer_id'])) {
            $query->where('t.contact_id', $filters['customer_id']);
        }
        if (! empty($filters['category_id'])) {
            $query->where('p.category_id', $filters['category_id']);
        }
        if (! empty($filters['brand_id'])) {
            $query->where('p.brand_id', $filters['brand_id']);
        }
        if (! empty($filters['variation_id'])) {
            $query->where('transaction_sell_lines.variation_id', $filters['variation_id']);
        }
        $this->applyDateFilters($query, $filters, 't.transaction_date');

        return $query->orderByDesc('t.transaction_date')
            ->paginate($filters['per_page'] ?? $this->perPage);
    }

    /**
     * Rank products by units sold.
     *
     * @queryParam start_date string Inclusive sale start date (YYYY-MM-DD). Example: 2026-10-01
     * @queryParam end_date string Inclusive sale end date (YYYY-MM-DD). Example: 2026-10-31
     * @queryParam location_id integer Filter to a permitted location. Example: 1
     * @queryParam category_id integer Filter by product category. Example: 4
     * @queryParam sub_category_id integer Filter by product subcategory. Example: 5
     * @queryParam brand_id integer Filter by product brand. Example: 3
     * @queryParam unit_id integer Filter by product unit. Example: 2
     * @queryParam product_type string Filter by single, variable, or combo. Example: single
     * @queryParam limit integer Number of ranked products from 1 to 100. Defaults to 5. Example: 10
     * @response 200 {"data":[{"total_unit_sold":"25.0000","product":"Example Product","unit":"Pc(s)","sku":"SKU-0010"}],"chart":{"labels":["Example Product - SKU-0010 (Pc(s))"],"values":[25]}}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     * @response 422 {"message":"The given data was invalid.","errors":{"start_date":["The start date does not match the format Y-m-d."]}}
     * @response 429 {"message":"Too Many Attempts."}
     */
    public function popularProducts(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d|required_with:end_date',
            'end_date' => 'nullable|date_format:Y-m-d|required_with:start_date',
            'location_id' => 'nullable|integer|min:1',
            'category_id' => 'nullable|integer|min:1',
            'sub_category_id' => 'nullable|integer|min:1',
            'brand_id' => 'nullable|integer|min:1',
            'unit_id' => 'nullable|integer|min:1',
            'product_type' => 'nullable|in:single,variable,combo',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);
        $this->validateDateRange($filters);

        $user = Auth::guard('api')->user();
        if (! $user->can('trending_product_report.view')) {
            return $this->respondUnauthorized();
        }
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $this->denyRestrictedSalesAccess($user);

        $products = $this->productUtil->getTrendingProducts($user->business_id, [
            'start_date' => $filters['start_date'] ?? null,
            'end_date' => $filters['end_date'] ?? null,
            'location_id' => $filters['location_id'] ?? null,
            'category' => $filters['category_id'] ?? null,
            'sub_category' => $filters['sub_category_id'] ?? null,
            'brand' => $filters['brand_id'] ?? null,
            'unit' => $filters['unit_id'] ?? null,
            'product_type' => $filters['product_type'] ?? null,
            'limit' => $filters['limit'] ?? 5,
        ]);

        return response()->json([
            'data' => $products,
            'chart' => [
                'labels' => $products->map(function ($product) {
                    return $product->product.' - '.$product->sku.' ('.$product->unit.')';
                })->values(),
                'values' => $products->pluck('total_unit_sold')->map(function ($quantity) {
                    return (float) $quantity;
                })->values(),
            ],
        ]);
    }

    /**
     * Return purchase and sales totals for the selected period.
     *
     * @queryParam start_date string Inclusive start date (YYYY-MM-DD).
     * @queryParam end_date string Inclusive end date (YYYY-MM-DD).
     * @queryParam location_id integer Filter to a permitted location.
     * @response 200 {"purchase":{"total_purchase_inc_tax":0},"sell":{"total_sell_inc_tax":0},"total_purchase_return":0,"total_sell_return":0,"difference":{"total":0,"due":0}}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function purchaseAndSale(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d|required_with:end_date',
            'end_date' => 'nullable|date_format:Y-m-d|required_with:start_date',
            'location_id' => 'nullable|integer|min:1',
        ]);
        $this->validateDateRange($filters);

        $user = $this->authorizeReport('purchase_n_sell_report.view');
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $this->denyRestrictedSalesAccess($user);
        $locations = $user->permitted_locations($user->business_id);

        $purchase = $this->transactionUtil->getPurchaseTotals(
            $user->business_id,
            $filters['start_date'] ?? null,
            $filters['end_date'] ?? null,
            $filters['location_id'] ?? null,
            null,
            $locations
        );
        $sell = $this->transactionUtil->getSellTotals(
            $user->business_id,
            $filters['start_date'] ?? null,
            $filters['end_date'] ?? null,
            $filters['location_id'] ?? null,
            null,
            $locations
        );
        $returns = $this->transactionUtil->getTransactionTotals(
            $user->business_id,
            ['purchase_return', 'sell_return'],
            $filters['start_date'] ?? null,
            $filters['end_date'] ?? null,
            $filters['location_id'] ?? null,
            null,
            $locations
        );

        return response()->json([
            'purchase' => $purchase,
            'sell' => $sell,
            'total_purchase_return' => $returns['total_purchase_return_inc_tax'] ?? 0,
            'total_sell_return' => $returns['total_sell_return_inc_tax'] ?? 0,
            'difference' => [
                'total' => ($sell['total_sell_inc_tax'] ?? 0) - ($returns['total_sell_return_inc_tax'] ?? 0)
                    - (($purchase['total_purchase_inc_tax'] ?? 0) - ($returns['total_purchase_return_inc_tax'] ?? 0)),
                'due' => ($sell['invoice_due'] ?? 0) - ($purchase['purchase_due'] ?? 0),
            ],
        ]);
    }

    /**
     * Return input, output, and expense tax totals.
     *
     * @queryParam start_date string Inclusive start date (YYYY-MM-DD).
     * @queryParam end_date string Inclusive end date (YYYY-MM-DD).
     * @queryParam location_id integer Filter to a permitted location.
     * @queryParam contact_id integer Filter by contact ID.
     * @response 200 {"input_tax":{"tax_details":[],"total_tax":0},"output_tax":{"tax_details":[],"total_tax":0},"expense_tax":{"tax_details":[],"total_tax":0},"tax_diff":0}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function taxReport(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d|required_with:end_date',
            'end_date' => 'nullable|date_format:Y-m-d|required_with:start_date',
            'location_id' => 'nullable|integer|min:1',
            'contact_id' => 'nullable|integer|min:1',
        ]);
        $this->validateDateRange($filters);

        $user = $this->authorizeReport('tax_report.view');
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $this->denyRestrictedSalesAccess($user);
        $arguments = [
            $user->business_id,
            $filters['start_date'] ?? null,
            $filters['end_date'] ?? null,
            $filters['location_id'] ?? null,
            $filters['contact_id'] ?? null,
        ];

        $input = $this->transactionUtil->getInputTax(...$arguments);
        $output = $this->transactionUtil->getOutputTax(...$arguments);
        $expense = $this->transactionUtil->getExpenseTax(...$arguments);

        return response()->json([
            'input_tax' => $input,
            'output_tax' => $output,
            'expense_tax' => $expense,
            'tax_diff' => ($output['total_tax'] ?? 0) - ($input['total_tax'] ?? 0) - ($expense['total_tax'] ?? 0),
        ]);
    }

    /**
     * Return customer and supplier transaction totals.
     *
     * @queryParam start_date string Inclusive start date (YYYY-MM-DD).
     * @queryParam end_date string Inclusive end date (YYYY-MM-DD).
     * @queryParam location_id integer Filter to a permitted location.
     * @queryParam contact_id integer Filter by contact ID.
     * @queryParam contact_type string Filter by customer, supplier, or both.
     * @queryParam customer_group_id integer Filter by customer group.
     * @response 200 {"current_page":1,"data":[{"contact_id":45,"name":"Example Customer","contact_type":"customer","total_purchase":0,"total_sell":100,"due":100}],"per_page":10,"total":1}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function customerSupplierReport(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'location_id' => 'nullable|integer|min:1',
            'contact_id' => 'nullable|integer|min:1',
            'contact_type' => 'nullable|in:customer,supplier,both',
            'customer_group_id' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $this->validateDateRange($filters);

        $user = $this->authorizeReport('contacts_report.view');
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $this->denyRestrictedSalesAccess($user);

        $query = Contact::query()
            ->join('transactions as t', 'contacts.id', '=', 't.contact_id')
            ->where('contacts.business_id', $user->business_id)
            ->where('t.business_id', $user->business_id)
            ->whereIn('t.type', ['purchase', 'purchase_return', 'sell', 'sell_return', 'opening_balance', 'ledger_discount'])
            ->select([
                'contacts.id as contact_id',
                'contacts.name',
                'contacts.supplier_business_name',
                'contacts.type as contact_type',
                'contacts.customer_group_id',
            ])
            ->selectRaw("SUM(IF(t.type = 'purchase', t.final_total, 0)) as total_purchase")
            ->selectRaw("SUM(IF(t.type = 'purchase_return', t.final_total, 0)) as total_purchase_return")
            ->selectRaw("SUM(IF(t.type = 'sell' AND t.status = 'final', t.final_total, 0)) as total_sell")
            ->selectRaw("SUM(IF(t.type = 'sell_return', t.final_total, 0)) as total_sell_return")
            ->selectRaw("SUM(IF(t.type = 'opening_balance', t.final_total, 0)) as opening_balance")
            ->selectRaw("SUM(IF(t.type = 'purchase', (SELECT COALESCE(SUM(tp.amount), 0) FROM transaction_payments tp WHERE tp.transaction_id = t.id AND tp.business_id = ?), 0)) as purchase_paid", [$user->business_id])
            ->selectRaw("SUM(IF(t.type = 'sell' AND t.status = 'final', (SELECT COALESCE(SUM(IF(tp.is_return = 1, -tp.amount, tp.amount)), 0) FROM transaction_payments tp WHERE tp.transaction_id = t.id AND tp.business_id = ?), 0)) as invoice_received", [$user->business_id])
            ->selectRaw("SUM(IF(t.type = 'sell_return', (SELECT COALESCE(SUM(tp.amount), 0) FROM transaction_payments tp WHERE tp.transaction_id = t.id AND tp.business_id = ?), 0)) as sell_return_paid", [$user->business_id])
            ->selectRaw("SUM(IF(t.type = 'purchase_return', (SELECT COALESCE(SUM(tp.amount), 0) FROM transaction_payments tp WHERE tp.transaction_id = t.id AND tp.business_id = ?), 0)) as purchase_return_received", [$user->business_id])
            ->selectRaw("SUM(IF(t.type = 'opening_balance', (SELECT COALESCE(SUM(IF(tp.is_return = 1, -tp.amount, tp.amount)), 0) FROM transaction_payments tp WHERE tp.transaction_id = t.id AND tp.business_id = ?), 0)) as opening_balance_paid", [$user->business_id])
            ->selectRaw("SUM(IF(t.type = 'ledger_discount' AND t.sub_type = 'sell_discount', t.final_total, 0)) as total_ledger_discount_sell")
            ->selectRaw("SUM(IF(t.type = 'ledger_discount' AND t.sub_type = 'purchase_discount', t.final_total, 0)) as total_ledger_discount_purchase")
            ->groupBy('contacts.id', 'contacts.name', 'contacts.supplier_business_name', 'contacts.type', 'contacts.customer_group_id');

        $this->applyLocationAccess($query, $user, 't.location_id', $filters['location_id'] ?? null);

        if (! empty($filters['contact_id'])) {
            $query->where('contacts.id', $filters['contact_id']);
        }
        if (! empty($filters['contact_type'])) {
            $query->whereIn('contacts.type', [$filters['contact_type'], 'both']);
        }
        if (! empty($filters['customer_group_id'])) {
            $query->where('contacts.customer_group_id', $filters['customer_group_id']);
        }
        $this->applyDateFilters($query, $filters, 't.transaction_date');

        $contacts = $query->orderBy('contacts.name')->paginate($filters['per_page'] ?? $this->perPage);
        $contacts->getCollection()->transform(function ($contact) {
            $openingBalanceDue = $contact->opening_balance - $contact->opening_balance_paid;
            $contact->opening_balance_due = $openingBalanceDue;
            $contact->due = ($contact->total_sell - $contact->invoice_received - $contact->total_ledger_discount_sell)
                - ($contact->total_purchase - $contact->purchase_paid - $contact->total_ledger_discount_purchase)
                - ($contact->total_sell_return - $contact->sell_return_paid)
                + ($contact->total_purchase_return - $contact->purchase_return_received);
            $contact->due += $contact->contact_type === 'supplier' ? -$openingBalanceDue : $openingBalanceDue;

            return $contact;
        });

        return $contacts;
    }

    /**
     * Return finalized sales grouped by customer group.
     *
     * @queryParam start_date string Inclusive start date (YYYY-MM-DD).
     * @queryParam end_date string Inclusive end date (YYYY-MM-DD).
     * @queryParam location_id integer Filter to a permitted location.
     * @queryParam customer_group_id integer Filter by customer group.
     * @response 200 {"data":[{"customer_group_id":1,"name":"Regular","total_sell":100}]}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function customerGroupReport(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'location_id' => 'nullable|integer|min:1',
            'customer_group_id' => 'nullable|integer|min:1',
        ]);
        $this->validateDateRange($filters);

        $user = $this->authorizeReport('contacts_report.view');
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $query = Transaction::query()
            ->leftJoin('customer_groups as cg', 'transactions.customer_group_id', '=', 'cg.id')
            ->where('transactions.business_id', $user->business_id)
            ->where('transactions.type', 'sell')
            ->where('transactions.status', 'final')
            ->select('transactions.customer_group_id', 'cg.name')
            ->selectRaw('SUM(transactions.final_total) as total_sell')
            ->groupBy('transactions.customer_group_id', 'cg.name');

        $this->applyLocationAccess($query, $user, 'transactions.location_id', $filters['location_id'] ?? null);
        $this->applySalesOwnership($query, $user);
        if (! empty($filters['customer_group_id'])) {
            $query->where('transactions.customer_group_id', $filters['customer_group_id']);
        }
        $this->applyDateFilters($query, $filters, 'transactions.transaction_date');

        return response()->json(['data' => $query->orderBy('cg.name')->get()]);
    }

    /**
     * Return stock adjustment totals.
     *
     * @queryParam start_date string Inclusive start date (YYYY-MM-DD).
     * @queryParam end_date string Inclusive end date (YYYY-MM-DD).
     * @queryParam location_id integer Filter to a permitted location.
     * @response 200 {"data":{"total_amount":0,"total_recovered":0,"total_normal":0,"total_abnormal":0}}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function stockAdjustmentReport(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'location_id' => 'nullable|integer|min:1',
        ]);
        $this->validateDateRange($filters);

        $user = $this->authorizeReport('stock_report.view');
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $query = Transaction::query()
            ->where('business_id', $user->business_id)
            ->where('type', 'stock_adjustment')
            ->selectRaw('SUM(final_total) as total_amount')
            ->selectRaw('SUM(total_amount_recovered) as total_recovered')
            ->selectRaw("SUM(IF(adjustment_type = 'normal', final_total, 0)) as total_normal")
            ->selectRaw("SUM(IF(adjustment_type = 'abnormal', final_total, 0)) as total_abnormal");

        $this->applyLocationAccess($query, $user, 'location_id', $filters['location_id'] ?? null);
        $this->applyDateFilters($query, $filters, 'transaction_date');

        return response()->json(['data' => $query->first()]);
    }

    /**
     * Return purchase lines grouped as product purchase details.
     *
     * @queryParam start_date string Inclusive start date (YYYY-MM-DD).
     * @queryParam end_date string Inclusive end date (YYYY-MM-DD).
     * @queryParam location_id integer Filter to a permitted location.
     * @queryParam supplier_id integer Filter by supplier contact ID.
     * @queryParam variation_id integer Filter by variation ID.
     * @queryParam brand_id integer Filter by brand ID.
     * @queryParam per_page integer Page size from 1 to 100. Defaults to 10.
     * @response 200 {"current_page":1,"data":[{"transaction_id":123,"ref_no":"PO-123","supplier_id":45,"product_id":10,"product_name":"Example Product","purchase_quantity":"2.0000","subtotal":"20.0000"}],"per_page":10,"total":1}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function productPurchaseReport(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'location_id' => 'nullable|integer|min:1',
            'supplier_id' => 'nullable|integer|min:1',
            'variation_id' => 'nullable|integer|min:1',
            'brand_id' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $this->validateDateRange($filters);

        $user = $this->authorizeReport('purchase_n_sell_report.view');
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $query = PurchaseLine::query()
            ->join('transactions as t', 'purchase_lines.transaction_id', '=', 't.id')
            ->join('variations as v', 'purchase_lines.variation_id', '=', 'v.id')
            ->join('product_variations as pv', 'v.product_variation_id', '=', 'pv.id')
            ->join('products as p', 'pv.product_id', '=', 'p.id')
            ->leftJoin('contacts as c', 't.contact_id', '=', 'c.id')
            ->leftJoin('units as u', 'p.unit_id', '=', 'u.id')
            ->where('t.business_id', $user->business_id)
            ->where('p.business_id', $user->business_id)
            ->where('t.type', 'purchase')
            ->select([
                'purchase_lines.id',
                't.id as transaction_id',
                't.ref_no',
                't.transaction_date',
                't.location_id',
                'c.id as supplier_id',
                'c.name as supplier_name',
                'c.supplier_business_name',
                'p.id as product_id',
                'p.name as product_name',
                'p.type as product_type',
                'pv.name as product_variation',
                'v.name as variation_name',
                'v.sub_sku',
                'u.short_name as unit',
                'purchase_lines.purchase_price_inc_tax as unit_purchase_price',
                'purchase_lines.quantity',
                'purchase_lines.quantity_returned',
                'purchase_lines.quantity_adjusted',
            ])
            ->selectRaw('(purchase_lines.quantity - purchase_lines.quantity_returned - purchase_lines.quantity_adjusted) as purchase_quantity')
            ->selectRaw('((purchase_lines.quantity - purchase_lines.quantity_returned - purchase_lines.quantity_adjusted) * purchase_lines.purchase_price_inc_tax) as subtotal');

        $this->applyLocationAccess($query, $user, 't.location_id', $filters['location_id'] ?? null);
        if (! empty($filters['supplier_id'])) {
            $query->where('t.contact_id', $filters['supplier_id']);
        }
        if (! empty($filters['variation_id'])) {
            $query->where('purchase_lines.variation_id', $filters['variation_id']);
        }
        if (! empty($filters['brand_id'])) {
            $query->where('p.brand_id', $filters['brand_id']);
        }
        $this->applyDateFilters($query, $filters, 't.transaction_date');

        return $query->orderByDesc('t.transaction_date')->paginate($filters['per_page'] ?? $this->perPage);
    }

    /**
     * Return purchase payments with their related transaction and supplier.
     *
     * @queryParam start_date string Inclusive payment start date (YYYY-MM-DD).
     * @queryParam end_date string Inclusive payment end date (YYYY-MM-DD).
     * @queryParam location_id integer Filter to a permitted location.
     * @queryParam supplier_id integer Filter by supplier contact ID.
     * @queryParam payment_method string Filter by payment method key.
     * @queryParam per_page integer Page size from 1 to 100. Defaults to 10.
     * @response 200 {"current_page":1,"data":[{"id":567,"amount":"20.0000","method":"cash","paid_on":"2026-10-25 10:30:00","transaction_id":123,"supplier_id":45,"supplier_name":"Example Supplier"}],"per_page":10,"total":1}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function purchasePayments(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'location_id' => 'nullable|integer|min:1',
            'supplier_id' => 'nullable|integer|min:1',
            'payment_method' => 'nullable|string|max:50',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $this->validateDateRange($filters);

        $user = $this->authorizeReport('purchase_n_sell_report.view');
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $businessId = $user->business_id;
        $childPayments = DB::table('transaction_payments as child_payments')
            ->join('transactions as child_transactions', 'child_payments.transaction_id', '=', 'child_transactions.id')
            ->where('child_payments.business_id', $businessId)
            ->whereNotNull('child_payments.parent_id')
            ->where('child_transactions.business_id', $businessId)
            ->whereIn('child_transactions.type', ['purchase', 'opening_balance'])
            ->select('child_payments.parent_id')
            ->selectRaw('MIN(child_payments.transaction_id) as transaction_id')
            ->groupBy('child_payments.parent_id');

        $query = TransactionPayment::query()
            ->leftJoin('transactions as t', 'transaction_payments.transaction_id', '=', 't.id')
            ->leftJoinSub($childPayments, 'child_payment_transactions', function ($join) {
                $join->on('child_payment_transactions.parent_id', '=', 'transaction_payments.id');
            })
            ->leftJoin('transactions as child_t', 'child_payment_transactions.transaction_id', '=', 'child_t.id')
            ->leftJoin('contacts as c', 't.contact_id', '=', 'c.id')
            ->leftJoin('contacts as child_c', 'child_t.contact_id', '=', 'child_c.id')
            ->where('transaction_payments.business_id', $user->business_id)
            ->where(function ($query) use ($businessId) {
                $query->where(function ($query) use ($businessId) {
                    $query->where('t.business_id', $businessId)
                        ->whereIn('t.type', ['purchase', 'opening_balance']);
                })->orWhere(function ($query) use ($businessId) {
                    $query->whereNull('t.id')
                        ->where('child_t.business_id', $businessId)
                        ->whereIn('child_t.type', ['purchase', 'opening_balance']);
                });
            })
            ->select([
                'transaction_payments.id',
                'transaction_payments.amount',
                'transaction_payments.method',
                'transaction_payments.paid_on',
                'transaction_payments.payment_ref_no',
                'transaction_payments.transaction_no',
                'transaction_payments.is_return',
            ])
            ->selectRaw('COALESCE(t.id, child_t.id) as transaction_id')
            ->selectRaw('COALESCE(t.ref_no, child_t.ref_no) as ref_no')
            ->selectRaw('COALESCE(c.id, child_c.id) as supplier_id')
            ->selectRaw('COALESCE(c.name, child_c.name) as supplier_name')
            ->selectRaw('COALESCE(c.supplier_business_name, child_c.supplier_business_name) as supplier_business_name')
            ->selectRaw('COALESCE(t.location_id, child_t.location_id) as location_id');

        $permittedLocations = $user->permitted_locations($user->business_id);
        if ($permittedLocations !== 'all') {
            $query->where(function ($query) use ($permittedLocations) {
                $query->where(function ($query) use ($permittedLocations) {
                    $query->whereNotNull('t.id')
                        ->whereIn('t.location_id', $permittedLocations);
                })->orWhere(function ($query) use ($permittedLocations) {
                    $query->whereNull('t.id')
                        ->whereIn('child_t.location_id', $permittedLocations);
                });
            });
        }
        if (! empty($filters['location_id'])) {
            $query->where(function ($query) use ($filters) {
                $query->where(function ($query) use ($filters) {
                    $query->whereNotNull('t.id')
                        ->where('t.location_id', $filters['location_id']);
                })->orWhere(function ($query) use ($filters) {
                    $query->whereNull('t.id')
                        ->where('child_t.location_id', $filters['location_id']);
                });
            });
        }
        if (! empty($filters['supplier_id'])) {
            $query->where(function ($query) use ($filters) {
                $query->where('t.contact_id', $filters['supplier_id'])
                    ->orWhere('child_t.contact_id', $filters['supplier_id']);
            });
        }
        if (! empty($filters['payment_method'])) {
            $query->where('transaction_payments.method', $filters['payment_method']);
        }
        if (! empty($filters['start_date'])) {
            $query->whereDate('transaction_payments.paid_on', '>=', $filters['start_date']);
        }
        if (! empty($filters['end_date'])) {
            $query->whereDate('transaction_payments.paid_on', '<=', $filters['end_date']);
        }

        return $query->orderByDesc('transaction_payments.paid_on')
            ->paginate($filters['per_page'] ?? $this->perPage);
    }

    /**
     * Return expenses grouped by category.
     *
     * @queryParam start_date string Inclusive start date (YYYY-MM-DD).
     * @queryParam end_date string Inclusive end date (YYYY-MM-DD).
     * @queryParam location_id integer Filter to a permitted location.
     * @queryParam category_id integer Filter by expense category.
     * @response 200 {"data":[{"expense_category_id":1,"category":"Supplies","total_expense":25}],"total_expense":25}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function expenseReport(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'location_id' => 'nullable|integer|min:1',
            'category_id' => 'nullable|integer|min:1',
        ]);
        $this->validateDateRange($filters);

        $user = $this->authorizeReport('expense_report.view');
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $query = Transaction::query()
            ->leftJoin('expense_categories as ec', 'transactions.expense_category_id', '=', 'ec.id')
            ->where('transactions.business_id', $user->business_id)
            ->whereIn('transactions.type', ['expense', 'expense_refund'])
            ->select('transactions.expense_category_id', 'ec.name as category')
            ->selectRaw("SUM(IF(transactions.type = 'expense_refund', -transactions.final_total, transactions.final_total)) as total_expense")
            ->groupBy('transactions.expense_category_id', 'ec.name');

        $this->applyLocationAccess($query, $user, 'transactions.location_id', $filters['location_id'] ?? null);
        if (! empty($filters['category_id'])) {
            $query->where('transactions.expense_category_id', $filters['category_id']);
        }
        $this->applyDateFilters($query, $filters, 'transactions.transaction_date');
        $rows = $query->orderBy('ec.name')->get();

        return response()->json([
            'data' => $rows,
            'total_expense' => $rows->sum('total_expense'),
        ]);
    }

    /**
     * Return cash-register totals.
     *
     * @queryParam start_date string Inclusive start date (YYYY-MM-DD).
     * @queryParam end_date string Inclusive end date (YYYY-MM-DD).
     * @queryParam location_id integer Filter to a permitted location.
     * @queryParam user_id integer Filter by register user.
     * @queryParam status string Filter by open or close status.
     * @queryParam per_page integer Page size from 1 to 100. Defaults to 10.
     * @response 200 {"current_page":1,"data":[{"id":1,"status":"close","user_name":"Example User","total_cash_payment":"100.0000"}],"per_page":10,"total":1}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function registerReport(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d|required_with:end_date',
            'end_date' => 'nullable|date_format:Y-m-d|required_with:start_date',
            'location_id' => 'nullable|integer|min:1',
            'user_id' => 'nullable|integer|min:1',
            'status' => 'nullable|in:open,close',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $this->validateDateRange($filters);

        $user = $this->authorizeReport('register_report.view');
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $registers = $this->transactionUtil->registerReport(
            $user->business_id,
            $user->permitted_locations($user->business_id),
            $filters['start_date'] ?? null,
            $filters['end_date'] ?? null,
            $filters['user_id'] ?? null
        );
        if (! empty($filters['location_id'])) {
            $registers->where('cash_registers.location_id', $filters['location_id']);
        }
        if (! empty($filters['status'])) {
            $registers->where('cash_registers.status', $filters['status']);
        }

        return $registers->orderByDesc('cash_registers.created_at')
            ->paginate($filters['per_page'] ?? $this->perPage);
    }

    /**
     * Return sales totals grouped by representative.
     *
     * @queryParam start_date string Inclusive start date (YYYY-MM-DD).
     * @queryParam end_date string Inclusive end date (YYYY-MM-DD).
     * @queryParam location_id integer Filter to a permitted location.
     * @queryParam per_page integer Page size from 1 to 100. Defaults to 10.
     * @response 200 {"current_page":1,"data":[{"user_id":7,"first_name":"Example","last_name":"User","sales_count":2,"total_sales":"100.0000"}],"per_page":10,"total":1}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function salesRepresentativeReport(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'location_id' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $this->validateDateRange($filters);

        $user = $this->authorizeReport('sales_representative.view');
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $query = Transaction::query()
            ->join('users as u', 'transactions.created_by', '=', 'u.id')
            ->where('transactions.business_id', $user->business_id)
            ->where('u.business_id', $user->business_id)
            ->where('transactions.type', 'sell')
            ->where('transactions.status', 'final')
            ->select('u.id as user_id', 'u.first_name', 'u.last_name', 'u.surname')
            ->selectRaw('COUNT(transactions.id) as sales_count')
            ->selectRaw('SUM(transactions.final_total) as total_sales')
            ->groupBy('u.id', 'u.first_name', 'u.last_name', 'u.surname');

        $this->applyLocationAccess($query, $user, 'transactions.location_id', $filters['location_id'] ?? null);
        $this->applySalesOwnership($query, $user);
        $this->applyDateFilters($query, $filters, 'transactions.transaction_date');

        return $query->orderByDesc('total_sales')->paginate($filters['per_page'] ?? $this->perPage);
    }

    /**
     * Return finalized sales grouped by restaurant table.
     *
     * @queryParam start_date string Inclusive start date (YYYY-MM-DD).
     * @queryParam end_date string Inclusive end date (YYYY-MM-DD).
     * @queryParam location_id integer Filter to a permitted location.
     * @response 200 {"data":[{"table_id":1,"table":"Table 1","total_sell":"100.0000"}]}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function tableReport(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'location_id' => 'nullable|integer|min:1',
        ]);
        $this->validateDateRange($filters);

        $user = $this->authorizeReport('purchase_n_sell_report.view');
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $query = ResTable::query()
            ->join('transactions as t', 't.res_table_id', '=', 'res_tables.id')
            ->where('t.business_id', $user->business_id)
            ->where('t.type', 'sell')
            ->where('t.status', 'final')
            ->select('res_tables.id as table_id', 'res_tables.name as table')
            ->selectRaw('SUM(t.final_total) as total_sell')
            ->groupBy('res_tables.id', 'res_tables.name');

        $this->applyLocationAccess($query, $user, 't.location_id', $filters['location_id'] ?? null);
        $this->applySalesOwnership($query, $user, 't.created_by', 't.commission_agent');
        $this->applyDateFilters($query, $filters, 't.transaction_date');

        return response()->json(['data' => $query->orderBy('res_tables.name')->get()]);
    }

    /**
     * Return item purchase-to-sale allocations.
     *
     * @queryParam purchase_start string Purchase start date (YYYY-MM-DD).
     * @queryParam purchase_end string Purchase end date (YYYY-MM-DD).
     * @queryParam sale_start string Sale start date (YYYY-MM-DD).
     * @queryParam sale_end string Sale end date (YYYY-MM-DD).
     * @queryParam location_id integer Filter to a permitted location.
     * @queryParam per_page integer Page size from 1 to 100. Defaults to 10.
     * @response 200 {"current_page":1,"data":[{"product_name":"Example Product","sku":"SKU-0010","purchase_date":"2026-10-20","purchase_ref_no":"PO-123","sale_date":"2026-10-25","invoice_no":"INV-123","quantity":"1.0000"}],"per_page":10,"total":1}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function itemsReport(Request $request)
    {
        $filters = $this->validateQuery($request, [
            'purchase_start' => 'nullable|date_format:Y-m-d',
            'purchase_end' => 'nullable|date_format:Y-m-d',
            'sale_start' => 'nullable|date_format:Y-m-d',
            'sale_end' => 'nullable|date_format:Y-m-d',
            'location_id' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $this->validateDateRange([
            'start_date' => $filters['purchase_start'] ?? null,
            'end_date' => $filters['purchase_end'] ?? null,
        ]);
        $this->validateDateRange([
            'start_date' => $filters['sale_start'] ?? null,
            'end_date' => $filters['sale_end'] ?? null,
        ]);

        $user = $this->authorizeReport('purchase_n_sell_report.view');
        $this->assertPermittedLocation($user, $filters['location_id'] ?? null);
        $this->denyRestrictedSalesAccess($user);
        $permittedLocations = $user->permitted_locations($user->business_id);
        $query = TransactionSellLinesPurchaseLines::query()
            ->leftJoin('transaction_sell_lines as sl', 'sl.id', '=', 'transaction_sell_lines_purchase_lines.sell_line_id')
            ->leftJoin('stock_adjustment_lines as sal', 'sal.id', '=', 'transaction_sell_lines_purchase_lines.stock_adjustment_line_id')
            ->leftJoin('transactions as sale', function ($join) use ($user, $permittedLocations) {
                $join->on('sl.transaction_id', '=', 'sale.id')
                    ->where('sale.business_id', $user->business_id);
                if ($permittedLocations !== 'all') {
                    $join->whereIn('sale.location_id', $permittedLocations);
                }
            })
            ->leftJoin('transactions as adjustment', function ($join) use ($user, $permittedLocations) {
                $join->on('sal.transaction_id', '=', 'adjustment.id')
                    ->where('adjustment.business_id', $user->business_id);
                if ($permittedLocations !== 'all') {
                    $join->whereIn('adjustment.location_id', $permittedLocations);
                }
            })
            ->join('purchase_lines as pl', 'pl.id', '=', 'transaction_sell_lines_purchase_lines.purchase_line_id')
            ->join('transactions as purchase', 'pl.transaction_id', '=', 'purchase.id')
            ->join('products as p', 'pl.product_id', '=', 'p.id')
            ->join('variations as v', 'pl.variation_id', '=', 'v.id')
            ->join('product_variations as pv', 'v.product_variation_id', '=', 'pv.id')
            ->leftJoin('contacts as supplier', 'purchase.contact_id', '=', 'supplier.id')
            ->leftJoin('contacts as customer', 'sale.contact_id', '=', 'customer.id')
            ->where('purchase.business_id', $user->business_id)
            ->where('p.business_id', $user->business_id)
            ->select([
                'transaction_sell_lines_purchase_lines.id',
                'p.name as product_name',
                'v.sub_sku as sku',
                'pv.name as product_variation',
                'v.name as variation_name',
                'purchase.transaction_date as purchase_date',
                'purchase.ref_no as purchase_ref_no',
                'supplier.name as supplier_name',
                'sale.transaction_date as sale_date',
                'sale.invoice_no',
                'customer.name as customer_name',
                'transaction_sell_lines_purchase_lines.quantity',
                'transaction_sell_lines_purchase_lines.qty_returned',
                'transaction_sell_lines_purchase_lines.purchase_line_id',
                'transaction_sell_lines_purchase_lines.sell_line_id',
                'transaction_sell_lines_purchase_lines.stock_adjustment_line_id',
                'adjustment.transaction_date as stock_adjustment_date',
            ]);

        if ($permittedLocations !== 'all') {
            $query->whereIn('purchase.location_id', $permittedLocations);
        }
        if (! empty($filters['location_id'])) {
            $query->where('purchase.location_id', $filters['location_id']);
        }
        if (! empty($filters['purchase_start'])) {
            $query->whereDate('purchase.transaction_date', '>=', $filters['purchase_start']);
        }
        if (! empty($filters['purchase_end'])) {
            $query->whereDate('purchase.transaction_date', '<=', $filters['purchase_end']);
        }
        if (! empty($filters['sale_start'])) {
            $query->whereDate('sale.transaction_date', '>=', $filters['sale_start']);
        }
        if (! empty($filters['sale_end'])) {
            $query->whereDate('sale.transaction_date', '<=', $filters['sale_end']);
        }

        return $query->orderByDesc('purchase.transaction_date')
            ->paginate($filters['per_page'] ?? $this->perPage);
    }

    private function applyLocationAccess(Builder $query, $user, $column, $locationId)
    {
        $permittedLocations = $user->permitted_locations($user->business_id);
        if ($permittedLocations !== 'all') {
            $this->assertPermittedLocation($user, $locationId);
            $query->whereIn($column, $permittedLocations);
        }

        if (! empty($locationId)) {
            $query->where($column, $locationId);
        }
    }

    private function validateQuery(Request $request, array $rules)
    {
        return Validator::make($request->query(), $rules)->validate();
    }

    private function applyDateFilters(Builder $query, array $filters, $column)
    {
        if (! empty($filters['start_date'])) {
            $query->whereDate($column, '>=', $filters['start_date']);
        }
        if (! empty($filters['end_date'])) {
            $query->whereDate($column, '<=', $filters['end_date']);
        }
    }

    private function validateDateRange(array $filters)
    {
        if (! empty($filters['start_date']) && ! empty($filters['end_date'])
            && $filters['end_date'] < $filters['start_date']) {
            throw ValidationException::withMessages([
                'end_date' => ['The end date must be on or after the start date.'],
            ]);
        }
    }

    private function authorizeReport($permission)
    {
        $user = Auth::guard('api')->user();
        abort_unless($user && $user->can($permission), 403, 'Unauthorized action.');

        return $user;
    }

    private function assertPermittedLocation($user, $locationId)
    {
        if (empty($locationId)) {
            return;
        }

        $permittedLocations = $user->permitted_locations($user->business_id);
        abort_unless(
            $permittedLocations === 'all'
                || (is_array($permittedLocations) && in_array((int) $locationId, array_map('intval', $permittedLocations), true)),
            403,
            'Unauthorized location.'
        );
    }

    private function applySalesOwnership(Builder $query, $user, $createdByColumn = 'transactions.created_by', $commissionAgentColumn = 'transactions.commission_agent')
    {
        if ($user->hasAnyPermission(['sell.view', 'direct_sell.view'])
            || ! $user->hasAnyPermission([
                'view_own_sell_only',
                'access_own_shipping',
                'view_commission_agent_sell',
                'access_commission_agent_shipping',
            ])) {
            return;
        }

        $canViewOwnSales = $user->hasAnyPermission(['view_own_sell_only', 'access_own_shipping']);
        $canViewCommissionSales = $user->hasAnyPermission(['view_commission_agent_sell', 'access_commission_agent_shipping']);

        if ($canViewOwnSales && $canViewCommissionSales) {
            $query->where(function ($query) use ($user, $createdByColumn, $commissionAgentColumn) {
                $query->where($createdByColumn, $user->id)
                    ->orWhere($commissionAgentColumn, $user->id);
            });
        } elseif ($canViewOwnSales) {
            $query->where($createdByColumn, $user->id);
        } elseif ($canViewCommissionSales) {
            $query->where($commissionAgentColumn, $user->id);
        } else {
            $query->whereRaw('1 = 0');
        }
    }

    private function denyRestrictedSalesAccess($user)
    {
        if (! $user->hasAnyPermission(['sell.view', 'direct_sell.view'])
            && $user->hasAnyPermission([
                'view_own_sell_only',
                'access_own_shipping',
                'view_commission_agent_sell',
                'access_commission_agent_shipping',
            ])) {
            abort(403, 'The report is not available for restricted sales access.');
        }
    }
}
