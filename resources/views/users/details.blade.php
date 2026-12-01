<dl class="operation-detail">
    <div><dt>Nama</dt><dd>{{ $user->name }}</dd></div>
    <div><dt>Username</dt><dd>{{ $user->username ?? '—' }}</dd></div>
    <div><dt>Email</dt><dd>{{ $user->email ?? '—' }}</dd></div>
    <div><dt>Role</dt><dd>{{ $user->role?->label() ?? 'Belum ditetapkan' }}</dd></div>
    <div><dt>Status</dt><dd>Aktif</dd></div>
    <div><dt>Dibuat pada</dt><dd>{{ \App\Support\SchoolTime::display($user->created_at) }}</dd></div>
    <div><dt>Terakhir diperbarui</dt><dd>{{ \App\Support\SchoolTime::display($user->updated_at) }}</dd></div>
</dl>
