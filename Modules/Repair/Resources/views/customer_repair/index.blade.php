@extends('layouts.auth2')
@section('title', __('repair::lang.repair_status'))
@section('content')
<style>
    .repair-status-page {
        display: flex;
        justify-content: center;
        min-height: calc(100vh - 110px);
        padding: 48px 16px 64px;
        background: #f8fafc;
    }

    .repair-status-card {
        width: 100%;
        max-width: 760px;
        height: fit-content;
        padding: 36px;
        border: 1px solid #e5e7eb;
        border-radius: 20px;
        background: #fff;
        box-shadow: 0 16px 40px rgba(15, 23, 42, .08);
    }

    .repair-status-card h1 {
        margin: 0 0 8px;
        color: #111827;
        font-size: 28px;
        font-weight: 700;
    }

    .repair-status-card .repair-status-intro {
        margin: 0 0 28px;
        color: #6b7280;
    }

    .repair-status-search-row {
        display: grid;
        grid-template-columns: minmax(0, .85fr) minmax(0, 1.15fr);
        gap: 12px;
        margin-bottom: 16px;
    }

    .repair-status-card .form-control {
        height: 48px;
        border-color: #d1d5db;
        border-radius: 10px;
        box-shadow: none;
    }

    .repair-status-card .form-control:focus {
        border-color: #6366f1;
        box-shadow: 0 0 0 3px rgba(99, 102, 241, .14);
    }

    .repair-status-serial {
        position: relative;
        margin-bottom: 20px;
    }

    .repair-status-serial .form-control {
        padding-left: 44px;
    }

    .repair-status-serial i {
        position: absolute;
        top: 16px;
        left: 16px;
        color: #6b7280;
    }

    .repair-status-card .repair-status-submit {
        min-width: 150px;
        height: 46px;
        border: 0;
        border-radius: 10px;
        font-weight: 600;
    }

    .repair-status-results {
        width: 100%;
        max-width: 760px;
        margin: 24px auto 0;
    }

    @media (max-width: 767px) {
        .repair-status-page {
            min-height: calc(100vh - 80px);
            padding: 28px 8px 40px;
        }

        .repair-status-card {
            padding: 24px 18px;
            border-radius: 16px;
        }

        .repair-status-card h1 {
            font-size: 24px;
        }

        .repair-status-search-row {
            grid-template-columns: 1fr;
            gap: 10px;
        }

        .repair-status-card .repair-status-submit {
            width: 100%;
        }
    }
</style>

@php
    $search_options = [
        'job_sheet_no' => __('repair::lang.job_sheet_no'),
        'invoice_no' => __('sale.invoice_no'),
    ];
    $placeholder = __('repair::lang.job_sheet_or_invoice_no');

    if (config('repair.enable_repair_check_using_mobile_num')) {
        $search_options['mobile_num'] = __('lang_v1.mobile_number');
        $placeholder .= ' / ' . __('lang_v1.mobile_number');
    }
@endphp

<main class="repair-status-page">
    <section class="repair-status-card" aria-labelledby="repair-status-title">
        <h1 id="repair-status-title">{{ __('repair::lang.repair_status') }}</h1>
        <p class="repair-status-intro">{{ __('repair::lang.job_sheet_or_invoice_no') }}</p>

        <form method="POST"
            action="{{ action([\Modules\Repair\Http\Controllers\CustomerRepairStatusController::class, 'postRepairStatus']) }}"
            id="check_repair_status">
            <div class="repair-status-search-row">
                {!! Form::select('search_type', $search_options, null, ['class' => 'form-control', 'aria-label' => __('repair::lang.repair_status')]) !!}
                {!! Form::text('search_number', null, ['class' => 'form-control', 'required', 'placeholder' => $placeholder, 'aria-label' => $placeholder]) !!}
            </div>

            <div class="repair-status-serial">
                <i class="fas fa-microchip" aria-hidden="true"></i>
                <input type="text" name="serial_no" class="form-control" id="repair_serial_no"
                    placeholder="@lang('repair::lang.serial_no')" aria-label="@lang('repair::lang.serial_no')">
            </div>

            <button type="submit" class="repair-status-submit theme-btn-bg tw-text-white ladda-button">
                @lang('lang_v1.search')
            </button>
        </form>
    </section>
</main>
<div class="repair_status_details repair-status-results"></div>
@endsection
@section('javascript')
<script type="text/javascript">
	$(document).ready(function(){
		$(document).on('submit', 'form#check_repair_status', function(e) {
	        e.preventDefault();
		    var data = $('form#check_repair_status').serialize();
		    var url = $('form#check_repair_status').attr('action');
		    var ladda = Ladda.create(document.querySelector('.ladda-button'));
	    	ladda.start();
		    $.ajax({
		        method: 'POST',
		        url: url,
		        dataType: 'json',
		        data: data,
		        success: function(result) {
		        	ladda.stop();
		            if (result.success) {
		            	$(".repair_status_details").html(result.repair_html);
		                toastr.success(result.msg);
		            } else {
		                toastr.error(result.msg);
		            }
		        }
		    });
	   	});
	});
</script>
@endsection