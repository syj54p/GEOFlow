<?php

declare(strict_types=1);

namespace App\Support\LocalEntity;

/**
 * 线下实体字段的规范化与合法性判定：输入宽松、输出严格，非法值一律返回 null 交由契约收集错误。
 */
final class LocalEntityValues
{
    public const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    /** @param list<string> $week */
    public static function weekOrder(array $week): array
    {
        $index = array_flip(self::DAYS);
        $clean = [];
        foreach ($week as $day) {
            $day = strtolower(trim((string) $day));
            if (isset($index[$day]) && ! in_array($day, $clean, true)) {
                $clean[] = $day;
            }
        }
        usort($clean, static fn (string $a, string $b): int => $index[$a] <=> $index[$b]);

        return $clean;
    }

    /**
     * 电话：只保留数字与前导 +，允许 7-15 位；拒绝字母与占位串（如 1111111、待补充）。
     */
    public static function phone(mixed $raw): ?string
    {
        $text = trim((string) $raw);
        if ($text === '' || mb_strlen($text) > 40) {
            return null;
        }
        $digits = preg_replace('/[^\d+]/u', '', $text) ?? '';
        $plus = str_starts_with($digits, '+') ? '+' : '';
        $numeric = ltrim($digits, '+');
        if (! preg_match('/\A\d{7,15}\z/', $numeric)) {
            return null;
        }
        if (preg_match('/\A(\d)\1{6,}\z/', $numeric)) {
            return null;
        }

        return $plus.$numeric;
    }

    /**
     * @param  list<mixed>  $raw
     * @return list<string>
     */
    public static function phones(array $raw): array
    {
        $out = [];
        foreach ($raw as $item) {
            $phone = self::phone($item);
            if ($phone !== null && ! in_array($phone, $out, true)) {
                $out[] = $phone;
            }
        }

        return $out;
    }

    public static function email(mixed $raw): ?string
    {
        $text = strtolower(trim((string) $raw));

        return $text !== '' && filter_var($text, FILTER_VALIDATE_EMAIL) !== false && mb_strlen($text) <= 190 ? $text : null;
    }

