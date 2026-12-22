<?php

namespace App\Modules\Users\Services;

use App\Modules\Checkout\Services\RaceRegistration;
use App\Modules\Events\Models\EventosCategorias;
use App\Modules\Events\Models\EventosCuestionariosPreguntas;
use App\Modules\Events\Models\EventosKits;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Shared\Models\LegacyModel;
use App\Modules\Tickets\Models\EventoBoletoCarrera;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cambios del cliente al registro de los participantes de su compra de carrera (perfil > Mis
 * compras). Se puede hasta el día que cae profile.participants_edit_days_before_kit días antes
 * de la entrega de kits (eventos_kits.entrega_fecha), inclusive; sin fecha de entrega no se puede.
 * Solo se cambian las respuestas del cuestionario vigente del evento; la categoría no cambia.
 */
class ParticipantEditor
{
    private const ACTIVE_EVENT = 2;

    /**
     * Columnas de deboletox con catálogo y las palabras con las que se reconoce su pregunta.
     */
    private const LEGACY_CATALOGS = [
        'talla' => ['talla'],
        'tipo_sangre' => ['sangre'],
        'genero' => ['genero', 'sexo'],
    ];

    public function __construct(
        private readonly RaceRegistration $registration,
        private readonly DigitalTickets $tickets,
    ) {}

    /**
     * Enlace a la edición de participantes de cada compra que todavía la permite.
     *
     * @param  list<array<string, mixed>>  $purchases  resultado de DigitalTickets::purchases
     * @return array<int, array{url: string, until: string}>
     */
    public function links(array $purchases): array
    {
        $candidates = collect($purchases)->filter(fn (array $purchase) => ($purchase['action']['type'] ?? null) === 'ticket' && $purchase['tickets'] > 0);

        if ($candidates->isEmpty()) {
            return [];
        }

        $raceCategories = EventosCategorias::query()->carreras()->pluck('pk_evento_categoria')->map(fn ($id) => (int) $id)->all();
        $races = EventoVista::query()
            ->whereIn('pk_evento', $candidates->pluck('event.id')->unique()->values())
            ->whereIn('pk_evento_categoria', $raceCategories)
            ->pluck('pk_evento')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($races === []) {
            return [];
        }

        $deadlines = array_filter($this->deadlines($races), fn (Carbon $deadline) => $this->isOpen($deadline));

        if ($deadlines === []) {
            return [];
        }

        $withQuestions = EventosCuestionariosPreguntas::query()->whereIn('pk_evento', array_keys($deadlines))->where('eliminado', 0)->distinct()->pluck('pk_evento')->map(fn ($id) => (int) $id)->all();
        $candidates = $candidates->filter(fn (array $purchase) => in_array((int) $purchase['event']['id'], $withQuestions, true));
        $registered = EventoBoletoCarrera::query()->whereIn('pk_evento_compra', $candidates->pluck('folio'))->distinct()->pluck('pk_evento_compra')->map(fn ($id) => (int) $id)->all();

        return $candidates
            ->filter(fn (array $purchase) => in_array((int) $purchase['folio'], $registered, true))
            ->mapWithKeys(fn (array $purchase) => [(int) $purchase['folio'] => [
                'url' => route('profile.participants', $purchase['code']),
                'until' => $this->lastDay($deadlines[(int) $purchase['event']['id']]),
            ]])
            ->all();
    }

