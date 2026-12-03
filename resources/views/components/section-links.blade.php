@props(['links', 'label', 'current' => null])

<nav aria-label="{{ $label }}" {{ $attributes->class('flex flex-wrap gap-2') }}>
    @foreach (array_filter($links) as $name => $href)
        <a href="{{ $href }}" @if ($current === $href) aria-current="page" @endif
            @class([
                'focus-ring inline-flex min-h-10 items-center rounded-lg border px-3 py-2 text-sm font-semibold',
                'border-primary-200 bg-primary-50 text-primary-800 dark:border-primary-700 dark:bg-primary-950 dark:text-primary-200' => $current === $href,
                'border-slate-200 bg-white text-slate-700 hover:border-primary-400 hover:text-primary-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200' => $current !== $href,
            ])>
            {{ $name }}
        </a>
    @endforeach
</nav>
