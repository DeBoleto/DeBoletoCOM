@use('App\Modules\BoxOffice\Support\Barcode')
@use('App\Modules\BoxOffice\Support\SeatLabel')
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Boletos — {{ $evento->evento }}</title>
    <style>
        @page { margin: 40px 44px; }
        body { margin: 0; font-family: "DejaVu Sans Condensed", "DejaVu Sans", sans-serif; color: #1a4253; font-size: 11px; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .layout { width: 100%; border-collapse: collapse; }
        .layout > tbody > tr > td { vertical-align: top; padding: 0; }
        .ticket { width: 400px; border: 1px solid #d5dbe1; border-radius: 6px; background: #fff; }
        .ticket table { width: 100%; border-collapse: collapse; }
        .head td { padding: 18px 20px; vertical-align: middle; }
        .head img { width: 110px; }
        .head .kind { text-align: right; color: #153f4f; font-size: 15px; font-weight: bold; text-transform: uppercase; }
        .event { color: #fff; text-align: center; padding: 30px 26px; }
        .event h1 { margin: 0 0 8px; font-size: 24px; line-height: 1.1; text-transform: uppercase; }
        .event span { font-size: 11px; text-transform: uppercase; }
        .when { background: #434040; color: rgba(255, 255, 255, 0.92); }
        .when td { width: 50%; padding: 14px 10px; text-align: center; }
        .label { display: block; margin-bottom: 3px; color: #a3afc1; font-size: 9px; font-weight: bold; text-transform: uppercase; }
        .when .label { color: #c7ced8; }
        .value { font-size: 13px; font-weight: bold; text-transform: uppercase; }
        .body { padding: 22px 26px 6px; }
        .facts td { width: 33.3%; padding: 0 6px 16px 0; vertical-align: top; }
        .courtesy { color: #e24a4a; }
        .code { font-size: 10px; font-weight: bold; word-break: break-all; }
        .info { padding: 4px 26px 20px; }
        .info strong { display: block; margin-bottom: 3px; color: #a3afc1; font-size: 10px; text-transform: uppercase; }
        .info em { font-size: 10px; color: #5a6672; }
        .stub { border-top: 1.5px dashed #a3afc1; padding: 18px 0 22px; text-align: center; }
        .stub img { width: 150px; height: 150px; }
        .stub .folio { margin-top: 6px; font-size: 10px; color: #5a6672; }
        .sponsors { padding: 150px 0 0 28px; text-align: center; }
        .sponsors img { width: 230px; margin-bottom: 26px; }
    </style>
</head>
<body>
    @foreach ($boletos as $boleto)
        @php($seat = SeatLabel::parts($boleto['asiento']))
        <div class="page">
            <table class="layout">
                <tr>
                    <td>
                        <div class="ticket">
                            <table class="head">
                                <tr>
                                    <td>
                                        @if ($logo)
                                            <img src="{{ $logo }}" alt="DeBoleto">
                                        @else
                                            <strong>DeBoleto</strong>
                                        @endif
                                    </td>
                                    <td class="kind">Boleto digital</td>
                                </tr>
                            </table>

                            <div class="event" style="background: {{ $color }};">
                                <h1>{{ $evento->evento }}</h1>
                                <span>{{ $evento->direccionEvento() ?? $evento->escenario }}</span>
                            </div>

                            <table class="when">
                                <tr>
                                    <td><span class="label">Fecha</span><span class="value">{{ $funcion?->fecha_natural }}</span></td>
                                    <td><span class="label">Hora</span><span class="value">{{ $funcion?->hora_natural }} hrs.</span></td>
                                </tr>
                            </table>

                            <div class="body">
                                <table class="facts">
                                    <tr>
                                        <td><span class="label">Zona</span><span class="value">{{ $boleto['localidad'] }}</span></td>
                                        @forelse ($seat as $part)
                                            <td><span class="label">{{ $part['label'] }}</span><span class="value">{{ $part['value'] }}</span></td>
                                        @empty
                                            <td colspan="2"><span class="label">Acceso</span><span class="value">General</span></td>
                                        @endforelse
                                    </tr>
                                    <tr>
                                        @if ($boleto['cortesia'])
                                            <td colspan="2"><span class="label">Precio</span><span class="value courtesy">Cortesía</span></td>
                                        @else
                                            <td><span class="label">Precio</span><span class="value">${{ $boleto['precio'] }}</span></td>
                                            <td><span class="label">Cargo por servicio</span><span class="value">${{ $boleto['comision'] }}</span></td>
                                        @endif
                                        <td><span class="label">Código compra</span><span class="value">{{ $evento->pk_evento }}-[{{ $boleto['pk_evento_compra'] }}]</span></td>
                                    </tr>
                                    @if ($boleto['localidad_text'])
                                        <tr>
                                            <td colspan="3"><span class="label">Tipo de boleto</span><span class="value">{{ $boleto['localidad_text'] }}</span></td>
                                        </tr>
                                    @endif
                                    <tr>
                                        <td colspan="3"><span class="label">Código</span><span class="code">{{ $boleto['codigo'] }}</span></td>
                                    </tr>
                                </table>
                            </div>

                            <div class="info">
                                <strong>Este es tu boleto</strong>
                                <em>Puedes presentarlo en el celular el día del evento o imprimirlo en hoja blanca. El código QR debe verse con claridad.</em>
                            </div>

                            <div class="stub">
                                <img src="{{ Barcode::qrDataUri((string) $boleto['pk_evento_funcion_boleto'], 300) }}" alt="Código QR del boleto">
                                <div class="folio">Folio {{ $boleto['folio'] }}</div>
                            </div>
                        </div>
                    </td>
                    @if ($patrocinadores)
                        <td class="sponsors">
                            @foreach ($patrocinadores as $patrocinador)
                                <img src="{{ $patrocinador['image'] }}" alt="{{ $patrocinador['name'] }}">
                            @endforeach
                        </td>
                    @endif
                </tr>
            </table>
        </div>
    @endforeach
</body>
</html>
