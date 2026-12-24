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
    }

    .invoice-view #invoice_content,
    .invoice-view #invoice_content * {
        color: #111;
    }

    .invoice-view #invoice_content {
        background: #fff;
        overflow-x: auto;
    }

    @media (max-width: 767px) {
        .invoice-view.container {
            width: 100%;
            padding-left: 8px;
            padding-right: 8px;
        }

        .invoice-view-actions {
            padding: 8px 0;
        }

        .invoice-view-column {
            width: 100%;
            margin-left: 0;
            border: 0 !important;
            padding-left: 0;
            padding-right: 0;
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
        $(document).on('click', '#print_invoice', function(){
            $('#invoice_content').printThis();
        });
    });
    @if(!empty(request()->input('print_on_load')))
        $(window).on('load', function(){
            $('#invoice_content').printThis();
        });
    @endif
</script>
@endsection