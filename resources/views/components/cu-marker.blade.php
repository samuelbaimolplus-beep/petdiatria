@props(['code'])

<span {{ $attributes->class('ml-1 inline-flex whitespace-nowrap rounded border border-indigo-200 bg-indigo-50 px-1.5 py-0.5 align-middle text-[10px] font-semibold leading-tight text-indigo-800 dark:border-indigo-700 dark:bg-indigo-950 dark:text-indigo-200') }}>{{ $code }}</span>
