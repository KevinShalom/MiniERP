<?php

namespace App\Services\Import;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Customers\Index as CustomersScreen;
use App\Models\Category;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuditLog;
use App\Services\InventoryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Carga masiva desde Excel o CSV: productos, clientes y existencias iniciales.
 *
 * Primero se analiza el archivo fila por fila (qué se crea, qué se actualiza y qué
 * tiene errores) y solo al confirmar se guarda todo en una transacción.
 */
class ImportService
{
    public const MAX_ROWS = 1000;

    /** Tipo => [nombre, permiso, columnas (encabezado => obligatorio), filas de ejemplo]. */
    public const TYPES = [
        'productos' => [
            'label' => 'Productos',
            'permission' => 'productos.gestionar',
            'columns' => ['SKU' => true, 'Nombre' => true, 'Categoría' => false, 'Precio' => true, 'Costo' => false, 'IVA' => false, 'Stock mínimo' => false, 'Clave SAT' => false, 'Unidad SAT' => false],
            'example' => [
                ['TOR-010', 'Tornillo para madera 1 1/2" (caja 100)', 'Tornillería', 89.50, 52.00, 16, 10, '31161500', 'H87'],
                ['PIN-020', 'Pintura vinílica blanca 19 L', 'Pinturas', 1250.00, 840.00, 16, 4, '31211500', 'H87'],
            ],
            'help' => 'Si el SKU ya existe se actualiza. La categoría se crea si no existe. IVA en % (16, 8 o 0); si lo dejas vacío es 16. Precio y costo sin IVA.',
        ],
        'clientes' => [
            'label' => 'Clientes',
            'permission' => 'ventas.gestionar',
            'columns' => ['Nombre' => true, 'RFC' => true, 'Régimen' => true, 'Uso CFDI' => true, 'Código postal' => true, 'Correo' => false, 'Teléfono' => false, 'Días de crédito' => false, 'Lista de precios' => false],
            'example' => [
                ['Constructora Ejemplo SA de CV', 'CEJ190305AB1', '601', 'G03', '44600', 'compras@ejemplo.com', '3312345678', 30, 'Constructoras'],
                ['Juan Pérez López', 'PELJ800101AB2', '612', 'G03', '45050', '', '', 0, ''],
            ],
            'help' => 'Si el RFC ya existe se actualiza. Régimen y uso CFDI con su clave del SAT. La lista de precios debe existir; vacía = precio base.',
        ],
        'existencias' => [
            'label' => 'Existencias',
            'permission' => 'inventario.gestionar',
            'columns' => ['SKU' => true, 'Almacén' => true, 'Cantidad' => true, 'Costo unitario' => false],
            'example' => [
                ['TOR-010', 'BOD', 120, 52.00],
                ['TOR-010', 'MOS', 25, ''],
            ],
            'help' => 'Deja la existencia del producto en ese almacén igual a la cantidad (conteo inicial). El almacén va por su código. Si no hay costo, se usa el del producto.',
        ],
    ];

    public function __construct(private InventoryService $inventory) {}

    /** @return list<array<int, mixed>> */
    public function template(string $type): array
    {
        return self::TYPES[$type]['example'];
    }

    /** @return list<string> */
    public function headings(string $type): array
    {
        return array_keys(self::TYPES[$type]['columns']);
    }

    /**
     * Lee el archivo y devuelve las filas con encabezados normalizados (sin acentos, en minúsculas y con guion bajo).
     *
     * @return list<array<string, mixed>>
     */
    public function read(string|UploadedFile $file): array
    {
        $type = $file instanceof UploadedFile
            ? match (mb_strtolower($file->getClientOriginalExtension())) {
                'csv', 'txt' => ExcelFormat::CSV, 'xls' => ExcelFormat::XLS, default => ExcelFormat::XLSX
            }
        : null;
        $sheets = Excel::toArray(new class implements ToArray, WithHeadingRow
        {
            public function array(array $array): void {}
        }, $file, null, $type);
        $rows = array_values(array_filter($sheets[0] ?? [], fn ($r) => collect($r)->filter(fn ($v) => $v !== null && trim((string) $v) !== '')->isNotEmpty()));

        if (count($rows) > self::MAX_ROWS) {
            throw new BusinessRuleException('El archivo tiene '.count($rows).' filas; el máximo por importación es '.self::MAX_ROWS.'.');
        }

        return $rows;
    }

