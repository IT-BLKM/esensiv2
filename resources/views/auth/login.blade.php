<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — Esensi</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-gray-50 text-gray-900">
    <main class="flex min-h-screen items-center justify-center px-4 py-12">
        <div class="w-full max-w-md">
            <div class="mb-6 flex flex-col items-center gap-3 text-center">
                <img src="{{ asset('images/logo-esensi-transparan.png') }}" alt="Logo Esensi" class="h-24 w-auto object-contain">
                <p class="text-sm text-gray-600">Gunakan email atau NIP yang terdaftar.</p>
            </div>

            <x-card>
                <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4">
                    @csrf

                    <div>
                        <label for="identitas" class="block text-sm font-medium text-gray-700">Email atau NIP</label>
                        <x-input
                            id="identitas"
                            name="identitas"
                            type="text"
                            value="{{ old('identitas') }}"
                            placeholder="nama@email.com atau NIP 18 digit"
                            autocomplete="username"
                            :invalid="$errors->has('identitas')"
                            class="mt-1"
                        />
                        @error('identitas')
                            <p class="mt-1 text-sm text-gray-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-700">Password</label>
                        <div class="relative mt-1">
                            <x-input
                                id="password"
                                name="password"
                                type="password"
                                autocomplete="current-password"
                                :invalid="$errors->has('password')"
                                class="pr-11"
                            />
                            <button
                                id="toggle-password"
                                type="button"
                                aria-controls="password"
                                aria-label="Tampilkan password"
                                class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-700 hover:text-brand-700 focus-visible:outline-2 focus-visible:outline-brand-700"
                            >
                                <svg id="icon-eye-off" viewBox="0 0 24 24" fill="currentColor" class="h-5 w-5" aria-hidden="true">
                                    <path d="M17.8827 19.2968C16.1814 20.3755 14.1638 21.0002 12.0003 21.0002C6.60812 21.0002 2.12215 17.1204 1.18164 12.0002C1.61832 9.62282 2.81932 7.5129 4.52047 5.93457L1.39366 2.80777L2.80788 1.39355L22.6069 21.1925L21.1927 22.6068L17.8827 19.2968ZM5.9356 7.3497C4.60673 8.56015 3.6378 10.1672 3.22278 12.0002C4.14022 16.0521 7.7646 19.0002 12.0003 19.0002C13.5997 19.0002 15.112 18.5798 16.4243 17.8384L14.396 15.8101C13.7023 16.2472 12.8808 16.5002 12.0003 16.5002C9.51498 16.5002 7.50026 14.4854 7.50026 12.0002C7.50026 11.1196 7.75317 10.2981 8.19031 9.60442L5.9356 7.3497ZM12.9139 14.328L9.67246 11.0866C9.5613 11.3696 9.50026 11.6777 9.50026 12.0002C9.50026 13.3809 10.6196 14.5002 12.0003 14.5002C12.3227 14.5002 12.6309 14.4391 12.9139 14.328ZM20.8068 16.5925L19.376 15.1617C20.0319 14.2268 20.5154 13.1586 20.7777 12.0002C19.8603 7.94818 16.2359 5.00016 12.0003 5.00016C11.1544 5.00016 10.3329 5.11773 9.55249 5.33818L7.97446 3.76015C9.22127 3.26959 10.5793 3.00016 12.0003 3.00016C17.3924 3.00016 21.8784 6.87992 22.8189 12.0002C22.5067 13.6998 21.8038 15.2628 20.8068 16.5925ZM11.7229 7.50857C11.8146 7.50299 11.9071 7.50016 12.0003 7.50016C14.4855 7.50016 16.5003 9.51488 16.5003 12.0002C16.5003 12.0933 16.4974 12.1858 16.4919 12.2775L11.7229 7.50857Z"/>
                                </svg>
                                <svg id="icon-eye" viewBox="0 0 24 24" fill="currentColor" class="hidden h-5 w-5" aria-hidden="true">
                                    <path d="M12.0003 3C17.3924 3 21.8784 6.87976 22.8189 12C21.8784 17.1202 17.3924 21 12.0003 21C6.60812 21 2.12215 17.1202 1.18164 12C2.12215 6.87976 6.60812 3 12.0003 3ZM12.0003 19C16.2359 19 19.8603 16.052 20.7777 12C19.8603 7.94803 16.2359 5 12.0003 5C7.7646 5 4.14022 7.94803 3.22278 12C4.14022 16.052 7.7646 19 12.0003 19ZM12.0003 16.5C9.51498 16.5 7.50026 14.4853 7.50026 12C7.50026 9.51472 9.51498 7.5 12.0003 7.5C14.4855 7.5 16.5003 9.51472 16.5003 12C16.5003 14.4853 14.4855 16.5 12.0003 16.5ZM12.0003 14.5C13.381 14.5 14.5003 13.3807 14.5003 12C14.5003 10.6193 13.381 9.5 12.0003 9.5C10.6196 9.5 9.50026 10.6193 9.50026 12C9.50026 13.3807 10.6196 14.5 12.0003 14.5Z"/>
                                </svg>
                            </button>
                        </div>
                        @error('password')
                            <p class="mt-1 text-sm text-gray-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input
                            type="checkbox"
                            name="remember"
                            value="1"
                            class="h-4 w-4 rounded border-gray-300"
                            {{ old('remember') ? 'checked' : '' }}
                        >
                        Ingat saya
                    </label>

                    <x-button type="submit" class="w-full">Masuk</x-button>
                </form>
            </x-card>

            <p class="mt-4 text-center text-xs text-gray-600">
                Lupa password? Hubungi administrator.
            </p>
        </div>
    </main>

    <script>
        (() => {
            const input = document.getElementById('password');
            const button = document.getElementById('toggle-password');
            const eyeOff = document.getElementById('icon-eye-off');
            const eye = document.getElementById('icon-eye');

            button.addEventListener('click', () => {
                const passwordHidden = input.type === 'password';

                input.type = passwordHidden ? 'text' : 'password';
                eyeOff.classList.toggle('hidden', !passwordHidden);
                eye.classList.toggle('hidden', passwordHidden);
                button.setAttribute('aria-label', passwordHidden ? 'Sembunyikan password' : 'Tampilkan password');
            });
        })();
    </script>
</body>
</html>
