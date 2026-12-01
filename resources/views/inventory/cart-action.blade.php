@if(in_array($unit->id, session(\App\Http\Controllers\BorrowingController::CART, []), true))
    <a class="operation-secondary" href="{{ route('borrowings.cart') }}">Sudah dalam daftar</a>
@elseif($unit->isAvailable())
    <form method="post" action="{{ route('borrowings.cart.add', $unit) }}" data-operation-submit>
        @csrf
        <button class="inventra-button operation-button" type="submit" aria-label="Tambah {{ $unit->code }} ke daftar">Tambah ke daftar</button>
    </form>
@endif
