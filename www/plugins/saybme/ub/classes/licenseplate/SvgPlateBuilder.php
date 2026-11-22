<?php namespace Saybme\Ub\Classes\LicensePlate;

/**
 * Генератор: рамка из SVG-шаблона, символы в <text>/<tspan>, шрифт GOST.
 */
class SvgPlateBuilder
{
    /** Авто: с 0 6 5 м м */
    private const CAR_MAIN_X = [5.0, 12.0, 19.0, 26.0, 33.0, 40.0];
    /** Прицеп: М М 0 0 0 0 */
    private const TRAILER_MAIN_X = [5.0, 12.0, 20.0, 27.0, 34.0, 41.0];

    private const MAIN_Y = 12.1289;
    private const MAIN_SIZE = 10.0;

    /** Регион 2 цифры (авто/прицеп) */
    private const REG2_X = [52.0, 56.0];
    private const REG2_Y = 8.27734;
    private const REG2_SIZE = 6.0;

    /** Регион 3 цифры: 1 2 5 */
    private const REG3_X = [50.0, 54.0, 58.0];
    private const REG3_Y = 8.27734;
    private const REG3_SIZE = 6.0;

    /** Мото: верхний ряд 0000 */
    private const MOTO_TOP_X = [5.0, 12.0, 19.0, 26.0];
    private const MOTO_TOP_Y = 13.1289;
    /** Мото: буквы снизу слева */
    private const MOTO_LET_X = [3.0, 10.0];
    private const MOTO_BOT_Y = 29.1289;
    private const MOTO_SIZE = 10.0;
    /** Мото: регион 2 / 3 цифры снизу справа */
    private const MOTO_REG2_X = [20.5, 27.5];
    private const MOTO_REG3_X = [18.0, 23.5, 29.0];

    /** Латиница → строчная кириллица (авто). */
    private const TO_CYR_LOWER = [
        'A' => 'а', 'B' => 'в', 'E' => 'е', 'K' => 'к',
        'M' => 'м', 'H' => 'н', 'O' => 'о', 'P' => 'р',
        'C' => 'с', 'T' => 'т', 'Y' => 'у', 'X' => 'х',
    ];

    /** Латиница → заглавная кириллица (прицеп, как в шаблоне). */
    private const TO_CYR_UPPER = [
        'A' => 'А', 'B' => 'В', 'E' => 'Е', 'K' => 'К',
        'M' => 'М', 'H' => 'Н', 'O' => 'О', 'P' => 'Р',
        'C' => 'С', 'T' => 'Т', 'Y' => 'У', 'X' => 'Х',
    ];

    private string $carTemplate;
    private string $trailerTemplate;
    private string $motoTemplate;
    private static ?string $fontCss = null;

    public function __construct()
    {
        $carPath = __DIR__ . '/templates/russia_type1.svg';
        $trailerPath = __DIR__ . '/templates/russia_type_trailer.svg';
        $motoPath = __DIR__ . '/templates/russia_type_moto.svg';
        if (!is_file($carPath)) {
            throw new PlateException('Нет шаблона russia_type1.svg');
        }
        if (!is_file($trailerPath)) {
            throw new PlateException('Нет шаблона russia_type_trailer.svg');
        }
        if (!is_file($motoPath)) {
            throw new PlateException('Нет шаблона russia_type_moto.svg');
        }
        $this->carTemplate = (string) file_get_contents($carPath);
        $this->trailerTemplate = (string) file_get_contents($trailerPath);
        $this->motoTemplate = (string) file_get_contents($motoPath);
    }

    /**
     * @param array{type:string,number:string,region:string,chars:list<string>} $parsed
     */
    public function build(array $parsed): string
    {
        return match ($parsed['type']) {
            PlateTypes::CAR => $this->buildFromTemplate(
                $parsed['chars'],
                $this->carTemplate,
                self::CAR_MAIN_X,
                false
            ),
            PlateTypes::TRAILER => $this->buildFromTemplate(
                $parsed['chars'],
                $this->trailerTemplate,
                self::TRAILER_MAIN_X,
                true
            ),
            PlateTypes::MOTO => $this->buildMotoFromTemplate($parsed['chars']),
            default => throw new PlateException('Неизвестный тип.'),
        };
    }

