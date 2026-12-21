<?php

namespace App\Livewire\Imports;

use App\Livewire\Concerns\HasFlashMessages;
use App\Services\Import\ImportService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Importar desde Excel: plantilla, vista previa con validación por fila y confirmación. */
#[Layout('components.layouts.app')]
#[Title('Importar desde Excel')]
class Index extends Component
{
    use HasFlashMessages, WithFileUploads;

    #[Url(as: 'tipo')]
    public string $type = '';

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public bool $updateExisting = true;

    /** @var list<array{line:int, action:string, key:string, label:string, detail:string, errors:list<string>, data:array<string, mixed>}> */
    public array $preview = [];

    public ?string $fileName = null;

    public function mount(): void
    {
        abort_if($this->allowedTypes() === [], 403);
        $this->type = in_array($this->type, $this->allowedTypes(), true) ? $this->type : $this->allowedTypes()[0];
    }

    /** @return list<string> */
    public function allowedTypes(): array
    {
        return array_values(array_filter(array_keys(ImportService::TYPES), fn ($t) => auth()->user()->can(ImportService::TYPES[$t]['permission'])));
    }

    public function updatedType(): void
    {
        abort_unless(in_array($this->type, $this->allowedTypes(), true), 403);
        $this->startOver();
    }

    public function updatedFile(): void
    {
        $this->analyze();
    }

    public function updatedUpdateExisting(): void
    {
        if ($this->file) {
            $this->analyze();
        }
    }

    public function analyze(): void
    {
        abort_unless(in_array($this->type, $this->allowedTypes(), true), 403);
        $this->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:2048']], attributes: ['file' => 'archivo']);

        $this->preview = [];
        $this->fileName = $this->file->getClientOriginalName();

        $this->attempt(function () {
            $service = app(ImportService::class);
            $rows = $service->read($this->file);

            if ($rows === []) {
                $this->failure('El archivo no tiene filas con datos.');

                return;
            }

            $this->preview = $service->analyze($this->type, $rows, $this->updateExisting, auth()->user());
        });
    }

    public function import(ImportService $service): void
    {
        abort_unless(in_array($this->type, $this->allowedTypes(), true), 403);

        $done = null;
        $this->attempt(function () use ($service, &$done) {
            $done = $service->apply($this->type, $this->preview, auth()->user());
        });

        if ($done) {
            $parts = array_filter([
                $done['created'] ? "{$done['created']} nuevos" : null,
                $done['updated'] ? "{$done['updated']} actualizados" : null,
                $done['adjusted'] ? "{$done['adjusted']} existencias ajustadas" : null,
                $done['skipped'] ? "{$done['skipped']} sin cambios" : null,
            ]);
            $this->startOver();
            $this->success('Importación terminada: '.implode(', ', $parts).'.');
        }
    }

    public function startOver(): void
    {
        $this->reset(['file', 'preview', 'fileName']);
        $this->resetValidation();
    }

    public function render()
    {
        $counts = collect($this->preview)->countBy('action');

        return view('livewire.imports.index', [
            'types' => array_intersect_key(ImportService::TYPES, array_flip($this->allowedTypes())),
            'config' => ImportService::TYPES[$this->type],
            'counts' => $counts,
            'importable' => $this->preview !== [] && ! $counts->has('error') && $counts->except('omitir')->sum() > 0,
        ]);
    }
}
