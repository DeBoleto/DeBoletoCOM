@extends('boxoffice.pdf.layout')
@use('App\Modules\BoxOffice\Support\Money')

@section('content')
    @foreach ($sections as $section)
        <p class="section-title">{{ $section['title'] }}</p>
        <table class="breakdown">
            <thead>
                <tr>
                    <th>Folio</th><th>Hora</th><th>Localidad</th><th>Asiento</th><th class="right">Boletos</th>
                    <th class="right">Total de compras</th><th class="right">Total comisión aplicación</th><th class="right">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($section['rows'] as $row)
                    <tr>
                        <td class="tabular">{{ $row['purchase'] }}</td>
                        <td class="tabular">{{ $row['time'] }}</td>
                        <td>{{ $row['locality'] }}</td>
                        <td>{{ $row['seat'] ?? 'General' }}</td>
                        <td class="right tabular">{{ $row['tickets'] }}</td>
                        <td class="right tabular">${{ Money::format($row['amount']) }}</td>
                        <td class="right tabular">${{ Money::format($row['commission']) }}</td>
                        <td class="right tabular">${{ Money::format($row['total']) }}</td>
                    </tr>
                @empty
                    <tr class="empty"><td colspan="8">Sin ventas este día.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4">Totales</td>
                    <td class="right tabular">{{ $section['totals']['tickets'] }}</td>
                    <td class="right tabular">${{ Money::format($section['totals']['amount']) }}</td>
                    <td class="right tabular">${{ Money::format($section['totals']['commission']) }}</td>
                    <td class="right tabular">${{ Money::format($section['totals']['total']) }}</td>
                </tr>
            </tfoot>
        </table>
    @endforeach

    <p class="section-title">Totales de compra</p>
    <table class="breakdown">
        <thead>
            <tr>
                <th>Localidad</th><th class="right">Cantidad</th><th class="right">Total de compras</th>
                <th class="right">Total comisión aplicación</th><th class="right">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($localities as $row)
                <tr>
                    <td>{{ $row['locality'] }}</td>
                    <td class="right tabular">{{ $row['tickets'] }}</td>
                    <td class="right tabular">${{ Money::format($row['amount']) }}</td>
                    <td class="right tabular">${{ Money::format($row['commission']) }}</td>
                    <td class="right tabular">${{ Money::format($row['total']) }}</td>
                </tr>
            @empty
                <tr class="empty"><td colspan="5">No hubo ventas este día.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td>Totales</td>
                <td class="right tabular">{{ $totals['tickets'] }}</td>
                <td class="right tabular">${{ Money::format($totals['amount']) }}</td>
                <td class="right tabular">${{ Money::format($totals['commission']) }}</td>
                <td class="right tabular">${{ Money::format($totals['total']) }}</td>
            </tr>
        </tfoot>
    </table>
@endsection
