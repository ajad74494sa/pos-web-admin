@extends('cms::frontend.layouts.app')
@section('title', $page->title)
@includeIf('cms::frontend.layouts.header')
@section('content')
<div class="article-block space-between-blocks">
    <div class="container col-xxl-10 px-xxl-0">
        <div class="article col-xl-10 mx-auto">
            <div class="px-4 mb-4 text-center">
                <h1 class="article-block__title">
                    {{$page->title}}
                </h1>
            </div>
            @if(!empty($page->feature_image))
                <div class="article-block__header mb-5 py-4 px-xxl-5">
                    <img src="{{$page->feature_image_url ?? asset('modules/cms/img/default.png')}}"
                    alt="{{ $page->title }}" class="article-block__header-img w-100" loading="lazy">
                </div>
            @endif
            {!!$page->content!!}
        </div>
    </div>
</div>
@endsection
@section('javascript')
<script type="text/javascript">
    document.addEventListener("DOMContentLoaded", function() {
        new Sticky("[sticky]");
    });
</script>
@endsection