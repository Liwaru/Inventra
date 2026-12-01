@if ($loan->status === 'pending')
    <section class="workspace-card operation-stack">
        <h2>Keputusan petugas</h2>
        <div class="operation-form-grid">
            <form class="operation-stack" method="post" action="{{ route('borrowings.transition', [$loan, 'approve']) }}" data-operation-submit>
                @csrf <p class="operation-meta">Sistem memeriksa ulang semua unit sebelum pengajuan disetujui.</p>
                <button class="inventra-button operation-button" type="submit">Setujui peminjaman</button>
            </form>
            <form class="operation-stack" method="post" action="{{ route('borrowings.transition', [$loan, 'reject']) }}" data-operation-submit>
                @csrf <x-field name="reason" label="Alasan penolakan" type="textarea" rows="2" required maxlength="2500"/>
                <button class="operation-secondary operation-danger" type="submit">Tolak peminjaman</button>
            </form>
        </div>
    </section>
@endif
