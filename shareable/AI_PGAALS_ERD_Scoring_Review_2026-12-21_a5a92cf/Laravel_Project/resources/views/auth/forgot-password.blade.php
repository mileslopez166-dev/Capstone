<x-guest-layout>
    <div class="login-page password-recovery-page">
        <div class="login-day-scene" aria-hidden="true"><img class="login-day-landscape" src="{{ asset('images/campus/pixel-campus-morning.png') }}" alt=""></div>
        <div class="login-night-scene" aria-hidden="true"><img class="login-night-landscape" src="{{ asset('images/campus/pixel-campus-night.png') }}" alt=""></div>
        <header class="login-header">
            <a class="login-brand" href="{{ route('login') }}"><x-application-logo /><span>AI-PGAALS</span></a>
            <div class="login-header-actions"><span>Grade 6 Learning Community</span><x-comfort-controls /></div>
        </header>
        <main class="login-main">
            <section class="login-form-panel" aria-labelledby="recovery-title" x-data="{ submitting: false }" @pageshow.window="submitting = false">
                <div class="login-heading">
                    <span><span class="material-symbols-outlined" aria-hidden="true">lock_reset</span>Account recovery</span>
                    <h1 id="recovery-title">Forgot your password?</h1>
                    <p>Enter your account's email address. We'll send you a link to choose a new password.</p>
                </div>
                <x-auth-session-status class="mb-5 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800" :status="session('status')" />
                <form method="POST" action="{{ route('password.email') }}" class="login-form" @submit="submitting = true">
                    @csrf
                    <div class="login-field">
                        <label for="email">Email address</label>
                        <div class="login-field-wrap">
                            <input class="auth-input" id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email" maxlength="255" placeholder="name@example.com" aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" @if($errors->has('email')) aria-describedby="email-error" @endif>
                            <span class="material-symbols-outlined" aria-hidden="true">mail</span>
                        </div>
                        <x-input-error id="email-error" :messages="$errors->get('email')" class="mt-2 text-sm text-error" />
                    </div>
                    <button class="login-submit" type="submit" :disabled="submitting">
                        <span x-text="submitting ? 'Sending reset link...' : 'Send password reset link'">Send password reset link</span>
                        <span class="material-symbols-outlined" aria-hidden="true">send</span>
                    </button>
                </form>
                <a class="login-back-link" href="{{ route('login') }}"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Back to login</a>
            </section>
        </main>
        <footer class="login-footer">AI-PGAALS &middot; Literacy &amp; Numeracy</footer>
    </div>
</x-guest-layout>
