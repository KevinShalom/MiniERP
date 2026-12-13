<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        <div class="relative grid min-h-dvh flex-col items-center justify-center px-6 sm:px-0 lg:max-w-none lg:grid-cols-2 lg:px-0">
            <div class="relative hidden h-full flex-col overflow-hidden p-10 text-white lg:flex">
                <div class="absolute inset-0 bg-gradient-to-br from-zinc-900 via-zinc-900 to-sky-950"></div>
                <div class="absolute -right-24 -top-24 size-96 rounded-full bg-sky-500/20 blur-3xl"></div>

                <a href="{{ route('home') }}" class="relative z-20 flex items-center gap-2 text-lg font-semibold">
                    <x-app-logo-icon class="size-7 fill-current text-sky-400" />
                    MiniERP
                </a>

                <div class="relative z-20 mt-auto max-w-md">
                    <h2 class="text-3xl font-semibold leading-tight">Inventario, ventas y cobranza para PyMEs mexicanas.</h2>
                    <ul class="mt-8 space-y-4 text-sm text-zinc-300">
                        @foreach ([
                            ['building-office-2', 'Multialmacén con traspasos y kardex por almacén'],
                            ['truck', 'Órdenes de compra con recepción parcial'],
                            ['shopping-cart', 'Cotización → venta con folio y descuento de stock transaccional'],
                            ['banknotes', 'Pagos parciales y antigüedad de saldos'],
                            ['document-text', 'CFDI 4.0: factura y complemento de pago (REP)'],
                            ['calculator', 'Punto de venta con ticket y corte de caja'],
                            ['arrow-uturn-left', 'Devoluciones con nota de crédito (CFDI tipo E)'],
                            ['chart-bar', 'Reportes de margen e inventario exportables a Excel'],
                            ['shield-check', 'Roles con colores y jerarquía, como en Discord'],
                        ] as [$icon, $text])
                            <li class="flex items-center gap-3">
                                <span class="flex size-8 items-center justify-center rounded-lg bg-white/10"><flux:icon :name="$icon" class="size-4 text-sky-300" /></span>
                                {{ $text }}
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-10 text-xs text-zinc-500">Laravel 12 · Livewire · Flux UI · Tailwind · Sanctum · Spatie · Laravel Excel</p>
                </div>
            </div>
            <div class="w-full py-10 lg:p-8">
                <div class="mx-auto flex w-full flex-col justify-center space-y-6 sm:w-[380px]">
                    <a href="{{ route('home') }}" class="z-20 flex flex-col items-center gap-2 font-medium lg:hidden">
                        <x-app-logo-icon class="size-9 fill-current text-black dark:text-white" />
                        <span class="sr-only">MiniERP</span>
                    </a>
                    {{ $slot }}
                </div>
            </div>
        </div>
        @fluxScripts
    </body>
</html>
