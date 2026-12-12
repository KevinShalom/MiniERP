<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    @include('partials.head', ['title' => 'Inicio'])
</head>
<body class="min-h-full bg-white text-zinc-900 antialiased dark:bg-zinc-900 dark:text-white">
    <header class="mx-auto flex max-w-6xl items-center justify-between px-6 py-6">
        <a href="/" class="flex items-center gap-2"><x-app-logo /></a>
        <nav class="flex items-center gap-2">
            <flux:button :href="route('login')" variant="primary" size="sm">Iniciar sesión</flux:button>
        </nav>
    </header>

    <main class="mx-auto max-w-6xl px-6 pb-20 pt-10">
        <div class="max-w-3xl">
            <flux:badge color="sky" size="sm">Laravel 12 · Livewire · CFDI 4.0</flux:badge>
            <h1 class="mt-4 text-4xl font-semibold tracking-tight sm:text-5xl">Inventario, ventas y cobranza para PyMEs mexicanas</h1>
            <p class="mt-4 text-lg text-zinc-600 dark:text-zinc-400">
                MiniERP controla existencias con kardex y costo promedio, compra a proveedores, convierte
                cotizaciones en ventas, lleva la cobranza y genera la pre-factura y el complemento de pago CFDI 4.0.
            </p>
            <div class="mt-8 flex flex-wrap gap-3">
                <flux:button :href="route('login')" variant="primary" icon-trailing="arrow-right">Probar la demo</flux:button>
                <flux:button href="https://github.com/KevinShalom/MiniERP" target="_blank" icon="code-bracket">Ver código</flux:button>
            </div>
        </div>

        <div class="mt-16 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ([
                ['building-office-2', 'Multialmacén', 'Existencias, mínimos y ubicación por almacén, con traspasos que viajan en tránsito y kardex por almacén.'],
                ['truck', 'Compras', 'Órdenes de compra a proveedores con recepción parcial que actualiza stock y costo promedio.'],
                ['shopping-cart', 'Ventas', 'Cotización en borrador, confirmación con folio y descuento de stock en una sola transacción.'],
                ['banknotes', 'Cobranza', 'Pagos parciales, saldos por cliente y antigüedad de saldos (por vencer, 30, 60, +60 días).'],
                ['document-text', 'CFDI 4.0', 'Factura y complemento de pago (REP 2.0) en XML, más PDF de cotización y factura.'],
                ['chart-bar', 'Reportes', 'Ventas, margen por producto, inventario valorizado y compras, exportables a Excel.'],
                ['clipboard-document-list', 'Bitácora', 'Registro de quién creó, editó, vendió, cobró o recibió cada cosa y cuándo.'],
            ] as [$icon, $title, $text])
                <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                    <flux:icon :name="$icon" class="size-6 text-sky-600" />
                    <div class="mt-3 font-semibold">{{ $title }}</div>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $text }}</p>
                </div>
            @endforeach
        </div>

        <div class="mt-16 overflow-hidden rounded-2xl border border-zinc-200 shadow-2xl shadow-sky-900/10 dark:border-zinc-700">
            <img src="{{ asset('images/dashboard-preview.png') }}" alt="Dashboard de MiniERP" class="w-full" loading="lazy">
        </div>
    </main>

    <footer class="border-t border-zinc-200 py-8 text-center text-sm text-zinc-500 dark:border-zinc-800">
        Proyecto de portafolio de <span class="font-medium text-zinc-700 dark:text-zinc-300">Kevin Herrera</span>
        · <a href="https://github.com/KevinShalom" class="underline underline-offset-2 hover:text-zinc-900 dark:hover:text-white" target="_blank">GitHub</a>
    </footer>
    @fluxScripts
</body>
</html>
