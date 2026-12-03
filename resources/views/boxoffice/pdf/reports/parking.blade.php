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
                        <th>Localidad</th>
                        <th class="right">Cantidad Vendidos</th>
                        <th class="right">Precio Lista</th>
                        <th class="right">Comisión DeBoleto</th>
                        <th class="right">Total Utilidad</th>
                        <th class="right">Total Comisión</th>
                        <th class="right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td>{{ $row['locality'] }}</td>
                            <td class="right tabular">{{ $row['total'] }}</td>
                            <td class="right tabular">${{ Money::format($row['price']) }}</td>
                            <td class="right tabular">${{ Money::format($row['commission']) }}</td>
                            <td class="right tabular">${{ Money::format($row['amount']) }}</td>
                            <td class="right tabular">${{ Money::format($row['commissions']) }}</td>
                            <td class="right tabular">${{ Money::format($row['grandTotal']) }}</td>
                        </tr>
                    @empty
                        <tr class="empty"><td colspan="7">Sin pases vendidos.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <td>Totales</td>
                        <td class="right tabular">{{ $totals['total'] }}</td>
                        <td></td>
                        <td></td>
                        <td class="right tabular">${{ Money::format($totals['amount']) }}</td>
                        <td class="right tabular">${{ Money::format($totals['commissions']) }}</td>
                        <td class="right tabular">${{ Money::format($totals['grandTotal']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @empty
        <p class="muted">El evento no tiene funciones abiertas.</p>
    @endforelse
@endsection
