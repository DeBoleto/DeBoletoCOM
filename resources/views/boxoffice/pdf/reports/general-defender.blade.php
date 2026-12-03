@extends('boxoffice.pdf.layout')
@use('App\Modules\BoxOffice\Support\Money')

@section('per-function', '1')

@section('content')
    @forelse ($functions as $item)
        <div class="function">
            @include('boxoffice.pdf.partials.function-info', ['function' => $item['function'], 'stats' => [
                'Total Boletos Vendidos' => $item['sold'],
                'Personas en el Evento' => $item['people'],
            ]])
            <p class="section-title">Desglose de Ventas</p>
            <table class="breakdown">
                <thead>
                    <tr>
                        <th>Zona</th>
                        <th class="right">Precio</th>
                        <th class="right">Aforo</th>
                        <th class="right">Vendidos</th>
                        <th class="right">Venta</th>
                        <th class="right">Total Defender</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($item['lines'] as $line)
                        <tr>
                            <td>{{ $line['locality'] }}</td>
                            <td class="right tabular">${{ Money::format($line['price']) }}</td>
                            <td class="right tabular">{{ $line['capacity'] ?: $line['sold'] }}</td>
                            <td class="right tabular">{{ $line['sold'] }}</td>
                            <td class="right tabular">${{ Money::format($line['saleAmount']) }}</td>
                            <td class="right tabular">${{ Money::format($line['defender']) }}</td>
                        </tr>
                    @empty
                        <tr class="empty"><td colspan="6">Sin localidades.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2">Totales</td>
                        <td class="right tabular">{{ $item['totals']['capacity'] }}</td>
                        <td class="right tabular">{{ $item['totals']['sold'] }}</td>
                        <td class="right tabular">${{ Money::format($item['totals']['saleAmount']) }}</td>
                        <td class="right tabular">${{ Money::format($item['totals']['defender']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @empty
        <p class="muted">El evento no tiene funciones abiertas.</p>
    @endforelse
@endsection
