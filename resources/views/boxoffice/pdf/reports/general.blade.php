@extends('boxoffice.pdf.layout')
@use('App\Modules\BoxOffice\Support\Money')

@section('per-function', '1')

@section('content')
    @forelse ($functions as $item)
        <div class="function">
            @include('boxoffice.pdf.partials.function-info', ['function' => $item['function'], 'stats' => [
                'Total Boletos Vendidos' => $item['sold'],
                'Total Cortesías' => $item['courtesies'],
                'Total Reservaciones' => $item['reserved'],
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
                        <th class="right">Cortesías</th>
                        <th class="right">Reservados</th>
                        @if ($pendingColumns)<th class="right">Pendientes</th><th class="right">X cobrar</th>@endif
                        <th class="right">Usados</th>
                        <th class="right">Disponibles</th>
                        <th class="right">Venta</th>
                        @if ($item['hasCapacity'])<th class="right">Porcentaje de venta</th>@endif
                        <th class="right">Por vender</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($item['lines'] as $line)
                        <tr>
                            <td>{{ $line['locality'] }}</td>
                            <td class="right tabular">${{ Money::format($line['price']) }}</td>
                            <td class="right tabular">{{ $line['capacity'] ?: $line['sold'] }}</td>
                            <td class="right tabular">{{ $line['sold'] }}</td>
                            <td class="right tabular">{{ $line['courtesies'] }}</td>
                            <td class="right tabular">{{ $line['blocked'] }}</td>
                            @if ($pendingColumns)
                                <td class="right tabular">{{ $line['toSell'] }}</td>
                                <td class="right tabular">${{ Money::format($line['toCollect']) }}</td>
                            @endif
                            <td class="right tabular">{{ $line['used'] }}</td>
                            <td class="right tabular">{{ $line['available'] }}</td>
                            <td class="right tabular">${{ Money::format($line['saleAmount']) }}</td>
                            @if ($item['hasCapacity'])<td class="right tabular">{{ number_format($line['percentage'], 2) }} %</td>@endif
                            <td class="right tabular">${{ Money::format($line['pendingAmount']) }}</td>
                        </tr>
                    @empty
                        <tr class="empty"><td colspan="13">Sin localidades.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2">Totales</td>
                        <td class="right tabular">{{ $item['totals']['capacity'] }}</td>
                        <td class="right tabular">{{ $item['totals']['sold'] }}</td>
                        <td class="right tabular">{{ $item['totals']['courtesies'] }}</td>
                        <td class="right tabular">{{ $item['totals']['blocked'] }}</td>
                        @if ($pendingColumns)
                            <td class="right tabular">{{ $item['totals']['toSell'] }}</td>
                            <td class="right tabular">${{ Money::format($item['totals']['toCollect']) }}</td>
                        @endif
                        <td class="right tabular">{{ $item['totals']['used'] }}</td>
                        <td class="right tabular">{{ $item['totals']['available'] }}</td>
                        <td class="right tabular">${{ Money::format($item['totals']['saleAmount']) }}</td>
                        @if ($item['hasCapacity'])<td class="center">-</td>@endif
                        <td class="right tabular">${{ Money::format($item['totals']['pendingAmount']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @empty
        <p class="muted">El evento no tiene funciones abiertas.</p>
    @endforelse
@endsection
