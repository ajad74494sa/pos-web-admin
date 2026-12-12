@extends('layouts.app')

@section('title', 'Customer summary')

@section('css')
    <style>
        .customer-summary-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            width: 100%;
            max-width: 1160px;
            margin: 0 auto;
            padding: 28px 24px 12px;
        }

        .customer-summary-heading h1 {
            margin: 6px 0;
            color: #111827;
            font-size: clamp(22px, 3vw, 28px);
            font-weight: 700;
            line-height: 1.2;
        }

        .customer-summary-heading p,
        .customer-summary-eyebrow {
            margin: 0;
            color: #6b7280;
        }

        .customer-summary-eyebrow {
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .06em;
            text-transform: uppercase;
        }

        .customer-summary-heading p {
            max-width: 620px;
            line-height: 1.5;
        }

        .customer-summary-back {
            flex: 0 0 auto;
            padding: 10px 14px;
            border-radius: 10px;
            font-weight: 600;
        }

        .customer-summary-page {
            width: 100%;
            max-width: 1160px;
            margin: 0 auto;
            padding: 12px 24px 32px;
        }

        .customer-summary-page .customer-summary-overview,
        .customer-summary-page .customer-summary-card,
        .customer-summary-page .customer-summary-stat {
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 5px 18px rgba(15, 23, 42, .045);
        }

        .customer-summary-page .customer-summary-overview {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: center;
            gap: 20px;
            margin-bottom: 16px;
            padding: 20px 22px;
        }

        .customer-summary-person {
            display: flex;
            align-items: center;
            gap: 16px;
            min-width: 0;
        }

        .customer-summary-person-icon {
            display: flex;
            flex: 0 0 52px;
            align-items: center;
            justify-content: center;
            width: 52px;
            height: 52px;
            border-radius: 16px;
            background: #eef2ff;
            color: #4f46e5;
            font-size: 20px;
        }

        .customer-summary-person h2 {
            margin: 4px 0;
            color: #111827;
            font-size: clamp(17px, 2.2vw, 20px);
            font-weight: 700;
            line-height: 1.3;
            overflow-wrap: anywhere;
        }

        .customer-summary-phone,
        .customer-summary-shared-by {
            color: #6b7280;
            font-size: 13px;
        }

        .customer-summary-phone {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            direction: ltr;
            unicode-bidi: isolate;
        }

        .customer-summary-shared-by {
            display: flex;
            align-items: center;
            gap: 10px;
            max-width: 100%;
            padding: 10px 14px;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            background: #f9fafb;
            overflow-wrap: anywhere;
        }

        .customer-summary-shared-by > i {
            flex: 0 0 auto;
            color: #4f46e5;
        }

        .customer-summary-shared-by-label {
            display: block;
            margin-bottom: 2px;
            color: #6b7280;
            font-size: 11px;
        }

        .customer-summary-shared-by strong {
            color: #374151;
            line-height: 1.4;
        }

        .customer-summary-metrics {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }

        .customer-summary-page .customer-summary-stat {
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: center;
            min-width: 0;
            min-height: 112px;
            padding: 18px;
            transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease;
        }

        .customer-summary-page .customer-summary-stat:hover {
            transform: translateY(-2px);
            border-color: #d1d5db;
            box-shadow: 0 9px 22px rgba(15, 23, 42, .08);
        }

        .customer-summary-stat-icon {
            display: flex;
            position: absolute;
            top: 16px;
            inset-inline-end: 16px;
            align-items: center;
            justify-content: center;
            width: 42px;
            height: 42px;
            border-radius: 13px;
            font-size: 17px;
        }

        .customer-summary-stat-icon.sales {
            background: #eff6ff;
            color: #2563eb;
        }

        .customer-summary-stat-icon.total {
            background: #ecfdf5;
            color: #059669;
        }

        .customer-summary-stat-icon.paid {
            background: #f5f3ff;
            color: #7c3aed;
        }

        .customer-summary-stat-icon.balance {
            background: #fffbeb;
            color: #d97706;
        }

        .customer-summary-stat-label {
            display: block;
            max-width: calc(100% - 50px);
            margin-bottom: 10px;
            color: #6b7280;
            font-size: 12px;
            line-height: 1.35;
        }

        .customer-summary-stat-value {
            display: block;
            color: #111827;
            font-size: clamp(14px, 1.5vw, 17px);
            font-weight: 700;
            line-height: 1.35;
            overflow-wrap: anywhere;
        }

        .customer-summary-card {
            overflow: hidden;
        }

        .customer-summary-card-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 18px 20px;
            border-bottom: 1px solid #e5e7eb;
        }

        .customer-summary-card-heading h2 {
            margin: 0;
            color: #111827;
            font-size: 17px;
            font-weight: 700;
        }

        .customer-summary-card-heading span {
            color: #6b7280;
            font-size: 12px;
        }

        .customer-summary-transaction-count {
            flex: 0 0 auto;
            padding: 5px 9px;
            border-radius: 999px;
            background: #f3f4f6;
            font-weight: 600;
        }

        .customer-summary-page .table {
            margin-bottom: 0;
        }

        .customer-summary-page .table > thead > tr > th {
            padding: 13px 16px;
            border-bottom: 1px solid #e5e7eb;
            background: #f9fafb;
            color: #4b5563;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .customer-summary-page .table > tbody > tr > td {
            padding: 14px 16px;
            border-top: 1px solid #f3f4f6;
            vertical-align: middle;
        }

        .customer-summary-invoice {
            color: #2563eb;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .customer-summary-payment-status {
            display: inline-block;
            padding: 4px 9px;
            border-radius: 999px;
            background: #f3f4f6;
            color: #4b5563;
            font-size: 11px;
            font-weight: 600;
        }

        .customer-summary-empty {
            padding: 36px 16px !important;
            color: #6b7280;
            text-align: center;
        }

        .customer-summary-empty i {
            display: block;
            margin-bottom: 8px;
            color: #9ca3af;
            font-size: 22px;
        }

        @media (max-width: 991px) {
            .customer-summary-metrics {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 680px) {
            .customer-summary-heading,
            .customer-summary-page .customer-summary-overview {
                align-items: flex-start;
                flex-direction: column;
            }

            .customer-summary-heading {
                padding: 22px 16px 10px;
            }

            .customer-summary-back {
                align-self: flex-start;
            }

            .customer-summary-page {
                padding: 10px 16px 24px;
            }

            .customer-summary-page .customer-summary-overview {
                display: flex;
                gap: 16px;
                padding: 16px;
            }

            .customer-summary-person {
                width: 100%;
            }

            .customer-summary-shared-by {
                align-self: flex-start;
            }

            .customer-summary-metrics {
                gap: 10px;
                margin-bottom: 14px;
            }

            .customer-summary-page .customer-summary-stat {
                min-height: 104px;
                padding: 14px;
            }

            .customer-summary-stat-value {
                font-size: 14px;
            }

            .customer-summary-card-heading {
                padding: 15px 16px;
            }
        }

        @media (max-width: 600px) {
            .customer-summary-table-responsive {
                overflow: visible;
                border: 0;
            }

            .customer-summary-page .customer-summary-table {
                display: block;
                width: 100%;
            }

            .customer-summary-table > thead {
                position: absolute;
                width: 1px;
                height: 1px;
                padding: 0;
                margin: -1px;
                overflow: hidden;
                clip: rect(0, 0, 0, 0);
                white-space: nowrap;
                border: 0;
            }

            .customer-summary-table > tbody {
                display: grid;
                gap: 10px;
                padding: 12px;
            }

            .customer-summary-page .customer-summary-table > tbody > tr:not(.customer-summary-empty-row) {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 14px 12px;
                padding: 14px;
                border: 1px solid #e5e7eb;
                border-radius: 12px;
                background: #fff;
            }

            .customer-summary-page .customer-summary-table > tbody > tr > td {
                display: block;
                min-width: 0;
                padding: 0;
                border: 0;
                text-align: start;
                overflow-wrap: anywhere;
            }

            .customer-summary-table > tbody > tr > td[data-label]::before {
                display: block;
                margin-bottom: 5px;
                color: #6b7280;
                content: attr(data-label);
                font-size: 11px;
                font-weight: 600;
            }

            .customer-summary-page .customer-summary-table > tbody > tr.customer-summary-empty-row {
                display: block;
                border: 0;
                background: transparent;
            }

            .customer-summary-page .customer-summary-table > tbody > tr > td.customer-summary-empty {
                padding: 24px 12px !important;
                text-align: center;
            }

            .customer-summary-card-heading {
                align-items: flex-start;
            }
        }

        @media (max-width: 380px) {
            .customer-summary-heading,
            .customer-summary-page {
                padding-right: 12px;
                padding-left: 12px;
            }

            .customer-summary-metrics {
                gap: 8px;
            }

            .customer-summary-page .customer-summary-stat {
                min-height: 100px;
                padding: 12px;
            }

            .customer-summary-stat-icon {
                top: 12px;
                inset-inline-end: 12px;
                width: 36px;
                height: 36px;
                font-size: 15px;
            }

            .customer-summary-stat-label {
                max-width: calc(100% - 42px);
                font-size: 11px;
            }
        }
    </style>
@endsection

@section('content')
    <section class="content-header customer-summary-heading">
        <div>
            <span class="customer-summary-eyebrow">Customer account</span>
            <h1>Customer summary</h1>
            <p>Sales and payment overview shared by {{ $sourceBusiness->name }}.</p>
        </div>
        <a href="{{ action([\App\Http\Controllers\ContactController::class, 'index'], ['type' => 'customer']) }}"
            class="btn btn-default customer-summary-back">
            <i class="fa fa-arrow-left" aria-hidden="true"></i>
            Back to customers
        </a>
    </section>

    <section class="content customer-summary-page">
        <div class="customer-summary-overview">
            <div class="customer-summary-person">
                <span class="customer-summary-person-icon">
                    <i class="fa fa-user" aria-hidden="true"></i>
                </span>
                <div>
                    <span class="customer-summary-eyebrow">Customer</span>
                    <h2>{{ $contact->name ?? 'Customer' }}</h2>
                    <span class="customer-summary-phone">
                        <i class="fa fa-phone" aria-hidden="true"></i>
                        {{ $contact->mobile ?? $registry->phone_normalized ?? '-' }}
                    </span>
                </div>
            </div>
            <div class="customer-summary-shared-by">
                <i class="fa fa-building" aria-hidden="true"></i>
                <span>
                    <span class="customer-summary-shared-by-label">Shared by</span>
                    <strong>{{ $sourceBusiness->name }}</strong>
                </span>
            </div>
        </div>

        @php
            $currencyCode = optional($sourceBusiness->currency)->code;
        @endphp
        <div class="customer-summary-metrics">
            <div class="customer-summary-stat">
                <span class="customer-summary-stat-icon sales"><i class="fa fa-shopping-cart" aria-hidden="true"></i></span>
                <div>
                    <span class="customer-summary-stat-label">Completed sales</span>
                    <span class="customer-summary-stat-value">{{ number_format($saleCount) }}</span>
                </div>
            </div>
            <div class="customer-summary-stat">
                <span class="customer-summary-stat-icon total"><i class="fa fa-line-chart" aria-hidden="true"></i></span>
                <div>
                    <span class="customer-summary-stat-label">Total sales</span>
                    <span class="customer-summary-stat-value">{{ number_format($totalSales, 2) }} {{ $currencyCode }}</span>
                </div>
            </div>
            <div class="customer-summary-stat">
                <span class="customer-summary-stat-icon paid"><i class="fa fa-credit-card" aria-hidden="true"></i></span>
                <div>
                    <span class="customer-summary-stat-label">Payments received</span>
                    <span class="customer-summary-stat-value">{{ number_format($totalPaid, 2) }} {{ $currencyCode }}</span>
                </div>
            </div>
            <div class="customer-summary-stat">
                <span class="customer-summary-stat-icon balance"><i class="fa fa-balance-scale" aria-hidden="true"></i></span>
                <div>
                    <span class="customer-summary-stat-label">Balance due</span>
                    <span class="customer-summary-stat-value">{{ number_format($balanceDue, 2) }} {{ $currencyCode }}</span>
                </div>
            </div>
        </div>

        <div class="customer-summary-card">
            <div class="customer-summary-card-heading">
                <h2>Recent sales</h2>
                <span class="customer-summary-transaction-count">{{ $recentSales->count() }} transactions</span>
            </div>
            <div class="table-responsive customer-summary-table-responsive">
                <table class="table table-hover customer-summary-table" aria-label="Recent sales">
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Date</th>
                            <th>Payment status</th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentSales as $sale)
                            <tr>
                                <td data-label="Invoice"><span class="customer-summary-invoice">{{ $sale->invoice_no }}</span></td>
                                <td data-label="Date">{{ @format_date($sale->transaction_date) }}</td>
                                <td data-label="Payment status">
                                    <span class="customer-summary-payment-status">
                                        {{ ucfirst((string) ($sale->payment_status ?: 'unknown')) }}
                                    </span>
                                </td>
                                <td data-label="Total" class="text-right">{{ number_format((float) $sale->final_total, 2) }} {{ $currencyCode }}</td>
                            </tr>
                        @empty
                            <tr class="customer-summary-empty-row">
                                <td colspan="4" class="customer-summary-empty">
                                    <i class="fa fa-inbox" aria-hidden="true"></i>
                                    No completed sales for this customer in this business.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endsection
