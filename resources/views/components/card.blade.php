@props([
    'padding' => true,
])

<div
    {{ $attributes->merge(['class' => 'rounded-xl border border-slate-200 bg-white shadow-soft dark:border-slate-800 dark:bg-slate-900 '.($padding ? 'p-4 sm:p-5' : '')]) }}
>
    {{ $slot }}
</div>
