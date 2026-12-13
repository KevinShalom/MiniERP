@if (config('app.demo'))
    <div class="-mx-6 -mt-6 mb-6 flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-sky-200 bg-sky-50 px-6 py-2 text-sm text-sky-900 lg:-mx-8 lg:-mt-8 lg:px-8 dark:border-sky-900 dark:bg-sky-950/50 dark:text-sky-100">
        <span class="flex items-center gap-2">
            <flux:icon name="sparkles" class="size-4" />
            <span><strong>Modo demo.</strong> Los datos se restauran cada noche.</span>
        </span>
    </div>
@endif