    /**
     * Motivo por el que la compra no permite cambiar a sus participantes, o null si lo permite.
     */
    public function unavailable(EventosCompras $purchase): ?string
    {
        if (($reason = $this->tickets->unavailable($purchase)) !== null) {
            return $reason;
        }

        $event = EventoVista::query()->find($purchase->pk_evento);

        if ($event === null || (int) $event->pk_evento_status !== self::ACTIVE_EVENT || ! EventosCategorias::isRace($event->pk_evento_categoria)
            || $this->registration->questionnaire($event->pk_evento) === [] || $this->tickets->runnersOf($purchase)->isEmpty()) {
            return 'Esta compra no tiene registro de participantes.';
        }

        $deadline = $this->deadlines([(int) $event->pk_evento])[(int) $event->pk_evento] ?? null;

        if ($deadline === null || ! $this->isOpen($deadline)) {
            return 'Los datos de los participantes ya no se pueden modificar.';
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function form(EventosCompras $purchase): array
    {
        $event = EventoVista::query()->findOrFail($purchase->pk_evento);
        $questions = $this->registration->questionnaire($event->pk_evento);

        return [
            'event' => ['id' => $event->pk_evento, 'name' => $event->evento],
            'purchase' => ['code' => $purchase->codigo, 'folio' => $purchase->pk_evento_compra],
            'until' => $this->lastDay($this->deadlines([(int) $event->pk_evento])[(int) $event->pk_evento]),
            'questions' => $questions,
            'participants' => $this->tickets->runnersOf($purchase)->map(fn (array $item) => [
                'id' => $item['runner']->pk_evento_boleto_carrera,
                'number' => (int) $item['runner']->getAttribute('num_participante') ?: null,
                'locality' => $item['ticket']->localidad?->evento_localidad,
                'answers' => $this->prefill($item['runner'], $questions, (int) $event->pk_evento),
            ])->all(),
        ];
    }

    /**
     * @param  array<int|string, mixed>  $input  [pk_evento_boleto_carrera => [pregunta => respuesta]]
     *
     * @throws ValidationException
     */
    public function save(EventosCompras $purchase, array $input): void
    {
        $runners = $this->tickets->runnersOf($purchase)->pluck('runner')->keyBy('pk_evento_boleto_carrera');
        $given = $runners->map(fn (EventoBoletoCarrera $runner) => (array) ($input[$runner->pk_evento_boleto_carrera]['respuestas'] ?? []))->all();
        $answers = $this->registration->validateAnswers((int) $purchase->pk_evento, $given);

        DB::transaction(function () use ($runners, $answers, $purchase) {
            foreach ($answers as $runnerId => $runnerAnswers) {
                $this->registration->update($runners->get($runnerId), (int) $purchase->pk_evento, $runnerAnswers);
            }
        });

        Log::info('Participantes modificados por el cliente', ['compra' => $purchase->pk_evento_compra, 'corredores' => array_keys($answers)]);
    }

    /**
     * Momento en que se cierran los cambios de cada evento con fecha de entrega de kits.
     *
     * @param  list<int>  $eventIds
     * @return array<int, Carbon>
     */
    private function deadlines(array $eventIds): array
    {
        $days = max(0, (int) config('profile.participants_edit_days_before_kit', 2));
        $timezone = LegacyModel::legacyTimezone();

        return EventosKits::query()
            ->whereIn('pk_evento', $eventIds)
            ->where('eliminado', 0)
            ->whereNotNull('entrega_fecha')
            ->get(['pk_evento', 'entrega_fecha'])
            ->groupBy(fn (EventosKits $kit) => (int) $kit->pk_evento)
            ->map(fn ($kits) => $kits
                ->map(fn (EventosKits $kit) => Carbon::parse($kit->getRawOriginal('entrega_fecha'), $timezone)->startOfDay()->subDays($days)->addDay())
                ->min())
            ->all();
    }

    private function isOpen(Carbon $deadline): bool
    {
        return Carbon::now(LegacyModel::legacyTimezone())->lt($deadline);
    }

    private function lastDay(Carbon $deadline): string
    {
        return $deadline->copy()->subDay()->locale('es')->translatedFormat('j \d\e F');
    }

    /**
     * Respuesta actual de cada pregunta: la del cuestionario o, si no la tiene, la de las
     * columnas fijas del registro (deboletox y taquilla).
     *
     * @param  list<array<string, mixed>>  $questions  RaceRegistration::questionnaire
     * @return array<int, string>
     */
    private function prefill(EventoBoletoCarrera $runner, array $questions, int $eventId): array
    {
        $runner->loadMissing('respuestas');
        $answers = $runner->respuestas->keyBy('pk_evento_cuestionario_pregunta');
        $values = [];

        foreach ($questions as $question) {
            $answer = $answers->get($question['id']);

            if ($answer !== null) {
                $values[$question['id']] = $question['options'] !== []
                    ? $this->option($question, (string) $answer->respuesta, $answer->pk_cuestionario_pregunta_opcion)
                    : trim((string) $answer->respuesta);

                continue;
            }

            $values[$question['id']] = $this->legacyValue($runner, $question, $eventId, $runner->respuestas->isEmpty());
        }

        return $values;
    }

    private function legacyValue(EventoBoletoCarrera $runner, array $question, int $eventId, bool $legacy): string
    {
        if ($question['field'] !== null) {
            $value = trim((string) $runner->getAttribute($question['field']));

            return $question['field'] === 'fecha_nacimiento' ? substr($value, 0, 10) : $value;
        }

        if (! $legacy || ($column = $this->legacyColumn($question['label'])) === null) {
            return '';
        }

        $config = (array) config('profile.race');
        $catalog = match ($column) {
            'talla' => is_array($config['event_sizes'][$eventId] ?? null) ? $config['event_sizes'][$eventId] : ($config['sizes'] ?? []),
            'tipo_sangre' => $config['blood_types'] ?? [],
            default => $config['genders'] ?? [],
        };
        $position = (int) $runner->getAttribute($column);
        $label = $position > 0 ? (string) ($catalog[$position - 1] ?? '') : '';

        return $question['options'] !== [] ? $this->option($question, $label) : $label;
    }

    private function legacyColumn(string $label): ?string
    {
        $text = $this->normalize($label);

        foreach (self::LEGACY_CATALOGS as $column => $words) {
            foreach ($words as $word) {
                if (str_contains($text, $word)) {
                    return $column;
                }
            }
        }

        return null;
    }

    /**
     * Id (texto) de la opción elegida: la guardada o la que tiene el mismo texto.
     */
    private function option(array $question, string $text, ?int $optionId = null): string
    {
        $options = collect($question['options']);
        $match = ($optionId ? $options->firstWhere('id', $optionId) : null)
            ?? $options->first(fn (array $option) => $text !== '' && $this->normalize($option['label']) === $this->normalize($text));

        return $match === null ? '' : (string) $match['id'];
    }

    private function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii($text))));
    }
}
