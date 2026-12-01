@props(['route', 'label', 'pattern', 'icon'])

<a href="{{ route($route) }}" @if (request()->routeIs(...(array) $pattern)) aria-current="page" @endif>
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg>
    {{ $label }}
</a>
