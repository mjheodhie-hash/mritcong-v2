@php($mritBrandCss = app(\App\Services\SystemCustomization::class)->css())
@if($mritBrandCss !== '')
<style>:root{ {{ $mritBrandCss }} }</style>
@endif
