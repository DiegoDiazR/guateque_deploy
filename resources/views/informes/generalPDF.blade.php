{{--
    Informe general en PDF (2026-11-30). Plantilla compartida por todos los municipios, hoja A4 horizontal.
    Identidad desde App\Support\PdfIdentidad. Las columnas y las filas las arma App\Support\Informes\Constructor.
--}}
@php
    $id = \App\Support\PdfIdentidad::datos();
    $n = count($columnas);
    $tam = $n > 9 ? '6.4pt' : ($n > 6 ? '7.2pt' : '8pt');
    $valor = function ($v, $tipo) {
        if ($v === null) { return ''; }
        if ($tipo === 'dinero') { return '$ ' . number_format($v, 0, ',', '.'); }
        if ($tipo === 'entero_total') { return number_format($v, 0, ',', '.'); }
        if ($tipo === 'decimal') { return number_format($v, 2, ',', '.'); }
        if ($tipo === 'fecha') { return substr($v, 8, 2) . '/' . substr($v, 5, 2) . '/' . substr($v, 0, 4); }
        return $v;
    };
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }}</title>
    @include('pdf._estilos', ['tam' => 'A4 landscape'])
    <style>
        table.datos th { white-space: normal; }
        table.datos td { font-size: {{ $tam }}; }
        table.datos td.num { text-align: right; white-space: nowrap; }
        table.datos td.cen { text-align: center; white-space: nowrap; }
        .resumen { font-size: 8pt; margin-bottom: 7pt; color: {{ $id['c']['tenue'] }}; }
        .resumen b { color: {{ $id['c']['tinta'] }}; }
    </style>
</head>
<body>
    @include('pdf._marco', [
        'caja' => ['rotulo' => mb_strtoupper($titulo, 'UTF-8'), 'valor' => number_format($total, 0, ',', '.'),
                   'l1' => $nombreFila . ($agrupado ? ' agrupadas' : ''), 'l2' => 'Generado el ' . $generado],
        'anchoCaja' => 210,
    ])

    <div class="resumen">
        <b>Filtros:</b> {{ $descripcion ? implode(' | ', $descripcion) : 'ninguno' }}
    </div>

    <table class="datos">
        <thead>
            <tr>
                @foreach($columnas as $c)
                <th>{{ $c['t'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($filas as $i => $fila)
            <tr class="{{ $i % 2 == 1 ? 'par' : '' }}">
                @foreach($columnas as $j => $c)
                <td class="{{ in_array($c['tipo'], ['dinero', 'decimal']) ? 'num' : (in_array($c['tipo'], ['entero', 'fecha']) ? 'cen' : '') }}">{{ $valor($fila[$j], $c['tipo']) }}</td>
                @endforeach
            </tr>
            @endforeach
            @if($totales)
            <tr class="totales">
                @foreach($columnas as $j => $c)
                <td style="text-align: {{ $c['suma'] ? ($c['tipo'] === 'entero' ? 'center' : 'right') : 'left' }};">{{ $c['suma'] ? $valor($totales[$c['alias']] ?? 0, $c['tipo'] === 'entero' ? 'entero_total' : $c['tipo']) : ($j === 0 ? 'Total' : '') }}</td>
                @endforeach
            </tr>
            @endif
        </tbody>
    </table>
</body>
</html>
