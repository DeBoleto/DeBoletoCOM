<?php

namespace App\Modules\BoxOffice\Services\Printing;

use App\Modules\Events\Models\EventosCategorias;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Events\Support\EventSponsors;
use App\Modules\Orders\Enums\DeliveryMethod;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Shared\Models\LegacyModel;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Models\BoletosFormatoTipo;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use App\Modules\Users\Models\Usuarios;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;
use ZipStream\ZipStream;

class TicketPrintService
{
    public function __construct(private readonly TicketPresenter $presenter) {}

    /**
     * Página de impresión física de una compra. Marca los boletos como impresos.
     */
    public function printView(EventosCompras $purchase, Usuarios $user, string $strategy = TicketPresenter::STORED, ?int $formatId = null): View
    {
        $data = $this->presenter->forPurchase($purchase, $strategy);
        $this->markDelivered($purchase->boletos(), $user, printed: true);
        $this->recordDelivery([$purchase->pk_evento_compra], DeliveryMethod::Printed, $user);

        return view('boxoffice.print.formats.'.$this->formatFor($data['evento'], $user, false, $formatId), $data);
    }

    /**
     * Impresión de boletos sueltos (cortesías).
     *
     * @param  Collection<int, EventosFuncionesBoletos>  $tickets
     */
    public function printCourtesies(Collection $tickets, Usuarios $user, ?int $formatId = null): View
    {
        $data = $this->presenter->forTickets($tickets);
        $this->markDelivered(EventosFuncionesBoletos::query()->whereKey($tickets->modelKeys()), $user, printed: true);
        $this->recordDelivery($tickets->pluck('pk_evento_compra')->unique()->all(), DeliveryMethod::Printed, $user);

        return view('boxoffice.print.formats.'.$this->formatFor($data['evento'], $user, true, $formatId), $data);
    }

    /**
     * Boleto digital en PDF. Marca los boletos como entregados.
     */
    public function digitalPdf(EventosCompras $purchase, Usuarios $user, string $strategy = TicketPresenter::DIGITAL, bool $printed = false): Response
    {
        $document = $this->classicDigitalDocument($purchase, $strategy);
        $this->markDelivered($purchase->boletos(), $user, $printed);
        $this->recordDelivery([$purchase->pk_evento_compra], DeliveryMethod::Digital, $user);

        return $document->download('compra-'.$purchase->pk_evento_compra.'.pdf');
    }

    public function digitalDocument(EventosCompras $purchase, string $strategy = TicketPresenter::DIGITAL): DomPdf
    {
        return Pdf::loadView('boxoffice.pdf.digital-ticket', $this->presenter->forPurchase($purchase, $strategy))
            ->setPaper('letter');
    }

    /**
     * Boleto digital con el diseño de deboletox, para ventas y cortesías de
     * taquilla y del panel (la compra web usa digitalDocument).
     */
    public function classicDigitalDocument(EventosCompras $purchase, string $strategy = TicketPresenter::DIGITAL): DomPdf
    {
        return $this->classicPdf($this->classicDigitalData($purchase, $strategy));
    }

