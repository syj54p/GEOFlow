<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * 前台七份语言包必须同键、同占位符：少一个键，页面就把 site.locations.title 这种裸键印给客户看；
 * 少一个 :areas 占位符，区域清单会在摘要里被静默丢掉——两种都在真实页面上看不出报错。
 */
class SiteLangParityTest extends TestCase
{
    private const LOCALES = ['en', 'es', 'ja', 'pt_BR', 'ru', 'zh_CN', 'zh_TW'];

    public function test_every_locale_defines_the_same_site_keys(): void
    {
        $reference = array_keys($this->flatten($this->lang('en')));
        sort($reference);

        foreach (self::LOCALES as $locale) {
            $keys = array_keys($this->flatten($this->lang($locale)));
            sort($keys);
            $this->assertSame($reference, $keys, $locale.'/site.php 与 en 的键集合不一致');
            $this->assertNotEmpty(array_intersect($keys, ['locations.title', 'locations.day.monday']), '基准键自身要存在');
        }
    }

    public function test_no_site_string_is_left_untranslated_in_cjk_locales(): void
    {
        $latin = $this->flatten($this->lang('en'));
        $localized = array_merge($this->flatten($this->lang('zh_CN')), $this->flatten($this->lang('zh_TW')));

        foreach ($latin as $key => $value) {
            $value = trim((string) $value);
            if ($value === '' || ! preg_match('/^[A-Za-z]/', $value) || ! preg_match('/[A-Za-z]{3}/', $value)) {
                continue;
            }
            if (in_array($key, $this->keepAsIs(), true)) {
                continue;
            }
            $this->assertNotSame($value, trim((string) ($localized[$key] ?? '')), $key.' 在中文站仍是英文原文');
        }
    }

    public function test_every_locale_keeps_the_placeholders_of_its_english_string(): void
    {
        $reference = [];
        foreach ($this->flatten($this->lang('en')) as $key => $value) {
            $reference[$key] = $this->placeholders((string) $value);
        }

        foreach (self::LOCALES as $locale) {
            foreach ($this->flatten($this->lang($locale)) as $key => $value) {
                $this->assertSame(
                    $reference[$key] ?? [],
                    $this->placeholders((string) $value),
                    $locale.'/'.$key.' 的占位符与 en 不一致，替换值会被静默丢弃'
                );
            }
        }
    }

    /**
     * 品牌名、URL、单位等本就该原样保留的值。
     *
     * @return list<string>
     */
    private function keepAsIs(): array
    {
        return [
            'footer.powered_by_name',
        ];
    }

    /** @return list<string> */
    private function placeholders(string $value): array
    {
        preg_match_all('/(?<![\w:]):([a-z_][a-z0-9_]*)(?![\w-])/i', $value, $matches);
        $found = array_values(array_unique($matches[1] ?? []));
        sort($found);

        return $found;
    }

    /**
     * @return array<string, string>
     */
    private function flatten(array $tree, string $prefix = ''): array
    {
        $out = [];
        foreach ($tree as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value)) {
                $out += $this->flatten($value, $path);

                continue;
            }
            $out[$path] = (string) $value;
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function lang(string $locale): array
    {
        $file = dirname(__DIR__, 2).'/lang/'.$locale.'/site.php';
        $this->assertFileExists($file);
        $loaded = require $file;
        $this->assertIsArray($loaded, $locale.'/site.php 必须返回数组');

        return $loaded;
    }
}
