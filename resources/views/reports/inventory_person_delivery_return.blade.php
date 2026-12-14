<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Acta de Devolución {{ $deliveryReturn->codigo }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #111827; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 12px; line-height: 1.45; }
        .page { width: 100%; }
        .header { align-items: center; border-bottom: 2px solid #1f2937; display: flex; justify-content: space-between; padding-bottom: 14px; }
        .logo { height: 52px; }
        .folio { text-align: right; }
        .folio-label { color: #6b7280; font-size: 10px; letter-spacing: .08em; text-transform: uppercase; }
        .reference { border: 1.5px solid #111827; display: inline-block; margin-top: 6px; padding: 5px 12px 6px; }
        .reference-label { color: #6b7280; display: block; font-size: 9px; letter-spacing: .1em; text-transform: uppercase; }
        .reference-value { display: block; font-size: 24px; font-variant-numeric: tabular-nums; font-weight: 700; letter-spacing: .06em; line-height: 1.1; }
        .internal-code { color: #6b7280; font-family: "DejaVu Sans Mono", monospace; font-size: 9px; }
        h1 { font-size: 20px; letter-spacing: .04em; margin: 22px 0 14px; text-align: center; text-transform: uppercase; }
        .intro { margin: 0 0 18px; text-align: justify; }
        .section-title { background: #f3f4f6; border: 1px solid #d1d5db; font-size: 11px; font-weight: 700; letter-spacing: .06em; margin: 18px 0 0; padding: 7px 9px; text-transform: uppercase; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #d1d5db; padding: 8px 9px; vertical-align: top; }
        th { background: #f9fafb; color: #374151; font-size: 10px; font-weight: 700; text-align: left; text-transform: uppercase; }
        .number { text-align: right; white-space: nowrap; }
        .notes { border: 1px solid #d1d5db; min-height: 54px; padding: 10px; white-space: pre-wrap; }
        .signature-grid { display: grid; gap: 18px; grid-template-columns: 1fr 1fr; margin-top: 28px; }
        .signature-box { border: 1px solid #d1d5db; min-height: 150px; padding: 12px; text-align: center; }
        .signature-line { border-top: 1px solid #111827; margin-top: 86px; padding-top: 6px; }
        .trace { color: #4b5563; font-size: 10px; margin-top: 18px; word-break: break-all; }
        .footer { border-top: 1px solid #d1d5db; color: #6b7280; font-size: 10px; margin-top: 24px; padding-top: 8px; text-align: center; }
    </style>
</head>
<body>
<main class="page">
    <header class="header">
        <img class="logo" src="{{ asset('img/logo_garate.png') }}" alt="Gárate Hermanos">
        <div class="folio">
            <div class="reference">
                <span class="reference-label">N° Referencia</span>`n                <span class="reference-value">{{ $deliveryReturn->numero_referencia ?? '-' }}</span>
            </div>
            <div class="folio-label" style="margin-top: 8px">Devolución de materiales</div>
            <div class="internal-code">{{ $deliveryReturn->codigo }}</div>
            <div>{{ optional($deliveryReturn->returned_at)->format('d/m/Y H:i') }}</div>
        </div>
    </header>

    <h1>Acta de Devolución de Materiales a Bodega Central</h1>

    <p class="intro">
        Por medio de la presente se deja constancia de la devolución de los materiales indicados en este documento,
        los cuales fueron ingresados al stock de la Bodega Central registrada.
    </p>

    <div class="section-title">Datos generales</div>
    <table>
        <tr>
            <th>Persona que devuelve</th>
            <td>{{ $deliveryReturn->person_name ?: '-' }}</td>
            <th>Cargo</th>
            <td>{{ $deliveryReturn->person_position ?: '-' }}</td>
        </tr>
        <tr>
            <th>Área</th>
            <td>{{ $deliveryReturn->person_area ?: '-' }}</td>
            <th>Ubicación destino</th>
            <td>{{ $deliveryReturn->destinationLocation?->nombre ?: '-' }}</td>
        </tr>
        <tr>
            <th>Movimiento inventario</th>
            <td>{{ $deliveryReturn->movement?->folio ?? '-' }}</td>
            <th>Registrado por</th>
            <td>{{ $deliveryReturn->creator?->name ?: '-' }}</td>
        </tr>
    </table>

    <div class="section-title">Materiales devueltos</div>
    <table>
        <thead>
            <tr>
                <th style="width: 18%">Código</th>
                <th>Material</th>
                <th style="width: 12%">Unidad</th>
                <th style="width: 14%">Cantidad</th>
                <th style="width: 22%">Entrega origen</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($deliveryReturn->items as $item)
                @php
                    $source = $item->deliveryItem?->delivery;
                    $sourceLabel = $source
                        ? ($source->numero_referencia ? 'Ref. '.$source->numero_referencia.' / '.$source->codigo : $source->codigo)
                        : 'Devolución libre';
                @endphp
                <tr>
                    <td>{{ $item->material?->codigo }}</td>
                    <td>{{ $item->material?->nombre }}</td>
                    <td>{{ $item->material?->unit?->codigo ?? '-' }}</td>
                    <td class="number">{{ number_format((float) $item->cantidad, 4, ',', '.') }}</td>
                    <td>{{ $sourceLabel }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="section-title">Observación</div>
    <div class="notes">{{ $deliveryReturn->notes ?: 'Sin observaciones.' }}</div>

    <section class="signature-grid">
        <div class="signature-box">
            <div class="signature-line">
                <strong>{{ $deliveryReturn->person_name ?: '____________________' }}</strong><br>
                Quien devuelve
            </div>
        </div>
        <div class="signature-box">
            <div class="signature-line">
                <strong>{{ $deliveryReturn->creator?->name ?: '-' }}</strong><br>
                Quien recibe / registra
            </div>
        </div>
    </section>

    <div class="trace">
        Hash ledger: {{ $deliveryReturn->movement?->ledger_hash ?? '-' }}
    </div>

    <footer class="footer">
        Documento generado automáticamente por el sistema de inventario.
    </footer>
</main>
</body>
</html>