    /**
     * Un PDF digital por boleto, comprimidos en un ZIP. Marca los boletos
     * como entregados.
     */
    public function digitalZip(EventosCompras $purchase, Usuarios $user): Response
    {
        $data = $this->classicDigitalData($purchase, TicketPresenter::DIGITAL);
        $stream = fopen('php://temp', 'r+b');
        $zip = new ZipStream(outputStream: $stream, sendHttpHeaders: false, defaultEnableZeroHeader: false);

        foreach ($data['boletos'] as $index => $ticket) {
            $zip->addFile(
                fileName: $this->ticketFileName($purchase, $ticket, $index),
                data: $this->classicPdf(['boletos' => [$ticket]] + $data)->output(),
            );
        }

        $zip->finish();
        rewind($stream);
        $content = (string) stream_get_contents($stream);
        fclose($stream);

        $this->markDelivered($purchase->boletos(), $user, printed: false);
        $this->recordDelivery([$purchase->pk_evento_compra], DeliveryMethod::Digital, $user);

        return response($content, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="compra-'.$purchase->pk_evento_compra.'-boletos.zip"',
        ]);
    }

    /**
     * @param  array<string, mixed>  $ticket
     */
    private function ticketFileName(EventosCompras $purchase, array $ticket, int $index): string
    {
        $seat = (string) ($ticket['asiento'] ?? '');
        $seat = $seat === '' || str_starts_with($seat, 'NA_NA') ? '' : '-'.preg_replace('/[^A-Za-z0-9_-]+/', '', $seat);

        return sprintf('compra-%d-boleto-%02d%s.pdf', $purchase->pk_evento_compra, $index + 1, $seat);
    }

    /**
     * @return array<string, mixed>
     */
    private function classicDigitalData(EventosCompras $purchase, string $strategy): array
    {
        $data = $this->presenter->forPurchase($purchase, $strategy);
        $event = $data['evento'];
        $settings = (array) config('boxoffice.digital_pdf');
        $fullPass = (int) $event->pk_evento_tipo === (int) $settings['fullpass_type'];

        return $data + [
            'logo' => $this->imageDataUri($fullPass ? 'images/logo_full.png' : 'images/logo-boleto.png'),
            'color' => $fullPass
                ? $settings['fullpass_color']
                : ($settings['category_colors'][(int) $event->pk_evento_categoria] ?? $settings['color']),
            'patrocinadores' => collect(EventSponsors::for($event->pk_evento, EventosCategorias::isRace($event->pk_evento_categoria)))
                ->map(fn (array $sponsor) => ['name' => $sponsor['name'], 'image' => $this->imageDataUri($sponsor['image'])])
                ->filter(fn (array $sponsor) => $sponsor['image'] !== null)
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function classicPdf(array $data): DomPdf
    {
        return Pdf::loadView('boxoffice.pdf.digital-ticket-classic', $data)
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper('letter');
    }

    private function imageDataUri(string $path): ?string
    {
        $file = public_path(ltrim(parse_url($path, PHP_URL_PATH) ?? '', '/'));

        if (! is_file($file)) {
            return null;
        }

        return 'data:'.(mime_content_type($file) ?: 'image/png').';base64,'.base64_encode((string) file_get_contents($file));
    }

    public function markDelivered(Builder|HasMany $tickets, Usuarios $user, bool $printed): void
    {
        $tickets->update([
            'impresion' => $printed ? 1 : 0,
            'pk_evento_funcion_boleto_status' => TicketStatus::Issued->value,
            'modificacion_pk_usuario' => $user->pk_usuario,
            'modificacion_fecha' => Carbon::now(LegacyModel::legacyTimezone()),
        ]);
    }

    /**
     * Guarda en la compra el último medio por el que se entregaron sus boletos.
     *
     * @param  list<int>  $purchaseIds
     */
    public function recordDelivery(array $purchaseIds, DeliveryMethod $method, Usuarios $user): void
    {
        EventosCompras::query()->whereKey($purchaseIds)->update([
            'entrega_medio' => $method->value,
            'entrega_fecha' => Carbon::now(LegacyModel::legacyTimezone()),
            'entrega_pk_usuario' => $user->pk_usuario,
        ]);
    }

    /**
     * Prioridad: formato elegido del catálogo > formato del usuario > formato del evento.
     */
    public function formatFor(EventoVista $event, Usuarios $user, bool $courtesy = false, ?int $catalogFormatId = null): string
    {
        if ($catalogFormatId !== null && ($view = $this->catalogView($catalogFormatId))) {
            return $view;
        }

        $formatId = $user->pk_formato_boleto ?? $event->pk_boleto_formato_tipo;
        $formats = $courtesy
            ? config('boxoffice.courtesy_print_formats') + config('boxoffice.print_formats')
            : config('boxoffice.print_formats');

        return $formats[$formatId] ?? config('boxoffice.default_print_format');
    }

    /**
     * @return array<int, string> id => etiqueta, solo formatos con vista conocida.
     */
    public function catalog(): array
    {
        return BoletosFormatoTipo::query()
            ->orderBy('pk_boleto_formato_tipo')
            ->get()
            ->filter(fn (BoletosFormatoTipo $format) => $this->viewFromLegacy((string) $format->vista) !== null)
            ->mapWithKeys(fn (BoletosFormatoTipo $format) => [
                $format->pk_boleto_formato_tipo => $format->boleto_formato_tipo ?? class_basename(str_replace('.', '\\', (string) $format->vista)),
            ])
            ->all();
    }

    private function catalogView(int $formatId): ?string
    {
        $legacy = BoletosFormatoTipo::query()->whereKey($formatId)->value('vista');

        return $legacy ? $this->viewFromLegacy($legacy) : null;
    }

    private function viewFromLegacy(string $legacyView): ?string
    {
        $basename = str_contains($legacyView, '.') ? substr($legacyView, strrpos($legacyView, '.') + 1) : $legacyView;

        return config('boxoffice.legacy_format_views')[$basename] ?? null;
    }
}
