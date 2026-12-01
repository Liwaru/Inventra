<article class="workspace-card operation-stack borrowing-item" id="unit-{{ $item->id }}">
    <div class="operation-heading">
        <div><h3>{{ $item->unit->type->name }}</h3><p>{{ $item->unit->code }}</p></div>
        <div class="operation-states">
            <x-state :value="$item->status" :labels="\App\Models\Borrowing::STATUSES"/>
            @if($itemScheduleStatus = \App\Support\SchoolSchedule::statusFor($loan, $item->status))
                <x-state :value="$itemScheduleStatus" :labels="\App\Support\SchoolSchedule::STATUS_LABELS"/>
            @endif
        </div>
    </div>
    @if($item->handed_over_at || $item->returned_at)
        <dl class="operation-detail">
            @if($item->handed_over_at)
                <div><dt>Serah terima</dt><dd>{{ \App\Support\SchoolTime::display($item->handed_over_at) }} · {{ $item->handoverOfficer?->name ?? '—' }}</dd></div>
                <div><dt>Kondisi saat diserahkan</dt><dd>{{ \App\Models\EquipmentUnit::CONDITIONS[$item->initial_condition] ?? '—' }}</dd></div>
                @if($item->handover_notes)<div><dt>Catatan penyerahan</dt><dd>{{ $item->handover_notes }}</dd></div>@endif
            @endif
            @if($item->returned_at)
                <div><dt>Pengembalian aktual</dt><dd>{{ \App\Support\SchoolTime::display($item->returned_at) }} · {{ $item->returnOfficer?->name ?? '—' }}</dd></div>
                @if($item->wasReturnedLate($loan))
                    <div><dt>Catatan jadwal</dt><dd>Kembali lewat batas pengembalian</dd></div>
                @endif
                <div><dt>Kondisi saat kembali</dt><dd>{{ \App\Models\EquipmentUnit::CONDITIONS[$item->return_condition] ?? '—' }}</dd></div>
                @if($item->return_notes)<div><dt>Catatan pengembalian</dt><dd>{{ $item->return_notes }}</dd></div>@endif
            @endif
        </dl>
    @endif
    @if($item->status === 'approved' || $item->status === 'borrowed')
        @can('manage-borrowings')
            @php($handover = $item->status === 'approved')
            @if(!$handover || \App\Support\SchoolSchedule::canHandover($loan))
            <form class="operation-stack item-action" method="post" action="{{ route('borrowings.transition', [$loan, $handover ? 'handover' : 'return']) }}" data-operation-submit>
                @csrf
                <input type="hidden" name="item_id" value="{{ $item->id }}">
                <div class="operation-form-grid">
                    <x-select name="condition" :prefix="'item-'.$item->id.'-'" :label="$handover ? 'Kondisi awal alat' : 'Kondisi saat kembali'" :options="\App\Models\EquipmentUnit::CONDITIONS" required/>
                    <x-field name="notes" :prefix="'item-'.$item->id.'-'" :label="$handover ? 'Catatan penyerahan' : 'Catatan pemeriksaan'" maxlength="2500"/>
                </div>
                <button class="inventra-button operation-button" type="submit">{{ $handover ? 'Konfirmasi penyerahan' : 'Konfirmasi pengembalian' }}</button>
            </form>
            @endif
            @if($handover)
                @php($dialogId = 'release-'.$item->id)
                <form method="post" action="{{ route('borrowings.transition', [$loan, 'release']) }}" data-confirm="{{ $dialogId }}">
                    @csrf<input type="hidden" name="item_id" value="{{ $item->id }}">
                    <button class="operation-secondary operation-danger" type="submit">Batalkan penyerahan unit</button>
                </form>
                <dialog id="{{ $dialogId }}" class="operation-dialog" aria-labelledby="{{ $dialogId }}-title">
                    <form method="dialog" class="operation-stack">
                        <h2 id="{{ $dialogId }}-title">Batalkan penyerahan {{ $item->unit->code }}?</h2>
                        <p class="operation-meta">Unit lain tetap mengikuti status masing-masing.</p>
                        <div class="operation-actions">
                            <button class="operation-secondary" value="cancel" autofocus>Kembali</button>
                            <button class="inventra-button operation-button" value="confirm">Batalkan unit</button>
                        </div>
                    </form>
                </dialog>
            @endif
        @endcan
    @endif
    @can('use-catalog')
        @if(in_array($item->status, ['borrowed', 'returned'], true))
            <a class="operation-link" href="{{ route('damage.create', ['borrowing' => $loan->id, 'equipment_unit' => $item->equipment_unit_id]) }}">Laporkan kerusakan {{ $item->unit->code }}</a>
        @endif
    @endcan
</article>
