<?php namespace Saybme\Ub\Classes\LicensePlate;

use Saybme\Ub\Models\Carnumber;
use Log;

/**
 * Генерация SVG гос. номера и сохранение в Carnumber.plate_svg.
 */
class PlatePhotoService
{
    private LicensePlateGenerator $generator;

    public function __construct(?LicensePlateGenerator $generator = null)
    {
        $this->generator = $generator ?? new LicensePlateGenerator();
    }

    /**
     * @return array{type:string,number:string,region:string}|null
     */
    public function extractFromCarnumber(Carnumber $item): ?array
    {
        $typeId = (int) $item->type;
        $generatorType = $this->mapSiteType($typeId);
        if ($generatorType === null) {
            return null;
        }

        $props = is_array($item->props) ? $item->props : [];

        $series = trim((string) ($item->series ?: $this->joinParts($props['series'] ?? null)));
        $digits = trim((string) ($item->number ?: $this->joinParts($props['number'] ?? null)));
        $region = trim((string) ($item->region ?: $this->joinParts($props['region'] ?? null)));

        $region = preg_replace('/\D+/', '', $region) ?? '';
        if ($region === '') {
            return null;
        }

        $number = $this->composeNumber($typeId, $series, $digits, $props);
        $number = preg_replace('/\s+/u', '', (string) $number) ?? '';
        if ($number === '') {
            return null;
        }

        return [
            'type' => $generatorType,
            'number' => $number,
            'region' => $region,
        ];
    }

    public function fingerprint(Carnumber $item): string
    {
        $payload = $this->extractFromCarnumber($item);
        if ($payload === null) {
            return '';
        }
        return $payload['type'] . '|' . $payload['number'] . '|' . $payload['region'];
    }

    /**
     * Проверка props/полей формы по типу. Бросает ValidationException.
     *
     * @param array<string,mixed> $props
     */
    public function assertPropsValid(int $typeId, array $props, bool $required = true): void
    {
        $body = PlateValidator::bodyFromProps($typeId, $props);
        $region = '';
        if (isset($props['region'])) {
            $region = is_array($props['region'])
                ? $this->joinParts($props['region'])
                : (string) $props['region'];
        }

        $body = preg_replace('/\s+/u', '', $body) ?? '';
        $regionDigits = preg_replace('/\D+/', '', $region) ?? '';

        if ($body === '' && $regionDigits === '') {
            if ($required) {
                throw new \ValidationException([
                    'props.number' => 'Укажите госномер: ' . PlateValidator::formatHint($typeId) . '.',
                ]);
            }
            return;
        }

        try {
            (new PlateValidator())->parseSiteType($typeId, $body, $region);
        } catch (PlateException $e) {
            throw new \ValidationException([
                'props.number' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Собрать SVG для записи (без сохранения).
     */
    public function buildSvg(Carnumber $item): ?string
    {
        $payload = $this->extractFromCarnumber($item);
        if ($payload === null) {
            return null;
        }

        try {
            $svg = $this->generator->toSvg(
                $payload['type'],
                $payload['number'],
                $payload['region']
            );
        } catch (PlateException $e) {
            Log::info('PlatePhotoService: skip generate — ' . $e->getMessage(), [
                'carnumber_id' => $item->id,
                'payload' => $payload,
            ]);
            return null;
        } catch (\Throwable $e) {
            Log::error('PlatePhotoService: generate failed', [
                'carnumber_id' => $item->id,
                'message' => $e->getMessage(),
            ]);
            return null;
        }

        // для HTML — без XML-декларации
        return preg_replace('/^\s*<\?xml[^>]*>\s*/u', '', $svg) ?? $svg;
    }

    /**
     * Генерирует SVG и пишет в plate_svg (без File/photo).
     */
    public function attachToCarnumber(Carnumber $item): bool
    {
        $svg = $this->buildSvg($item);
        if ($svg === null) {
            return false;
        }

        $item->plate_svg = $svg;

        $prev = Carnumber::$skipPlatePhotoRegen;
        Carnumber::$skipPlatePhotoRegen = true;
        try {
            $item->forceSave();
        } finally {
            Carnumber::$skipPlatePhotoRegen = $prev;
        }

        return true;
    }

    public function mapSiteType(int $typeId): ?string
    {
        return match ($typeId) {
            1 => PlateTypes::CAR,
            2 => PlateTypes::MOTO,
            3 => PlateTypes::TRAILER,
            default => null,
        };
    }

    /**
     * Сборка тела номера: сначала раскладка формы по типу, иначе fallback.
     */
    private function composeNumber(int $typeId, string $series, string $digits, array $props): string
    {
        $fromProps = PlateValidator::bodyFromProps($typeId, $props);
        if ($fromProps !== '') {
            return $fromProps;
        }

        if ($typeId === 1) {
            $letter1 = mb_substr($series, 0, 1, 'UTF-8');
            $letters2 = mb_substr($series, 1, 2, 'UTF-8');
            return $letter1 . $digits . $letters2;
        }

        if ($typeId === 2) {
            $raw = $digits . $series;
            $split = $this->splitLettersDigits($raw);
            if (mb_strlen($split['letters'], 'UTF-8') >= 2 && strlen($split['digits']) >= 4) {
                return substr($split['digits'], 0, 4) . mb_substr($split['letters'], 0, 2, 'UTF-8');
            }
            return $raw;
        }

        $raw = $series . $digits;
        $split = $this->splitLettersDigits($raw);
        if (mb_strlen($split['letters'], 'UTF-8') >= 2 && strlen($split['digits']) >= 4) {
            return mb_substr($split['letters'], 0, 2, 'UTF-8') . substr($split['digits'], 0, 4);
        }

        return $raw;
    }

    /**
     * @return array{letters:string,digits:string}
     */
    private function splitLettersDigits(string $raw): array
    {
        $letters = '';
        $digits = '';
        $len = mb_strlen($raw, 'UTF-8');
        for ($i = 0; $i < $len; $i++) {
            $ch = mb_substr($raw, $i, 1, 'UTF-8');
            if (preg_match('/^\d$/u', $ch)) {
                $digits .= $ch;
            } elseif (preg_match('/^\p{L}$/u', $ch)) {
                $letters .= $ch;
            }
        }
        return ['letters' => $letters, 'digits' => $digits];
    }

    private function joinParts($value, $fallback = ''): string
    {
        if (is_array($value)) {
            ksort($value);
            $parts = [];
            foreach ($value as $part) {
                if ($part === null || $part === '') {
                    continue;
                }
                $parts[] = (string) $part;
            }
            return implode('', $parts);
        }

        if ($value !== null && $value !== '') {
            return (string) $value;
        }

        return (string) $fallback;
    }
}
