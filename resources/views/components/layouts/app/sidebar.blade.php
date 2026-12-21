<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="app-surface min-h-screen">
        <flux:sidebar sticky stashable class="app-sidebar dark border-r border-white/5">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

            <a href="{{ route('dashboard') }}" class="mr-5 flex items-center space-x-2" wire:navigate>
                <x-app-logo class="size-8" href="#"></x-app-logo>
            </a>

            <flux:navlist variant="outline">
                <flux:navlist.group heading="General" class="grid">
                    <flux:navlist.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>Dashboard</flux:navlist.item>
                </flux:navlist.group>

                @canany(['pos.usar', 'caja.supervisar'])
                    <flux:navlist.group heading="Punto de venta" class="grid">
                        @can('pos.usar')
                            <flux:navlist.item icon="calculator" :href="route('pos.index')" :current="request()->routeIs('pos.*')" wire:navigate>Caja</flux:navlist.item>
                        @endcan
                        <flux:navlist.item icon="receipt-percent" :href="route('cash.index')" :current="request()->routeIs('cash.*')" wire:navigate>Cortes de caja</flux:navlist.item>
                    </flux:navlist.group>
                @endcanany

                @canany(['productos.ver', 'inventario.ver'])
                    <flux:navlist.group heading="Inventario" class="grid">
                        @can('productos.ver')
                            <flux:navlist.item icon="cube" :href="route('products.index')" :current="request()->routeIs('products.*')" wire:navigate>Productos</flux:navlist.item>
                        @endcan
                        @can('productos.gestionar')
                            <flux:navlist.item icon="tag" :href="route('categories.index')" :current="request()->routeIs('categories.*')" wire:navigate>Categorías</flux:navlist.item>
                        @endcan
                        @can('inventario.ver')
                            <flux:navlist.item icon="adjustments-horizontal" :href="route('movements.index')" :current="request()->routeIs('movements.*')" wire:navigate>Movimientos</flux:navlist.item>
                            <flux:navlist.item icon="building-office-2" :href="route('warehouses.index')" :current="request()->routeIs('warehouses.*')" wire:navigate>Almacenes</flux:navlist.item>
                            <flux:navlist.item icon="arrows-right-left" :href="route('transfers.index')" :current="request()->routeIs('transfers.*')" wire:navigate>Traspasos</flux:navlist.item>
                        @endcan
                    </flux:navlist.group>
                @endcanany

                @can('compras.ver')
                    <flux:navlist.group heading="Compras" class="grid">
                        <flux:navlist.item icon="truck" :href="route('purchases.index')" :current="request()->routeIs('purchases.*')" wire:navigate>Órdenes de compra</flux:navlist.item>
                        <flux:navlist.item icon="building-storefront" :href="route('suppliers.index')" :current="request()->routeIs('suppliers.*')" wire:navigate>Proveedores</flux:navlist.item>
                    </flux:navlist.group>
                @endcan

                @can('ventas.ver')
                    <flux:navlist.group heading="Ventas" class="grid">
                        <flux:navlist.item icon="shopping-cart" :href="route('sales.index')" :current="request()->routeIs('sales.*')" wire:navigate>Ventas</flux:navlist.item>
                        <flux:navlist.item icon="users" :href="route('customers.index')" :current="request()->routeIs('customers.*')" wire:navigate>Clientes</flux:navlist.item>
                        <flux:navlist.item icon="arrow-uturn-left" :href="route('returns.index')" :current="request()->routeIs('returns.*')" wire:navigate>Devoluciones</flux:navlist.item>
                        @can('precios.gestionar')
                            <flux:navlist.item icon="tag" :href="route('price-lists.index')" :current="request()->routeIs('price-lists.*')" wire:navigate>Listas de precios</flux:navlist.item>
                        @endcan
                    </flux:navlist.group>
                @endcan

                @canany(['ventas.ver', 'compras.ver', 'bancos.ver'])
                    <flux:navlist.group heading="Finanzas" class="grid">
                        @can('ventas.ver')
                            <flux:navlist.item icon="banknotes" :href="route('receivables.index')" :current="request()->routeIs('receivables.*')" wire:navigate>Cuentas por cobrar</flux:navlist.item>
                        @endcan
                        @can('bancos.ver')
                            <flux:navlist.item icon="building-library" :href="route('banks.index')" :current="request()->routeIs('banks.*')" wire:navigate>Caja y bancos</flux:navlist.item>
                        @endcan
                        @can('compras.ver')
                            <flux:navlist.item icon="credit-card" :href="route('payables.index')" :current="request()->routeIs('payables.*')" wire:navigate>Cuentas por pagar</flux:navlist.item>
                        @endcan
                    </flux:navlist.group>
                @endcanany

                @can('reportes.ver')
                    <flux:navlist.group heading="Análisis" class="grid">
                        <flux:navlist.item icon="chart-bar" :href="route('reports.index')" :current="request()->routeIs('reports.*')" wire:navigate>Reportes</flux:navlist.item>
                    </flux:navlist.group>
                @endcan

                @canany(['usuarios.gestionar', 'bitacora.ver', 'productos.gestionar', 'ventas.gestionar', 'inventario.gestionar'])
                    <flux:navlist.group heading="Administración" class="grid">
                        @canany(['productos.gestionar', 'ventas.gestionar', 'inventario.gestionar'])
                            <flux:navlist.item icon="arrow-up-tray" :href="route('imports.index')" :current="request()->routeIs('imports.*')" wire:navigate>Importar desde Excel</flux:navlist.item>
                        @endcanany
                        @can('usuarios.gestionar')
                            <flux:navlist.item icon="users" :href="route('users.index')" :current="request()->routeIs('users.*')" wire:navigate>Usuarios</flux:navlist.item>
                            <flux:navlist.item icon="shield-check" :href="route('roles.index')" :current="request()->routeIs('roles.*')" wire:navigate>Roles y permisos</flux:navlist.item>
                        @endcan
                        @can('bitacora.ver')
                            <flux:navlist.item icon="clipboard-document-list" :href="route('audit.index')" :current="request()->routeIs('audit.*')" wire:navigate>Bitácora</flux:navlist.item>
                        @endcan
                    </flux:navlist.group>
                @endcanany
            </flux:navlist>

            <flux:spacer />

            <div class="px-2 text-xs text-zinc-400">
                @php $myRoles = auth()->user()->roles->reject->isEveryone()->sortByDesc('position'); @endphp
                @forelse ($myRoles as $r)
                    <span class="mb-1 mr-1 inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2 py-0.5 font-medium text-zinc-200"><span class="size-2 rounded-full" style="background: {{ $r->hex() }}"></span>{{ $r->displayName() }}</span>
                @empty
                    <span class="text-zinc-400">Sin roles asignados</span>
                @endforelse
            </div>

            <!-- Desktop User Menu -->
            <flux:dropdown position="bottom" align="start">
                <flux:profile
                    :name="auth()->user()->name"
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevrons-up-down"
                />

                <flux:menu class="w-[220px]">
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Configuración</flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            Cerrar sesión
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Configuración</flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            Cerrar sesión
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @fluxScripts
    </body>
</html>
