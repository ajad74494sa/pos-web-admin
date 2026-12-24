@extends('layouts.guest')
@section('title', $title)
@section('content')

<style>
    html,
    body {
        background: #fff !important;
        color: #111 !important;
        color-scheme: light !important;
    }

    .invoice-view {
        background: #fff;
        color: #111;
        width: 100%;
    }

    .invoice-view #invoice_content,
    .invoice-view #invoice_content * {
        color: #111;
    }

    .invoice-view #invoice_content {
        background: #fff;
        width: 100%;
        min-width: 0;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    .invoice-view #invoice_content table {
        max-width: 100% !important;
    }

    .invoice-view #invoice_content img {
        max-width: 100% !important;
        height: auto !important;
    }

    .invoice-view-actions {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 8px;
        align-items: center;
    }

    @media (max-width: 767px) {
        .invoice-view.container {
            width: 100%;
            max-width: 100%;
            padding-left: 8px;
            padding-right: 8px;
        }

        .invoice-view-actions {
            padding: 8px 0;
        }

        .invoice-view .row {
            margin-left: 0;
            margin-right: 0;
        }

        .invoice-view-column {
            width: 100%;
            margin-left: 0;
            border: 0 !important;
            padding-left: 0;
            padding-right: 0;
        }

        .invoice-view #invoice_content {
            font-size: 14px;
        }
    }

    @media print {
        html,
        body {
            background: #fff !important;
        }

        .no-print,
        .invoice-view-actions {
            display: none !important;
        }

        .invoice-view.container,
        .invoice-view-column,
        #invoice_content {
            width: 100% !important;
            max-width: none !important;
            margin: 0 !important;
            padding: 0 !important;
            border: 0 !important;
            overflow: visible !important;
        }
    }
</style>

<div class="container invoice-view">
    <div class="spacer"></div>
    <div class="row">
        <div class="col-md-12 text-right mb-12 invoice-view-actions" >
            @if(!empty($payment_link))
                <a href="{{$payment_link}}" class="btn btn-info no-print" style="margin-right: 20px;"><i class="fas fa-money-check-alt" title="@lang('lang_v1.pay')"></i> @lang('lang_v1.pay')
                </a>
            @endif
            <button type="button" class="tw-dw-btn tw-dw-btn-primary tw-text-white no-print tw-dw-btn-sm" id="print_invoice" 
                 aria-label="Print"><i class="fas fa-print"></i> @lang( 'messages.print' )
            </button>
            @auth
                <a href="{{action([\App\Http\Controllers\SellController::class, 'index'])}}" class="tw-dw-btn tw-dw-btn-success tw-text-white no-print tw-dw-btn-sm" ><i class="fas fa-backward"></i>
                </a>
            @endauth
        </div>
    </div>
    <div class="row">
        <div class="col-md-8 col-md-offset-2 col-sm-12 invoice-view-column" style="border: 1px solid #ccc;">
            <div class="spacer"></div>
            <div id="invoice_content">
                {!! $receipt['html_content'] !!}
            </div>
            <div class="spacer"></div>
        </div>
    </div>
    <div class="spacer"></div>
</div>
@stop
@section('javascript')
<script type="text/javascript">
    $(document).ready(function(){
        var $invoiceContent = $('#invoice_content');

        function setInvoiceResponsiveMode() {
            $invoiceContent.find('table').each(function() {
                var table = this;

                if (typeof table.dataset.originalStyle === 'undefined') {
                    table.dataset.originalStyle = table.getAttribute('style') || '';
                }

                if (window.matchMedia('(max-width: 767px)').matches) {
                    table.style.setProperty('width', '100%', 'important');
                } else {
                    table.setAttribute('style', table.dataset.originalStyle);
                }
            });
        }

        setInvoiceResponsiveMode();
        $(window).on('resize', setInvoiceResponsiveMode);

        $(document).on('click', '#print_invoice', function(){
            $('#invoice_content').printThis();
        });

        window.addEventListener('beforeprint', function() {
            $invoiceContent.find('table').each(function() {
                if (typeof this.dataset.originalStyle !== 'undefined') {
                    this.setAttribute('style', this.dataset.originalStyle);
                }
            });
        });

        window.addEventListener('afterprint', setInvoiceResponsiveMode);
    });
    @if(!empty(request()->input('print_on_load')))
        $(window).on('load', function(){
            $('#invoice_content').printThis();
        });
    @endif
</script>
@endsection