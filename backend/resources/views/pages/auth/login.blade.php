<x-layouts::auth :title="__('Log in')">
    <div class="flex flex-col gap-6">
        <x-auth-header title="الدخول إلى حسابك" description="أدخل اسم المستخدم وكلمة المرور" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-6">
            @csrf

            <!-- اسم المستخدم — أو البريد لمن له بريد -->
            <flux:input
                name="username"
                label="اسم المستخدم"
                :value="old('username')"
                type="text"
                required
                autofocus
                autocomplete="username"
                class="latin-numerals"
                placeholder="student1234"
            />

            <!-- Password -->
            <div class="relative">
                <flux:input
                    name="password"
                    :label="__('Password')"
                    type="password"
                    required
                    autocomplete="current-password"
                    :placeholder="__('Password')"
                    viewable
                />

                @if (Route::has('password.request'))
                    <flux:link class="absolute top-0 text-sm end-0" :href="route('password.request')" wire:navigate>
                        {{ __('Forgot your password?') }}
                    </flux:link>
                @endif
            </div>

            <!-- Remember Me -->
            <flux:checkbox name="remember" :label="__('Remember me')" :checked="old('remember')" />

            <div class="flex items-center justify-end">
                <flux:button variant="primary" type="submit" class="w-full" data-test="login-button">
                    {{ __('Log in') }}
                </flux:button>
            </div>
        </form>

        <flux:text size="sm" class="text-center">
            الحسابات تُنشئها إدارة المعهد — راجع مشرفك إن لم تصلك بيانات دخولك.
        </flux:text>

        {{-- نسخةُ العرض وحدها: دخولٌ بنقرةٍ بأيّ دور، فيُعرض النظامُ من كل زاوية بلا كتابة أسماء. --}}
        @if (\App\Support\Demo::enabled())
            <div class="flex flex-col gap-3 border-t border-line pt-5" data-test="demo-accounts">
                <flux:heading size="sm">نسخة تجريبية — ادخل بدور من أدوار المعهد</flux:heading>

                <div class="grid grid-cols-1 gap-2">
                    @foreach (\App\Support\Demo::publicAccounts() as $username => $label)
                        <form method="POST" action="{{ route('login.store') }}">
                            @csrf
                            <input type="hidden" name="username" value="{{ $username }}">
                            <input type="hidden" name="password" value="{{ \App\Support\Demo::password() }}">
                            <button type="submit" class="flex w-full items-center justify-between gap-3 rounded-lg border border-line bg-raised px-3 py-2 text-start text-sm hover:bg-sunken">
                                <span>{{ $label }}</span>
                                <span class="latin-numerals text-xs text-muted" dir="ltr">{{ $username }}</span>
                            </button>
                        </form>
                    @endforeach
                </div>

                <flux:text size="sm" class="text-center">
                    كلمة المرور: <span class="latin-numerals font-semibold" dir="ltr">{{ \App\Support\Demo::password() }}</span>
                </flux:text>
            </div>
        @endif
    </div>
</x-layouts::auth>
