@extends('boxoffice.pdf.layout')
@use('App\Modules\BoxOffice\Support\Money')

@section('per-function', '1')

@section('content')
    @foreach ($functions as $item)
        <div class="function">
            @include('boxoffice.pdf.partials.function-info', ['function' => $item['function']])
            <p class="section-title">Desglose de Ventas</p>
            <table class="breakdown">
                <thead>
                    <tr><th>Zona</th><th class="right">Total Compras</th><th class="right">Total Boletos</th><th class="right">Total</th></tr>
                </thead>
                <tbody>
                    @forelse ($item['rows'] as $row)
                        <tr>
                            <td>{{ $row['locality'] }}</td>
                            <td class="right tabular">{{ $row['purchases'] }}</td>
                            <td class="right tabular">{{ $row['tickets'] }}</td>
                            <td class="right tabular">${{ Money::format($row['cost']) }}</td>
                        </tr>
                    @empty
                        <tr class="empty"><td colspan="4">Sin envíos.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <td>Totales</td>
                        <td class="right tabular">{{ $item['totals']['purchases'] }}</td>
                        <td class="right tabular">{{ $item['totals']['tickets'] }}</td>
                        <td class="right tabular">${{ Money::format($item['totals']['cost']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endforeach
@endsection
