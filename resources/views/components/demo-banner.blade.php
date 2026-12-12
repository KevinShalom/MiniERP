@if (config('app.demo'))
    @php $current = auth()->user()->getRoleNames()->first(); @endphp
    <div class="-mx-6 -mt-6 mb-6 flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-sky-200 bg-sky-50 px-6 py-2 text-sm text-sky-900 lg:-mx-8 lg:-mt-8 lg:px-8 dark:border-sky-900 dark:bg-sky-950/50 dark:text-sky-100">
        <span class="flex items-center gap-2">
            <flux:icon name="sparkles" class="size-4" />
            <span><strong>Modo demo.</strong> Estás viendo el sistema como <strong>{{ \App\Http\Controllers\DemoLoginController::USERS[$current]['label'] ?? ucfirst($current ?? 'usuario') }}</strong>.</span>
        </span>
        <span class="flex items-center gap-1">
            <span class="text-sky-700 dark:text-sky-300">Cambiar a:</span>
            @foreach (\App\Http\Controllers\DemoLoginController::USERS as $role => $demo)
                @continue($role === $current)
                <form method="POST" action="{{ route('demo.login', $role) }}">
                    @csrf
                    <button type="submit" class="rounded-md px-2 py-0.5 font-medium underline-offset-2 hover:bg-sky-100 hover:underline dark:hover:bg-sky-900">{{ $demo['label'] }}</button>
                </form>
            @endforeach
        </span>
    </div>
@endif
