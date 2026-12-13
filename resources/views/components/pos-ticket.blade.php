@props(['title', 'emisor', 'autoprint' => false])
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { size: 80mm auto; margin: 4mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e5e7eb; font: 12px/1.35 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; color: #111; }
        .ticket { width: 76mm; margin: 16px auto; background: #fff; padding: 14px 12px 18px; box-shadow: 0 1px 6px rgba(0,0,0,.15); }
        .center { text-align: center; } .right { text-align: right; } .muted { color: #555; } .bold { font-weight: 700; }
        .big { font-size: 16px; } .huge { font-size: 20px; font-weight: 700; }
        hr { border: 0; border-top: 1px dashed #999; margin: 8px 0; }
        table { width: 100%; border-collapse: collapse; } td { vertical-align: top; padding: 1px 0; }
        .toolbar { text-align: center; margin: 12px 0; font-family: system-ui, sans-serif; }
        .toolbar button { padding: 8px 16px; border-radius: 8px; border: 0; background: #0284c7; color: #fff; font-weight: 600; cursor: pointer; }
        @media print { body { background: #fff; } .ticket { box-shadow: none; margin: 0; width: auto; } .toolbar { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar"><button onclick="window.print()">Imprimir</button></div>
    <div class="ticket">
        <div class="center">
            <div class="huge">MiniERP</div>
            <div class="bold">{{ $emisor['nombre'] }}</div>
            <div class="muted">RFC {{ $emisor['rfc'] }} · CP {{ $emisor['lugar_expedicion'] }}</div>
        </div>
        <hr>
        {{ $slot }}
    </div>
    @if ($autoprint)
        <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
    @endif
</body>
</html>
