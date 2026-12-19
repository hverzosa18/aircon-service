<x-layouts.tech title="Sign in">
    <div class="card mx-auto mt-6 max-w-sm p-6">
        <h1 class="text-2xl font-bold">Technician sign in</h1>
        <p class="mt-1 text-sm text-muted-foreground">See your jobs, add on-site charges and collect payment.</p>
        <form method="POST" action="{{ route('tech.login.store') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label for="email" class="field-label">Email</label>
                <input id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required class="field" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                @error('email') <p id="email-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="password" class="field-label">Password</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required class="field">
            </div>
            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm">
                <input type="checkbox" name="remember" value="1" class="size-5 rounded border-slate-300 accent-primary"> Keep me signed in
            </label>
            <button class="btn-primary w-full">Sign in</button>
        </form>
    </div>
</x-layouts.tech>
