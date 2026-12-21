<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Offset filing uses a Time From / Time To window.
 * Selectable times run from 08:00 AM through 10:00 PM.
 * The gap between those times is the Hours to Deduct from overtime balance.
 */
final class OffsetLeaveTimeRange
{
    public const WINDOW_START = '08:00';

    public const WINDOW_END = '22:00';

    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $value, $m) !== 1) {
            return null;
        }

        $hour = (int) $m[1];
        $minute = (int) $m[2];
        if ($hour > 23 || $minute > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $hour, $minute);
    }

    public static function minutesOfDay(string $hhmm): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $hhmm));

        return ($hour * 60) + $minute;
    }

    public static function isInsideWindow(string $hhmm): bool
    {
        $minutes = self::minutesOfDay($hhmm);

        return $minutes >= self::minutesOfDay(self::WINDOW_START)
            && $minutes <= self::minutesOfDay(self::WINDOW_END);
    }

    /**
     * @return array{from: string, to: string, minutes: int, hours: string}|array{error: string, field: string}
     */
    public static function resolve(?string $from, ?string $to): array
    {
        $fromNorm = self::normalize($from);
        $toNorm = self::normalize($to);

        if ($fromNorm === null) {
            return ['error' => 'Please choose a Time From for this offset.', 'field' => 'offset_time_from'];
        }
        if ($toNorm === null) {
            return ['error' => 'Please choose a Time To for this offset.', 'field' => 'offset_time_to'];
        }
        if (! self::isInsideWindow($fromNorm) || ! self::isInsideWindow($toNorm)) {
            return [
                'error' => 'Offset time must be between 8:00 AM and 10:00 PM.',
                'field' => ! self::isInsideWindow($fromNorm) ? 'offset_time_from' : 'offset_time_to',
            ];
        }

        $minutes = self::minutesOfDay($toNorm) - self::minutesOfDay($fromNorm);
        if ($minutes <= 0) {
            return ['error' => 'Time To must be later than Time From.', 'field' => 'offset_time_to'];
        }

        return [
            'from' => $fromNorm,
            'to' => $toNorm,
            'minutes' => $minutes,
            'hours' => sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60),
        ];
    }

    public static function displayLabel(string $hhmm): string
    {
        return Carbon::createFromFormat('H:i', $hhmm)->format('g:i A');
    }

    /**
     * @return array{from: ?string, to: ?string}
     */
    public static function parseFromReason(?string $reason): array
    {
        $raw = (string) $reason;
        $from = null;
        $to = null;

        if (preg_match('/Time From:\s*([0-9]{1,2}:[0-9]{2}(?:\s*[AaPp][Mm])?)/', $raw, $m) === 1) {
            $from = self::normalizeDisplay($m[1]);
        }
        if (preg_match('/Time To:\s*([0-9]{1,2}:[0-9]{2}(?:\s*[AaPp][Mm])?)/', $raw, $m) === 1) {
            $to = self::normalizeDisplay($m[1]);
        }

        return ['from' => $from, 'to' => $to];
    }

    public static function detailLines(string $from, string $to, string $hours): string
    {
        return 'Time From: '.self::displayLabel($from)."\n"
            .'Time To: '.self::displayLabel($to)."\n"
            .'Hours to Deduct: '.$hours."\n";
    }

    private static function normalizeDisplay(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{1,2}):(\d{2})\s*([AaPp][Mm])$/', $value, $m) === 1) {
            $hour = (int) $m[1];
            $minute = (int) $m[2];
            $ampm = strtoupper($m[3]);
            if ($hour < 1 || $hour > 12 || $minute > 59) {
                return null;
            }
            if ($ampm === 'AM') {
                $hour = $hour === 12 ? 0 : $hour;
            } else {
                $hour = $hour === 12 ? 12 : $hour + 12;
            }

            return sprintf('%02d:%02d', $hour, $minute);
        }

        return self::normalize($value);
    }
}
