<div class="unit-photo">
    @if ($unit->photo_path)
        <img src="{{ route('inventory.photo', $unit) }}" alt="Foto {{ $unit->type->name }}" loading="lazy">
    @else
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 8 8-4 8 4v9l-8 4-8-4zM4 8l8 4 8-4m-8 4v9"/></svg>
        <span>Foto belum tersedia</span>
    @endif
</div>