    /**
     * Revisa cada fila sin guardar nada.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{line:int, action:string, key:string, label:string, detail:string, errors:list<string>, data:array<string, mixed>}>
     */
    public function analyze(string $type, array $rows, bool $updateExisting, User $user): array
    {
        $missing = array_diff(
            array_map(fn ($h) => $this->slug($h), array_keys(array_filter(self::TYPES[$type]['columns']))),
            array_keys($rows[0] ?? [])
        );

        if ($rows !== [] && $missing !== []) {
            throw new BusinessRuleException('Faltan columnas obligatorias: '.implode(', ', $missing).'. Descarga la plantilla para ver el formato.');
        }

        $seen = [];

        return collect($rows)->values()->map(function (array $row, int $i) use ($type, $updateExisting, $user, &$seen) {
            $result = match ($type) {
                'productos' => $this->analyzeProduct($row, $updateExisting),
                'clientes' => $this->analyzeCustomer($row, $updateExisting),
                'existencias' => $this->analyzeStock($row, $user),
                default => throw new BusinessRuleException('Tipo de importación no válido.'),
            };

            if ($result['key'] !== '' && isset($seen[$result['key']])) {
                $result['errors'][] = "Repetido en la fila {$seen[$result['key']]}.";
            }
            $seen[$result['key']] ??= $i + 2;

            if ($result['errors'] !== []) {
                $result['action'] = 'error';
            }

            return ['line' => $i + 2] + $result;
        })->all();
    }

    /**
     * Guarda las filas válidas en una sola transacción.
     *
     * @param  list<array{action:string, data:array<string, mixed>}>  $preview
     * @return array{created:int, updated:int, adjusted:int, skipped:int}
     */
    public function apply(string $type, array $preview, User $user): array
    {
        if (! $user->can(self::TYPES[$type]['permission'])) {
            throw new BusinessRuleException('No tienes permiso para importar '.mb_strtolower(self::TYPES[$type]['label']).'.');
        }

        if (collect($preview)->contains('action', 'error')) {
            throw new BusinessRuleException('Corrige las filas con error antes de importar.');
        }

        $counts = ['created' => 0, 'updated' => 0, 'adjusted' => 0, 'skipped' => 0];

        DB::transaction(function () use ($type, $preview, $user, &$counts) {
            foreach ($preview as $row) {
                $d = $row['data'];

                match ([$type, $row['action']]) {
                    ['productos', 'crear'], ['productos', 'actualizar'] => $this->saveProduct($d),
                    ['clientes', 'crear'], ['clientes', 'actualizar'] => Customer::updateOrCreate(['rfc' => $d['rfc']], $d),
                    ['existencias', 'ajustar'] => $this->saveStock($d, $user),
                    default => null,
                };

                $key = match ($row['action']) {
                    'crear' => 'created', 'actualizar' => 'updated', 'ajustar' => 'adjusted', default => 'skipped'
                };
                $counts[$key]++;
            }

            AuditLog::record($user, 'creado', 'Importación de '.mb_strtolower(self::TYPES[$type]['label']).": {$counts['created']} nuevos, {$counts['updated']} actualizados, {$counts['adjusted']} ajustes, {$counts['skipped']} sin cambios", $user, $counts, logName: 'importaciones');
        });

        return $counts;
    }

    // ── Productos ────────────────────────────────────────────

