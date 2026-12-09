@inject('request', 'Illuminate\Http\Request')

<div class="container-fluid">
    <div class="tw-flex tw-flex-wrap tw-items-center tw-justify-between tw-gap-x-4 tw-gap-y-2 tw-px-4 tw-py-2">
        <div class="tw-flex tw-flex-wrap tw-items-center tw-gap-3">
            <a href="{{ url('/') }}" class="tw-shrink-0">
                <img src="{{ asset('uploads/cms/logo.png') }}" alt="KR Soft Pos"
                    class="tw-h-12 tw-w-12 tw-object-contain" />
            </a>

            @if (config('constants.SHOW_REPAIR_STATUS_LOGIN_SCREEN') && Route::has('repair-status'))
                <a class="tw-text-white tw-font-medium tw-text-sm md:tw-text-base hover:tw-text-white"
                    href="{{ action([\Modules\Repair\Http\Controllers\CustomerRepairStatusController::class, 'index']) }}">
                    @lang('repair::lang.repair_status')
                </a>
            @endif

            @if (Route::has('member_scanner'))
                <a class="tw-text-white tw-font-medium tw-text-sm md:tw-text-base hover:tw-text-white"
                    href="{{ action([\Modules\Gym\Http\Controllers\MemberController::class, 'member_scanner']) }}">
                    @lang('gym::lang.gym_member_profile')
                </a>
            @endif
        </div>

        <div class="tw-flex tw-flex-wrap tw-items-center tw-justify-end tw-gap-3 md:tw-gap-10">
            @if (!($request->segment(1) == 'business' && $request->segment(2) == 'register') && $request->segment(1) != 'login')
                <a class="tw-text-white tw-font-medium tw-text-sm md:tw-text-base hover:tw-text-white"
                    href="{{ action([\App\Http\Controllers\Auth\LoginController::class, 'login']) }}@if (!empty(request()->lang)) {{ '?lang=' . request()->lang }} @endif">{{ __('business.sign_in') }}</a>
            @endif
            <!-- Register  -->
            <div
                class="tw-border-2 tw-border-white tw-rounded-full tw-h-10 md:tw-h-12 tw-w-24 tw-flex tw-items-center tw-justify-center">
                @if (!($request->segment(1) == 'business' && $request->segment(2) == 'register'))

                    <!-- Register Url -->
                    @if (config('constants.allow_registration'))
                        <a href="{{route('business.getRegister')}}@if(!empty(request()->lang)){{'?lang='.request()->lang}}@endif"
                            class="tw-text-white tw-font-medium tw-text-sm md:tw-text-base hover:tw-text-white">{{ __('business.register') }}
                        </a>

                        <!-- pricing url -->
                        @if (Route::has('pricing') && config('app.env') != 'demo' && $request->segment(1) != 'pricing')
                            <a class="tw-text-white tw-font-medium tw-text-sm md:tw-text-base hover:tw-text-white"
                                href="{{ action([\Modules\Superadmin\Http\Controllers\PricingController::class, 'index']) }}">@lang('superadmin::lang.pricing')</a>
                        @endif
                    @endif
                @endif
            </div>
            @include('layouts.partials.language_btn')
        </div>
    </div>
</div>
