@extends('boxoffice.pdf.layout')
@use('App\Modules\BoxOffice\Support\Money')

@section('content')
    <p class="section-title">Desglose de Pagos</p>
    <table class="breakdown">
        <thead>
            <tr><th>Descripción</th><th class="right">Monto</th><th>Motivo</th><th>Fecha pago</th><th>Comentarios</th></tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row['description'] }}</td>
                    <td class="right tabular">${{ Money::format($row['amount']) }}</td>
                    <td>{{ $row['reason'] }}</td>
                    <td class="tabular">{{ $row['date'] }}</td>
                    <td>{{ $row['comments'] }}</td>
                </tr>
            @empty
                <tr class="empty"><td colspan="5">No hay pagos registrados.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr><td>Totales</td><td class="right tabular">${{ Money::format($total) }}</td><td colspan="3"></td></tr>
        </tfoot>
    </table>
@endsection
