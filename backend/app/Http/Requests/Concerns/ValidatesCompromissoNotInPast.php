<?php

namespace App\Http\Requests\Concerns;

use App\Models\Compromisso;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;
use Throwable;

trait ValidatesCompromissoNotInPast
{
    protected function rejectPastSchedule(Validator $validator, ?Compromisso $original = null): void
    {
        if ($validator->errors()->hasAny(['data', 'hora'])) {
            return;
        }

        $data = $this->input('data');

        if (! is_string($data) || $data === '') {
            return;
        }

        $hora = $this->normalizeHora($this->input('hora'));

        if ($original && ! $this->scheduleChanged($original, $data, $hora)) {
            return;
        }

        try {
            $timezone = config('app.timezone');
            $inPast = $hora === null
                ? CarbonImmutable::parse($data, $timezone)->startOfDay()->lt(CarbonImmutable::today($timezone))
                : CarbonImmutable::parse("{$data} {$hora}", $timezone)->lt(CarbonImmutable::now($timezone)->startOfMinute());
        } catch (Throwable) {
            return;
        }

        if ($inPast) {
            $validator->errors()->add('data', 'validation.startsAt.before_now');
        }
    }

    protected function interpretarStartsAt(): void
    {
        $startsAt = $this->input('starts_at') ?? $this->input('startsAt');

        if ($startsAt === null || $startsAt === '') {
            return;
        }

        try {
            $dataHora = is_string($startsAt)
                ? CarbonImmutable::parse($startsAt, config('app.timezone'))->setTimezone(config('app.timezone'))
                : null;
        } catch (Throwable) {
            $dataHora = null;
        }

        $this->merge($dataHora === null ? ['starts_at' => $startsAt] : [
            'data' => $dataHora->toDateString(),
            'hora' => $dataHora->format('H:i'),
        ]);
    }

    private function scheduleChanged(Compromisso $original, string $data, ?string $hora): bool
    {
        $originalData = $original->data?->toDateString();
        $originalHora = $this->normalizeHora($original->hora);

        return $originalData !== CarbonImmutable::parse($data)->toDateString()
            || ($hora !== null && $hora !== $originalHora);
    }

    private function normalizeHora(mixed $hora): ?string
    {
        if (! is_string($hora) || trim($hora) === '') {
            return null;
        }

        return substr(trim($hora), 0, 5);
    }
}