    /** @param  array<string, mixed>  $r */
    private function analyzeProduct(array $r, bool $update): array
    {
        $errors = [];
        $sku = mb_strtoupper(trim((string) ($r['sku'] ?? '')));
        $name = trim((string) ($r['nombre'] ?? ''));
        $price = $this->number($r['precio'] ?? null);
        $cost = $this->number($r['costo'] ?? null) ?? 0.0;
        $iva = $this->number($r['iva'] ?? null);
        $rate = $iva === null ? 0.16 : ($iva > 1 ? $iva / 100 : $iva);
        $min = $this->number($r['stock_minimo'] ?? null) ?? 0;
        $key = trim((string) ($r['clave_sat'] ?? '')) ?: '01010101';
        $unit = mb_strtoupper(trim((string) ($r['unidad_sat'] ?? ''))) ?: 'H87';

        if ($sku === '' || mb_strlen($sku) > 40) {
            $errors[] = 'SKU obligatorio (máximo 40 caracteres).';
        }
        if ($name === '') {
            $errors[] = 'Falta el nombre.';
        }
        if ($price === null || $price <= 0) {
            $errors[] = 'El precio debe ser un número mayor a cero.';
        }
        if ($cost < 0) {
            $errors[] = 'El costo no puede ser negativo.';
        }
        if (! in_array(round($rate, 2), [0.0, 0.08, 0.16], true)) {
            $errors[] = 'IVA debe ser 16, 8 o 0.';
        }
        if (! preg_match('/^\d{8}$/', $key)) {
            $errors[] = 'La clave SAT lleva 8 dígitos.';
        }
        if (! array_key_exists($unit, config('sat.unidades'))) {
            $errors[] = "Unidad SAT «{$unit}» no reconocida.";
        }

        $existing = $sku !== '' ? Product::withTrashed()->where('sku', $sku)->first() : null;
        $action = $existing ? ($update ? 'actualizar' : 'omitir') : 'crear';

        return [
            'action' => $action,
            'key' => $sku,
            'label' => $name ?: $sku,
            'detail' => $sku.($price ? ' · $'.number_format($price, 2) : '').(trim((string) ($r['categoria'] ?? '')) ? ' · '.trim((string) $r['categoria']) : ''),
            'errors' => $errors,
            'data' => [
                'sku' => $sku, 'name' => $name, 'category' => trim((string) ($r['categoria'] ?? '')) ?: null,
                'price' => $price, 'cost' => $cost, 'tax_rate' => round($rate, 2), 'min_stock' => (int) $min,
                'sat_product_key' => $key, 'sat_unit_key' => $unit,
            ],
        ];
    }

    /** @param  array<string, mixed>  $d */
    private function saveProduct(array $d): void
    {
        $categoryId = $d['category'] ? Category::firstOrCreate(['name' => $d['category']])->id : null;
        $product = Product::withTrashed()->firstOrNew(['sku' => $d['sku']]);
        $product->fill([
            'name' => $d['name'], 'price' => $d['price'], 'cost' => $d['cost'], 'tax_rate' => $d['tax_rate'],
            'min_stock' => $d['min_stock'], 'sat_product_key' => $d['sat_product_key'], 'sat_unit_key' => $d['sat_unit_key'],
        ] + ($categoryId ? ['category_id' => $categoryId] : []));
        $product->is_active ??= true;
        $product->deleted_at = null;
        $product->save();
    }

    // ── Clientes ─────────────────────────────────────────────

    /** @param  array<string, mixed>  $r */
    private function analyzeCustomer(array $r, bool $update): array
    {
        $errors = [];
        $name = trim((string) ($r['nombre'] ?? ''));
        $rfc = mb_strtoupper(trim((string) ($r['rfc'] ?? '')));
        $regime = trim((string) ($r['regimen'] ?? ''));
        $use = mb_strtoupper(trim((string) ($r['uso_cfdi'] ?? '')));
        $zip = str_pad(trim((string) ($r['codigo_postal'] ?? '')), 5, '0', STR_PAD_LEFT);
        $email = trim((string) ($r['correo'] ?? '')) ?: null;
        $days = (int) ($this->number($r['dias_de_credito'] ?? null) ?? 0);
        $listName = trim((string) ($r['lista_de_precios'] ?? ''));
        $list = $listName !== '' ? PriceList::where('name', $listName)->first() : null;

        if ($name === '') {
            $errors[] = 'Falta el nombre o razón social.';
        }
        if (! preg_match(CustomersScreen::RFC_REGEX, $rfc)) {
            $errors[] = "RFC «{$rfc}» con formato inválido.";
        }
        if ($rfc === Customer::RFC_PUBLICO_GENERAL) {
            $errors[] = 'Público en general ya existe; no hace falta importarlo.';
        }
        if (! array_key_exists($regime, config('sat.regimenes'))) {
            $errors[] = "Régimen «{$regime}» no es una clave del SAT.";
        }
        if (! array_key_exists($use, config('sat.usos_cfdi'))) {
            $errors[] = "Uso CFDI «{$use}» no es una clave del SAT.";
        }
        if (! preg_match('/^\d{5}$/', $zip)) {
            $errors[] = 'Código postal de 5 dígitos.';
        }
        if ($email && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Correo inválido.';
        }
        if ($days < 0 || $days > 180) {
            $errors[] = 'Días de crédito entre 0 y 180.';
        }
        if ($listName !== '' && ! $list) {
            $errors[] = "No existe la lista de precios «{$listName}».";
        }

        $existing = Customer::where('rfc', $rfc)->exists();

        return [
            'action' => $existing ? ($update ? 'actualizar' : 'omitir') : 'crear',
            'key' => $rfc,
            'label' => $name ?: $rfc,
            'detail' => $rfc.' · '.($days ? "{$days} días" : 'contado').($list ? ' · '.$list->name : ''),
            'errors' => $errors,
            'data' => [
                'name' => $name, 'rfc' => $rfc, 'tax_regime' => $regime, 'cfdi_use' => $use, 'zip_code' => $zip,
                'email' => $email, 'phone' => trim((string) ($r['telefono'] ?? '')) ?: null, 'credit_days' => $days,
                'price_list_id' => $list?->id,
            ],
        ];
    }

