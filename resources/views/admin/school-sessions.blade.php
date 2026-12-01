@extends('layouts.workspace')
@section('title', 'Jadwal sesi')

@section('workspace')
    <div class="operation-heading">
        <div><h1>Jadwal sesi</h1><p>Atur lima sesi dalam format 24 jam WIB. Jadwal tersimpan pada pengajuan saat dikirim.</p></div>
    </div>
    <form class="operation-stack" method="post" action="{{ route('school-sessions.update') }}">
        @csrf @method('PUT')
        <div class="workspace-card operation-table-wrap">
            <table class="operation-table">
                <thead><tr><th scope="col">Sesi</th><th scope="col">Mulai (WIB)</th><th scope="col">Selesai (WIB)</th></tr></thead>
                <tbody>
                    @foreach(\App\Support\SchoolSchedule::LABELS as $number => $label)
                        <tr>
                            <th scope="row">{{ $label }}</th>
                            @foreach(['start' => 'Jam mulai', 'end' => 'Jam selesai'] as $key => $caption)
                                @php($field = 'sessions.'.$number.'.'.$key)
                                <td>
                                    <div class="operation-field">
                                        <input type="text" pattern="(?:[01][0-9]|2[0-3]):[0-5][0-9]" maxlength="5" placeholder="HH:MM" required
                                            id="{{ $key }}-{{ $number }}" name="sessions[{{ $number }}][{{ $key }}]"
                                            aria-label="{{ $caption }} {{ $label }}" value="{{ old($field, $sessions[$number][$key]) }}"
                                            @error($field) aria-invalid="true" aria-describedby="{{ $key }}-{{ $number }}-error" @enderror>
                                        @error($field)<small class="field-error" id="{{ $key }}-{{ $number }}-error">{{ $message }}</small>@enderror
                                    </div>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <button class="inventra-button operation-button" type="submit">Simpan jadwal</button>
    </form>
@endsection
