@props([
    'padding' => true,
])

<div
    {{ $attributes->merge(['class' => 'rounded-xl border border-slate-200 bg-white shadow-soft '.($padding ? 'p-4 sm:p-5' : '')]) }}
>
    {{ $slot }}
</div>