    /**
     * @param list<string> $chars
     * @param list<float> $mainX
     */
    private function buildFromTemplate(array $chars, string $template, array $mainX, bool $upper): string
    {
        $main = array_slice($chars, 0, 6);
        $regs = array_slice($chars, 6);

        $texts = '';
        foreach ($main as $i => $ch) {
            if (!isset($mainX[$i])) {
                break;
            }
            $texts .= $this->textNode($mainX[$i], self::MAIN_Y, self::MAIN_SIZE, $ch, $upper);
        }

        $regX = count($regs) >= 3 ? self::REG3_X : self::REG2_X;
        $regY = count($regs) >= 3 ? self::REG3_Y : self::REG2_Y;
        $regSize = count($regs) >= 3 ? self::REG3_SIZE : self::REG2_SIZE;
        foreach ($regs as $i => $ch) {
            if (!isset($regX[$i])) {
                break;
            }
            $texts .= $this->textNode($regX[$i], $regY, $regSize, $ch, $upper);
        }

        $svg = str_replace('<!-- GLYPHS -->', $texts, $template);

        $svg = preg_replace(
            '/<defs>/',
            '<defs><style type="text/css"><![CDATA[' . $this->fontFaceCss() . ']]></style>',
            $svg,
            1
        );

        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $svg;
    }

    private function textNode(float $x, float $y, float $size, string $ch, bool $upper = false): string
    {
        $ch = $this->displayChar($ch, $upper);
        $safe = htmlspecialchars($ch, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        return sprintf(
            '<text fill="black" style="white-space: pre" xml:space="preserve" font-family="GOST" font-size="%s" letter-spacing="0em">'
            . '<tspan x="%s" y="%s">%s</tspan></text>' . "\n",
            $this->f($size),
            $this->f($x),
            $this->f($y),
            $safe
        );
    }

    /** Цифры как есть, буквы — кириллица (регистр по шаблону). */
    private function displayChar(string $ch, bool $upper = false): string
    {
        $ch = strtoupper($ch);
        $map = $upper ? self::TO_CYR_UPPER : self::TO_CYR_LOWER;
        if (isset($map[$ch])) {
            return $map[$ch];
        }
        return $ch;
    }

    /** @param list<string> $chars 4 цифры + 2 буквы + регион */
    private function buildMotoFromTemplate(array $chars): string
    {
        $top = array_slice($chars, 0, 4);
        $letters = array_slice($chars, 4, 2);
        $regs = array_slice($chars, 6);

        $texts = '';
        foreach ($top as $i => $ch) {
            if (!isset(self::MOTO_TOP_X[$i])) {
                break;
            }
            $texts .= $this->textNode(self::MOTO_TOP_X[$i], self::MOTO_TOP_Y, self::MOTO_SIZE, $ch, false);
        }
        foreach ($letters as $i => $ch) {
            if (!isset(self::MOTO_LET_X[$i])) {
                break;
            }
            $texts .= $this->textNode(self::MOTO_LET_X[$i], self::MOTO_BOT_Y, self::MOTO_SIZE, $ch, false);
        }

        $regX = count($regs) >= 3 ? self::MOTO_REG3_X : self::MOTO_REG2_X;
        foreach ($regs as $i => $ch) {
            if (!isset($regX[$i])) {
                break;
            }
            $texts .= $this->textNode($regX[$i], self::MOTO_BOT_Y, self::MOTO_SIZE, $ch, false);
        }

        $svg = str_replace('<!-- GLYPHS -->', $texts, $this->motoTemplate);
        $svg = preg_replace(
            '/<defs>/',
            '<defs><style type="text/css"><![CDATA[' . $this->fontFaceCss() . ']]></style>',
            $svg,
            1
        );

        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $svg;
    }

    private function fontFaceCss(): string
    {
        if (self::$fontCss !== null) {
            return self::$fontCss;
        }
        $path = __DIR__ . '/fonts/GOST-R-50577-93.ttf';
        if (!is_file($path)) {
            throw new PlateException('Нет fonts/GOST-R-50577-93.ttf');
        }
        $b64 = base64_encode((string) file_get_contents($path));
        self::$fontCss = "@font-face{font-family:'GOST';"
            . "src:url('data:font/truetype;charset=utf-8;base64,{$b64}') format('truetype');"
            . 'font-weight:normal;font-style:normal;}';
        return self::$fontCss;
    }

    private function f(float $n): string
    {
        return rtrim(rtrim(sprintf('%.4f', $n), '0'), '.') ?: '0';
    }
}
