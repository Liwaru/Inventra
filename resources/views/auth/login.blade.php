@extends('layouts.inventra')

@section('title', 'Masuk')

@section('content')
    <main class="site-shell login-layout">
        <section class="login-brand" aria-labelledby="brand-title">
            <div class="brand-copy">
                <div class="brand-accent" aria-hidden="true"></div>
                <h2 id="brand-title">Kelola Peminjaman Alat Sekolah <span>dengan Mudah</span></h2>
                <p>Inventra membantu proses peminjaman dan pengembalian peralatan sekolah menjadi lebih praktis, teratur, dan terdokumentasi.</p>
            </div>
            <div class="brand-art" aria-hidden="true">
                <div class="art-orbit"></div>
                <img src="{{ asset('images/Inventra.png') }}" alt="" width="1280" height="1280">
            </div>
        </section>

        <section class="login-card" aria-labelledby="login-title">
            <div class="login-card-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/></svg>
            </div>
            <h1 id="login-title">Selamat Datang Kembali</h1>
            <p class="login-intro">Masuk ke akun Inventra untuk melanjutkan.</p>

            <form class="login-form" method="post" action="{{ route('login.store') }}" data-login-form>
                @csrf
                @if ($errors->has('username') && $errors->has('password'))
                    <div class="form-feedback" role="alert" tabindex="-1" data-form-feedback>
                        <p>Periksa username dan kata sandi Anda.</p>
                    </div>
                @endif

                <div class="login-field">
                    <label for="username">Username</label>
                    <div class="input-shell">
                        <svg class="input-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v2"/></svg>
                        <input id="username" name="username" type="text" value="{{ is_string(old('username')) ? old('username') : '' }}" placeholder="Masukkan username"
                            autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="255" required @error('username') aria-invalid="true" aria-describedby="username-error" @enderror>
                    </div>
                    @error('username') <p id="username-error" class="field-error" tabindex="-1" data-form-feedback>{{ $message }}</p> @enderror
                </div>

                <div class="login-field">
                    <label for="password">Kata sandi</label>
                    <div class="input-shell password-shell">
                        <svg class="input-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/></svg>
                        <input id="password" name="password" type="password" placeholder="Masukkan kata sandi"
                            autocomplete="current-password" maxlength="4096" required @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                        <button class="password-toggle" type="button" aria-controls="password" aria-label="Tampilkan kata sandi" data-password-toggle hidden>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/><path data-eye-slash d="M4 4 20 20" hidden/></svg>
                        </button>
                    </div>
                    @error('password') <p id="password-error" class="field-error" tabindex="-1" data-form-feedback>{{ $message }}</p> @enderror
                </div>

                <button class="inventra-button login-submit" type="submit">
                    <span data-submit-label>Masuk</span>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h15m-6-6 6 6-6 6"/></svg>
                </button>
            </form>
        </section>
    </main>
@endsection