    public static function url(mixed $raw): ?string
    {
        $text = trim((string) $raw);
        if ($text === '' || mb_strlen($text) > 500 || filter_var($text, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $scheme = strtolower((string) parse_url($text, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $text : null;
    }

    /**
     * @param  list<mixed>  $raw
     * @return list<string>
     */
    public static function urls(array $raw): array
    {
        $out = [];
        foreach ($raw as $item) {
            $url = self::url($item);
            if ($url !== null && ! in_array($url, $out, true)) {
                $out[] = $url;
            }
        }

        return $out;
    }

    public static function text(mixed $raw, int $max = 500): ?string
    {
        $text = preg_replace('/\s+/u', ' ', trim((string) $raw)) ?? '';

        return $text !== '' && mb_strlen($text) <= $max ? $text : null;
    }

    public static function paragraph(mixed $raw, int $max = 2000): ?string
    {
        $text = trim((string) $raw);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? '';
        $text = preg_replace('/(\R){3,}/u', "\n\n", $text) ?? '';
        $text = trim($text);

        return $text !== '' && mb_strlen($text) <= $max ? $text : null;
    }

    /**
     * @param  list<mixed>  $raw
     * @return list<string>
     */
    public static function textList(array $raw, int $max = 255, int $limit = 50): array
    {
        $out = [];
        foreach ($raw as $item) {
            $text = self::text($item, $max);
            if ($text !== null && mb_strtolower($text, 'UTF-8') !== '' && ! in_array($text, $out, true)) {
                $out[] = $text;
            }
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * 日期支持 YYYY / YYYY-MM / YYYY-MM-DD（成立年份常只到年或月）。
     */
    public static function date(mixed $raw): ?string
    {
        $text = trim((string) $raw);
        if (preg_match('/\A(\d{4})-(0?[1-9]|1[0-2])-(0?[1-9]|[12]\d|3[01])\z/', $text)) {
            $parts = explode('-', $text);

            return checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])
                ? sprintf('%04d-%02d-%02d', (int) $parts[0], (int) $parts[1], (int) $parts[2])
                : null;
        }
        if (preg_match('/\A(\d{4})-(0?[1-9]|1[0-2])\z/', $text, $m)) {
            return sprintf('%04d-%02d', (int) $m[1], (int) $m[2]);
        }
        if (preg_match('/\A\d{4}\z/', $text) && (int) $text >= 1800 && (int) $text <= self::currentYear() + 1) {
            return $text;
        }

        return null;
    }

    /** 时间只接受 24 小时制 HH:MM，关门允许 24:00。 */
    public static function time(mixed $raw): ?string
    {
        $text = trim((string) $raw);
        if (preg_match('/\A(0?\d|1\d|2[0-4]):([0-5]\d)\z/', $text, $m)) {
            return sprintf('%02d:%s', (int) $m[1], $m[2]);
        }

        return null;
    }

    public static function latitude(mixed $raw): ?string
    {
        return self::coordinate($raw, 90.0);
    }

    public static function longitude(mixed $raw): ?string
    {
        return self::coordinate($raw, 180.0);
    }

    private static function coordinate(mixed $raw, float $bound): ?string
    {
        $text = str_replace(['°', '`', ' `'], '', trim((string) $raw));
        if ($text === '' || ! is_numeric($text)) {
            return null;
        }
        $value = (float) $text;
        if (abs($value) > $bound) {
            return null;
        }
        $rounded = round($value, 7);
        if (abs($rounded) < 0.000001) {
            return null;
        }

        return rtrim(rtrim(sprintf('%.7F', $rounded), '0'), '.');
    }

    public static function integer(mixed $raw, ?int $min = null, ?int $max = null): ?int
    {
        $text = trim((string) $raw);
        if ($text === '' || ! preg_match('/\A-?\d{1,9}\z/', $text)) {
            return null;
        }
        $value = (int) $text;
        if ($min !== null && $value < $min) {
            return null;
        }
        if ($max !== null && $value > $max) {
            return null;
        }

        return $value;
    }

    /**
     * 营业时间规格：每条 = 星期集合 + 起止；跨零点必须拆成两条（schema.org 的 OpeningHoursSpecification 不支持）。
     *
     * @param  list<mixed>  $raw
     * @return array{spec: list<array{days: list<string>, opens: string, closes: string}>, errors: list<string>}
     */
    public static function openingHours(array $raw, int $limit = 14): array
    {
        $spec = [];
        $errors = [];
        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                $errors[] = 'local_entity_hours_entry_invalid';

                continue;
            }
            $days = self::weekOrder(array_map('strval', (array) ($entry['days'] ?? [])));
            if ($days === []) {
                $errors[] = 'local_entity_hours_days_missing';

                continue;
            }
            $opens = self::time($entry['opens'] ?? '');
            $closes = self::time($entry['closes'] ?? '');
            if ($opens === null || $closes === null) {
                $errors[] = 'local_entity_hours_time_invalid';

                continue;
            }
            if ($opens === $closes) {
                $errors[] = 'local_entity_hours_zero_span';

                continue;
            }
            if ($closes < $opens) {
                $errors[] = 'local_entity_hours_overnight';

                continue;
            }
            $slot = ['days' => $days, 'opens' => $opens, 'closes' => $closes];
            $signature = $slot['opens'].'|'.$slot['closes'].'|'.implode(',', $slot['days']);
            $seen = false;
            foreach ($spec as $existing) {
                if ($existing['opens'].'|'.$existing['closes'].'|'.implode(',', $existing['days']) === $signature) {
                    $seen = true;

                    break;
                }
            }
            if (! $seen) {
                $spec[] = $slot;
            }
            if (count($spec) > $limit) {
                $errors[] = 'local_entity_hours_too_many';
                $spec = array_slice($spec, 0, $limit);

                break;
            }
        }

        return ['spec' => $spec, 'errors' => array_values(array_unique($errors))];
    }

    /** 闭集选项白名单，保持输入顺序并去重。 */
    public static function whiteList(array $raw, array $allowed, int $limit = 20): array
    {
        $lookup = [];
        foreach ($allowed as $option) {
            $lookup[strtolower(trim((string) $option))] = (string) $option;
        }
        $out = [];
        foreach ($raw as $item) {
            $value = strtolower(trim((string) $item));
            if (isset($lookup[$value]) && ! in_array($lookup[$value], $out, true)) {
                $out[] = $lookup[$value];
            }
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * 站点内唯一 slug：中文名无转写能力时返回 null，由调用方回退到稳定标识。
     */
    public static function slug(mixed $raw, string $fallback = ''): ?string
    {
        $text = strtolower(trim((string) $raw));
        $text = preg_replace('/[\s_]+/u', '-', $text) ?? '';
        $text = preg_replace('/[^a-z0-9-]/u', '', $text) ?? '';
        $text = trim(preg_replace('/-{2,}/u', '-', $text) ?? '', '-');
        if ($text === '') {
            $text = strtolower(trim($fallback));
        }
        if ($text !== '' && ! preg_match('/\A[a-z0-9][a-z0-9-]{1,78}[a-z0-9]\z|\A[a-z0-9]{2}\z/', $text)) {
            return null;
        }

        return $text !== '' ? $text : null;
    }

    private static function currentYear(): int
    {
        return (int) date('Y');
    }
}