    // ── Existencias ──────────────────────────────────────────

    /** @param  array<string, mixed>  $r */
    private function analyzeStock(array $r, User $user): array
    {
        $errors = [];
        $sku = mb_strtoupper(trim((string) ($r['sku'] ?? '')));
        $code = mb_strtoupper(trim((string) ($r['almacen'] ?? '')));
        $qty = $this->number($r['cantidad'] ?? null);
        $cost = $this->number($r['costo_unitario'] ?? null);
        $product = Product::where('sku', $sku)->first();
        $warehouse = Warehouse::where('code', $code)->first();

        if (! $product) {
            $errors[] = "No existe el SKU «{$sku}». Impórtalo primero en Productos.";
        }
        if (! $warehouse) {
            $errors[] = "No existe el almacén «{$code}».";
        } elseif (! $user->canUseWarehouse($warehouse)) {
            $errors[] = "No tienes acceso al almacén {$code}.";
        }
        if ($qty === null || $qty < 0 || floor($qty) != $qty) {
            $errors[] = 'La cantidad debe ser un entero de 0 o más.';
        }
        if ($cost !== null && $cost < 0) {
            $errors[] = 'El costo no puede ser negativo.';
        }

        $current = $product && $warehouse ? $product->stockIn($warehouse) : 0;

        return [
            'action' => $qty !== null && (int) $qty === $current ? 'omitir' : 'ajustar',
            'key' => $sku.'@'.$code,
            'label' => $product ? $product->name : $sku,
            'detail' => "{$code}: {$current} → ".($qty === null ? '?' : (int) $qty).' pzas',
            'errors' => $errors,
            'data' => ['product_id' => $product?->id, 'warehouse_id' => $warehouse?->id, 'quantity' => (int) $qty, 'cost' => $cost],
        ];
    }

    /** @param  array<string, mixed>  $d */
    private function saveStock(array $d, User $user): void
    {
        $product = Product::findOrFail($d['product_id']);
        $warehouse = Warehouse::findOrFail($d['warehouse_id']);
        $current = $product->stockIn($warehouse);

        // Si no había nada, es una entrada con su costo (alimenta el costo promedio); si había, un ajuste al conteo.
        if ($current === 0 && $d['quantity'] > 0) {
            $this->inventory->entry($product, $d['quantity'], $d['cost'] ?? (float) $product->cost, 'Existencia inicial (importación)', $user, $warehouse);
        } else {
            $this->inventory->adjustTo($product, $d['quantity'], 'Conteo importado desde Excel', $user, $warehouse);
        }
    }

    // ── Utilidades ───────────────────────────────────────────

    private function number(mixed $value): ?float
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $clean = str_replace(['$', ',', ' ', '%'], '', (string) $value);

        return is_numeric($clean) ? (float) $clean : null;
    }

    private function slug(string $heading): string
    {
        return str($heading)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->value();
    }
}
