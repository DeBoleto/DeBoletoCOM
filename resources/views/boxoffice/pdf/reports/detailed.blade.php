@extends('boxoffice.pdf.layout')
@use('App\Modules\BoxOffice\Support\Money')

@section('per-function', '1')

@section('content')
    @php($defenderReport = $defenderReport ?? false)
    @php($hideCardCommission = $hideCardCommission ?? false)
    @forelse ($functions as $item)
        <div class="function">
            @include('boxoffice.pdf.partials.function-info', ['function' => $item['function']])

            @unless ($defenderReport)
                <p class="section-title">Desglose de Ventas</p>
                <table class="breakdown">
                    <thead>
                        <tr><th>Tipo de venta</th><th class="right">Cantidad Vendidos</th><th class="right">Total</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($item['sales'] as $sale)
                            <tr>
                                <td>{{ $sale['label'] }}</td>
                                <td class="right tabular">{{ $sale['tickets'] }}</td>
                                <td class="right tabular">${{ Money::format($sale['amount']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <p class="section-title">Tabla General Detallada</p>
                <table class="breakdown">
                    <thead>
                        <tr>
                            <th>Localidad</th>
                            <th class="right">Cantidad Vendidos</th>
                            <th class="right">Cantidad Cortesías</th>
                            <th class="right">Precio Lista</th>
                            <th class="right">Comisión DeBoleto</th>
                            <th class="right">Comisión en Línea</th>
                            <th class="right">Total Utilidad</th>
                            <th class="right">Total Comisiones</th>
                            <th class="right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($item['general']['rows'] as $row)
                            <tr>
                                <td>{{ $row['locality'] }}</td>
                                <td class="right tabular">{{ $row['quantity'] }}</td>
                                <td class="right tabular">{{ $row['courtesies'] }}</td>
                                <td class="right tabular">${{ Money::format($row['unit_price']) }}</td>
                                <td class="right tabular">${{ Money::format($row['service']) }}</td>
                                <td class="right tabular">${{ Money::format($row['online']) }}</td>
                                <td class="right tabular">${{ Money::format($row['amount']) }}</td>
                                <td class="right tabular">${{ Money::format($row['commissions']) }}</td>
                                <td class="right tabular">${{ Money::format($row['total']) }}</td>
                            </tr>
                        @empty
                            <tr class="empty"><td colspan="9">Sin ventas.</td></tr>
                        @endforelse
                    </tbody>
                    @if (count($item['general']['rows']))
                        <tfoot>
                            <tr>
                                <td>Totales</td>
                                <td class="right tabular">{{ $item['general']['totals']['quantity'] }}</td>
                                <td class="right tabular">{{ $item['general']['totals']['courtesies'] }}</td>
                                <td></td>
                                <td class="right tabular">${{ Money::format($item['general']['totals']['service']) }}</td>
                                <td class="right tabular">${{ Money::format($item['general']['totals']['online']) }}</td>
                                <td class="right tabular">${{ Money::format($item['general']['totals']['amount']) }}</td>
                                <td class="right tabular">${{ Money::format($item['general']['totals']['commissions']) }}</td>
                                <td class="right tabular">${{ Money::format($item['general']['totals']['total']) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            @endunless

            @foreach ($item['payments'] as $section)
                @php($showCard = $section['show_card'] && ! ($hideCardCommission && ! $section['web']))
                <p class="section-title">{{ $section['title'] }}</p>
                <table class="breakdown">
                    <thead>
                        <tr>
                            @unless ($section['web'])<th>Tipo Venta</th>@endunless
                            <th>Localidad</th>
                            <th class="right">Cantidad Vendidos</th>
                            <th class="right">Precio Lista</th>
                            <th class="right">Comisión DeBoleto</th>
                            @if ($showCard)<th class="right">{{ $section['card_label'] }}</th>@endif
                            <th class="right">Total Utilidad</th>
                            <th class="right">Total Comisiones</th>
                            <th class="right">Total</th>
                            @if ($defenderReport)<th class="right">Total Defender</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($section['rows'] as $row)
                            @php($free = $row['unit_price'] == 0)
                            <tr>
                                @unless ($section['web'])<td>{{ $row['type'] }}</td>@endunless
                                <td>{{ $row['locality'] }}</td>
                                <td class="right tabular">{{ $row['quantity'] }}</td>
                                <td class="right tabular">${{ Money::format($row['unit_price']) }}</td>
                                <td class="right tabular">${{ Money::format($free ? 0 : $row['service']) }}</td>
                                @if ($showCard)<td class="right tabular">${{ Money::format($free ? 0 : $row['card']) }}</td>@endif
                                <td class="right tabular">${{ Money::format($free ? 0 : $row['amount']) }}</td>
                                <td class="right tabular">${{ Money::format($free ? 0 : ($showCard ? $row['commissions'] : $row['service'])) }}</td>
                                <td class="right tabular">${{ Money::format($free ? 0 : ($showCard ? $row['total'] : $row['amount'] + $row['service'])) }}</td>
                                @if ($defenderReport)<td class="right tabular">${{ Money::format($row['defender']) }}</td>@endif
                            </tr>
                        @empty
                            <tr class="empty"><td colspan="10">Sin ventas con esta forma de pago.</td></tr>
                        @endforelse
                    </tbody>
                    @if (count($section['rows']))
                        <tfoot>
                            <tr>
                                <td @unless ($section['web']) colspan="2" @endunless>Totales</td>
                                <td class="right tabular">{{ $section['totals']['quantity'] }}</td>
                                <td></td>
                                <td class="right tabular">${{ Money::format($section['totals']['service']) }}</td>
                                @if ($showCard)<td class="right tabular">${{ Money::format($section['totals']['card']) }}</td>@endif
                                <td class="right tabular">${{ Money::format($section['totals']['amount']) }}</td>
                                <td class="right tabular">${{ Money::format($showCard ? $section['totals']['commissions'] : $section['totals']['service']) }}</td>
                                <td class="right tabular">${{ Money::format($showCard ? $section['totals']['total'] : $section['totals']['amount'] + $section['totals']['service']) }}</td>
                                @if ($defenderReport)<td class="right tabular">${{ Money::format($section['totals']['defender']) }}</td>@endif
                            </tr>
                        </tfoot>
                    @endif
                </table>
            @endforeach

            @if ($defenderReport)
                <table class="breakdown">
                    <thead><tr><th>Comisión Total TicketDefender</th></tr></thead>
                    <tbody><tr><td class="tabular">${{ Money::format($item['defender']) }}</td></tr></tbody>
                </table>
            @else
                <p class="section-title">Desglose de Comisiones</p>
                <table class="breakdown">
                    <thead>
                        <tr><th>Comisión DeBoleto</th><th>Comisión Terminal Bancaria</th><th>Comisión Pago en Línea</th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="tabular">${{ Money::format($item['commissionSummary']['service']) }}</td>
                            <td class="tabular">${{ Money::format($item['commissionSummary']['card']) }}</td>
                            <td class="tabular">${{ Money::format($item['commissionSummary']['online']) }}</td>
                        </tr>
                    </tbody>
                </table>
            @endif
        </div>
    @empty
        <p class="muted">El evento no tiene funciones abiertas.</p>
    @endforelse
@endsection
