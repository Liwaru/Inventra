@props(['value', 'labels'])
<span class="operation-state" data-state="{{ $value }}">{{ $labels[$value] ?? $value }}</span>
