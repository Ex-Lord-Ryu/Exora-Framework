<?php

declare(strict_types=1);

namespace Exora\Core\Support;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * A date that reads in Indonesian or English, following the application's
 * language. It never changes; every step returns a new one.
 *
 *   now()->translate('l, j F Y')          Kamis, 24 Desember 2026
 *   Date::parse($order->created_at)->ago()   3 hari yang lalu
 */
class Date extends DateTimeImmutable
{
    private const MONTHS = [
        'id' => ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'],
        'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    ];

    private const DAYS = [
        'id' => ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'],
        'en' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
    ];

    public static function now(): self
    {
        return new self();
    }

    public static function today(): self
    {
        return new self('today');
    }

    /**
     * Text such as "2026-12-24 08:00", a timestamp, or another date.
     */
    public static function parse(string|int|DateTimeInterface $value): self
    {
        if ($value instanceof DateTimeInterface) {
            return new self($value->format('Y-m-d H:i:s.u'), $value->getTimezone());
        }

        return is_int($value)
            ? (new self('@' . $value))->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            : new self($value);
    }

    public function addDays(int $days): self
    {
        return $this->modify(sprintf('%+d days', $days));
    }

    /**
     * The same day of a later month, or its last day: a month after
     * 31 January is 28 February, not 3 March.
     */
    public function addMonths(int $months): self
    {
        $first = $this->modify('first day of this month')->modify(sprintf('%+d months', $months));

        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), min((int) $this->format('j'), (int) $first->format('t')));
    }

    public function startOfDay(): self
    {
        return $this->setTime(0, 0);
    }

    public function endOfDay(): self
    {
        return $this->setTime(23, 59, 59, 999999);
    }

    public function startOfMonth(): self
    {
        return $this->modify('first day of this month')->startOfDay();
    }

    public function endOfMonth(): self
    {
        return $this->modify('last day of this month')->endOfDay();
    }

    /**
     * As format(), with the day and month names (l D F M) translated.
     */
    public function translate(string $format = 'j F Y'): string
    {
        $language = Locale::current() === 'id' ? 'id' : 'en';
        $day = self::DAYS[$language][(int) $this->format('N') - 1];
        $month = self::MONTHS[$language][(int) $this->format('n') - 1];
        $result = '';

        for ($i = 0, $length = strlen($format); $i < $length; $i++) {
            $letter = $format[$i];

            if ($letter === '\\') {
                $result .= $format[++$i] ?? '';

                continue;
            }

            $result .= match ($letter) {
                'l' => $day,
                'D' => substr($day, 0, 3),
                'F' => $month,
                'M' => substr($month, 0, 3),
                default => ctype_alpha($letter) ? $this->format($letter) : $letter,
            };
        }

        return $result;
    }

    /**
     * How long ago, or how far ahead: "2 jam yang lalu", "in 3 days".
     */
    public function ago(?DateTimeInterface $from = null): string
    {
        $from ??= new self();
        $seconds = $from->getTimestamp() - $this->getTimestamp();
        $past = $seconds >= 0;
        $gap = $from->diff($this);
        [$count, $id, $en] = match (true) {
            $gap->y > 0 => [$gap->y, 'tahun', 'year'],
            $gap->m > 0 => [$gap->m, 'bulan', 'month'],
            $gap->d > 0 => [$gap->d, 'hari', 'day'],
            $gap->h > 0 => [$gap->h, 'jam', 'hour'],
            $gap->i > 0 => [$gap->i, 'menit', 'minute'],
            default => [0, '', ''],
        };

        if ($count === 0) {
            return Locale::choose('baru saja', 'just now');
        }

        $english = $count . ' ' . $en . ($count === 1 ? '' : 's');

        return Locale::choose(
            "{$count} {$id} " . ($past ? 'yang lalu' : 'lagi'),
            $past ? "{$english} ago" : "in {$english}",
        );
    }
}
