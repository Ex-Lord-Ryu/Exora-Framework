<?php

declare(strict_types=1);

namespace Exora\Core\Support;

use Exora\Core\Application;
use Exora\Core\Env\Dotenv;

/**
 * The currencies of the world (ISO 4217): their sign and how many decimals
 * they are written with. For showing amounts only; nothing is converted.
 */
class Currency
{
    /** "code sign decimals"; the sign is the code itself where none is common. */
    private const LIST = <<<'TXT'
AED AED 2|AFN ؋ 2|ALL L 2|AMD ֏ 2|ANG NAƒ 2|AOA Kz 2|ARS AR$ 2|AUD A$ 2|AWG Afl 2|AZN ₼ 2|
BAM KM 2|BBD Bds$ 2|BDT ৳ 2|BGN лв 2|BHD BD 3|BIF FBu 0|BMD BD$ 2|BND B$ 2|BOB Bs 2|BRL R$ 2|BSD B$ 2|BTN Nu 2|BWP P 2|BYN Br 2|BZD BZ$ 2|
CAD C$ 2|CDF FC 2|CHF CHF 2|CLF UF 4|CLP CLP$ 0|CNY CN¥ 2|COP COL$ 2|CRC ₡ 2|CUP CUP$ 2|CVE Esc 2|CZK Kč 2|
DJF Fdj 0|DKK kr 2|DOP RD$ 2|DZD DA 2|
EGP E£ 2|ERN Nfk 2|ETB Br 2|EUR € 2|
FJD FJ$ 2|FKP FK£ 2|
GBP £ 2|GEL ₾ 2|GHS GH₵ 2|GIP £ 2|GMD D 2|GNF FG 0|GTQ Q 2|GYD G$ 2|
HKD HK$ 2|HNL L 2|HTG G 2|HUF Ft 2|
IDR Rp 0|ILS ₪ 2|INR ₹ 2|IQD IQD 3|IRR IRR 2|ISK kr 0|
JMD J$ 2|JOD JD 3|JPY ¥ 0|
KES KSh 2|KGS som 2|KHR ៛ 2|KMF CF 0|KPW ₩ 2|KRW ₩ 0|KWD KD 3|KYD CI$ 2|KZT ₸ 2|
LAK ₭ 2|LBP LBP 2|LKR Rs 2|LRD L$ 2|LSL L 2|LYD LD 3|
MAD DH 2|MDL L 2|MGA Ar 2|MKD den 2|MMK K 2|MNT ₮ 2|MOP MOP$ 2|MRU UM 2|MUR Rs 2|MVR Rf 2|MWK MK 2|MXN MX$ 2|MYR RM 2|MZN MT 2|
NAD N$ 2|NGN ₦ 2|NIO C$ 2|NOK kr 2|NPR Rs 2|NZD NZ$ 2|
OMR OMR 3|
PAB B/. 2|PEN S/ 2|PGK K 2|PHP ₱ 2|PKR Rs 2|PLN zł 2|PYG ₲ 0|
QAR QR 2|
RON lei 2|RSD RSD 2|RUB ₽ 2|RWF FRw 0|
SAR SR 2|SBD SI$ 2|SCR SR 2|SDG SDG 2|SEK kr 2|SGD S$ 2|SHP £ 2|SLE Le 2|SOS Sh 2|SRD Sr$ 2|SSP SSP 2|STN Db 2|SVC ₡ 2|SYP SYP 2|SZL E 2|
THB ฿ 2|TJS SM 2|TMT m 2|TND DT 3|TOP T$ 2|TRY ₺ 2|TTD TT$ 2|TWD NT$ 2|TZS TSh 2|
UAH ₴ 2|UGX USh 0|USD $ 2|UYU $U 2|UYW UP 4|UZS soʼm 2|
VED Bs.D 2|VES Bs.S 2|VND ₫ 0|VUV VT 0|
WST WS$ 2|
XAF FCFA 0|XCD EC$ 2|XCG Cg 2|XOF CFA 0|XPF CFPF 0|
YER YER 2|
ZAR R 2|ZMW ZK 2|ZWG ZiG 2
TXT;

    /** @var array<string, array{0: string, 1: int}>|null */
    private static ?array $table = null;

    /**
     * @return array<string, array{0: string, 1: int}> code => [sign, decimals]
     */
    public static function all(): array
    {
        if (self::$table === null) {
            self::$table = [];

            foreach (explode('|', str_replace(["\r", "\n"], '', self::LIST)) as $entry) {
                [$code, $sign, $decimals] = explode(' ', $entry);
                self::$table[$code] = [$sign, (int) $decimals];
            }
        }

        return self::$table;
    }

    /**
     * The currency of the application: "app.currency" or APP_CURRENCY, else
     * IDR for an Indonesian application and USD for any other.
     */
    public static function current(): string
    {
        $app = Application::getInstance();
        $code = $app?->config('app.currency') ?: Dotenv::get('APP_CURRENCY');

        if (is_string($code) && $code !== '') {
            return strtoupper($code);
        }

        // The language of the application, not the one a visitor picked.
        return str_starts_with(strtolower((string) ($app?->config('app.locale') ?: 'id')), 'id') ? 'IDR' : 'USD';
    }

    /**
     * A code that is not in the list is its own sign.
     */
    public static function symbol(?string $code = null): string
    {
        $code = strtoupper($code ?? self::current());

        return self::all()[$code][0] ?? $code;
    }

    public static function decimals(?string $code = null): int
    {
        return self::all()[strtoupper($code ?? self::current())][1] ?? 2;
    }

    /**
     * The value of a number input: "27500000.0000" becomes "27500000".
     */
    public static function plain(mixed $value, ?string $code = null): string
    {
        if (!is_numeric($value)) {
            return is_scalar($value) ? (string) $value : '';
        }

        $trimmed = str_contains((string) $value, '.') ? rtrim(rtrim((string) $value, '0'), '.') : (string) $value;
        $given = str_contains($trimmed, '.') ? strlen($trimmed) - (int) strpos($trimmed, '.') - 1 : 0;

        // Never fewer decimals than were stored.
        return $given === 0 ? $trimmed : number_format((float) $value, max($given, self::decimals($code)), '.', '');
    }
}
