<?php namespace Saybme\Ub\Classes\LicensePlate;

/**
 * Нормализация и проверка номера. Возвращает только безопасные символы A-Z/0-9.
 */
class PlateValidator
{
    public const CYR_TO_LATIN = [
        'А' => 'A', 'В' => 'B', 'Е' => 'E', 'К' => 'K',
        'М' => 'M', 'Н' => 'H', 'О' => 'O', 'Р' => 'P',
        'С' => 'C', 'Т' => 'T', 'У' => 'Y', 'Х' => 'X',
        'а' => 'A', 'в' => 'B', 'е' => 'E', 'к' => 'K',
        'м' => 'M', 'н' => 'H', 'о' => 'O', 'р' => 'P',
        'с' => 'C', 'т' => 'T', 'у' => 'Y', 'х' => 'X',
    ];

    public const ALLOWED = 'ABEKMHOPCTYX';

    public static function siteTypeToKey(int $typeId): ?string
    {
        return match ($typeId) {
            1 => PlateTypes::CAR,
            2 => PlateTypes::MOTO,
            3 => PlateTypes::TRAILER,
            default => null,
        };
    }

    public static function formatHint(int $typeId): string
    {
        return match ($typeId) {
            1 => 'буква + 3 цифры + 2 буквы и регион (А123ВС 125)',
            2 => '4 цифры + 2 буквы и регион (1234АВ 25)',
            3 => '2 буквы + 4 цифры и регион (АВ1234 125)',
            default => 'укажите корректный тип номера',
        };
    }

    /**
     * Тело номера строго по раскладке полей формы для типа.
     *
     * @param array<string,mixed> $props
     */
    public static function bodyFromProps(int $typeId, array $props): string
    {
        $s = is_array($props['series'] ?? null) ? $props['series'] : [];
        $n = is_array($props['number'] ?? null) ? $props['number'] : [];

        $part = static function ($arr, $key): string {
            if (!is_array($arr) || !array_key_exists($key, $arr)) {
                return '';
            }
            return trim((string) $arr[$key]);
        };

        return match ($typeId) {
            1 => $part($s, 0) . $part($n, 0) . $part($n, 1) . $part($n, 2) . $part($s, 1) . $part($s, 2),
            2 => $part($n, 0) . $part($n, 1) . $part($n, 2) . $part($n, 4) . $part($s, 0) . $part($s, 1),
            3 => $part($s, 0) . $part($s, 1) . $part($n, 0) . $part($n, 1) . $part($n, 2) . $part($n, 3),
            default => '',
        };
    }

    /**
     * Валидация номера по типу сайта (1 авто / 2 мото / 3 прицеп).
     *
     * @throws PlateException
     * @return array{type:string,number:string,region:string,chars:list<string>}
     */
    public function parseSiteType(int $typeId, string $number, string $region): array
    {
        $key = self::siteTypeToKey($typeId);
        if ($key === null) {
            throw new PlateException('Неизвестный тип госномера.');
        }
        return $this->parse($key, $number, $region);
    }

    /**
     * @return array{type:string,number:string,region:string,chars:list<string>}
     */
    public function parse(string $type, string $number, string $region): array
    {
        $type = strtolower(trim($type));
        if (!in_array($type, PlateTypes::all(), true)) {
            throw new PlateException('Неизвестный тип: «' . $this->safe($type) . '». Допустимо: car, trailer, moto.');
        }

        $number = $this->normalizeBody($number);
        $region = $this->normalizeRegion($region);

        $ok = match ($type) {
            PlateTypes::CAR => (bool) preg_match('/^[A-Z]\d{3}[A-Z]{2}$/', $number),
            PlateTypes::TRAILER => (bool) preg_match('/^[A-Z]{2}\d{4}$/', $number),
            PlateTypes::MOTO => (bool) preg_match('/^\d{4}[A-Z]{2}$/', $number),
            default => false,
        };

        if (!$ok) {
            $hint = match ($type) {
                PlateTypes::CAR => 'буква + 3 цифры + 2 буквы (А123ВС)',
                PlateTypes::TRAILER => '2 буквы + 4 цифры (АВ1234)',
                PlateTypes::MOTO => '4 цифры + 2 буквы (1234АВ)',
            };
            throw new PlateException('Неверный формат номера. Ожидается: ' . $hint . '.');
        }

        $chars = preg_split('//u', $number . $region, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return [
            'type' => $type,
            'number' => $number,
            'region' => $region,
            'chars' => $chars,
        ];
    }

    public function normalizeBody(string $raw): string
    {
        $raw = preg_replace('/\s+/u', '', $raw) ?? '';
        $out = '';
        $len = mb_strlen($raw, 'UTF-8');
        for ($i = 0; $i < $len; $i++) {
            $ch = mb_substr($raw, $i, 1, 'UTF-8');
            if (isset(self::CYR_TO_LATIN[$ch])) {
                $out .= self::CYR_TO_LATIN[$ch];
                continue;
            }
            if (preg_match('/^\d$/', $ch)) {
                $out .= $ch;
                continue;
            }
            if (preg_match('/^[A-Za-z]$/', $ch)) {
                $up = strtoupper($ch);
                if (!str_contains(self::ALLOWED, $up)) {
                    throw new PlateException(
                        'Недопустимый символ. Разрешены: А В Е К М Н О Р С Т У Х и цифры.'
                    );
                }
                $out .= $up;
                continue;
            }
            throw new PlateException(
                'Недопустимый символ. Разрешены: А В Е К М Н О Р С Т У Х и цифры.'
            );
        }
        return $out;
    }

    public function normalizeRegion(string $region): string
    {
        $digits = preg_replace('/\D+/', '', $region) ?? '';
        if ($digits === '' || strlen($digits) > 3) {
            throw new PlateException('Код региона: 2 или 3 цифры.');
        }
        if (strlen($digits) === 1) {
            $digits = '0' . $digits;
        }
        return $digits;
    }

    private function safe(string $s): string
    {
        return htmlspecialchars(mb_substr($s, 0, 32, 'UTF-8'), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
