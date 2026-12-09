<x-layouts.admin title="Koreksi Presensi">
    <div class="mx-auto flex w-full max-w-md flex-col gap-4">
        <x-card
            title="Area terbatas"
            subtitle="Fitur ini tidak ada di menu dan hanya bisa dibuka admin dengan password akunnya sendiri."
        >
            <form method="POST" action="{{ route('admin.presensi-koreksi.unlock.store') }}" class="flex flex-col gap-4">
                @csrf

                <div>
                    <label for="password" class="block text-sm font-medium text-gray-700">Password akun admin</label>
                    <x-input
                        id="password"
                        name="password"
                        type="password"
                        :invalid="$errors->has('password')"
                        class="mt-1"
                        autocomplete="current-password"
                        autofocus
                    />
                    @error('password')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <p class="text-xs text-gray-500">
                    Kunci berlaku {{ (int) config('presensi.koreksi_menit', 20) }} menit, lalu terkunci otomatis.
                </p>

                <x-button type="submit">Buka koreksi presensi</x-button>
            </form>
        </x-card>
    </div>
</x-layouts.admin>
