<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\LocalEntity\LocalEntityValues;
use PHPUnit\Framework\TestCase;

class LocalEntityValuesTest extends TestCase
{
    public function test_phone_keeps_digits_and_leading_plus_but_rejects_placeholders(): void
    {
        $this->assertSame('01088886666', LocalEntityValues::phone('010-8888 6666'));
        $this->assertSame('+864008801234', LocalEntityValues::phone('+86 400-880-1234'));
        $this->assertNull(LocalEntityValues::phone('1111111'), '重复数字属于占位串');
        $this->assertNull(LocalEntityValues::phone('待补充'));
        $this->assertNull(LocalEntityValues::phone('123456'), '不足 7 位不是电话');
        $this->assertNull(LocalEntityValues::phone(''));
    }

    public function test_phones_deduplicate_after_normalization_and_keep_order(): void
    {
        $this->assertSame(
            ['01088886666', '13800138000'],
            LocalEntityValues::phones(['010-8888-6666', '138 0013 8000', '010 8888 6666', 'bad'])
        );
    }

    public function test_week_order_sorts_by_monday_first_and_drops_unknown_days(): void
    {
        $this->assertSame(
            ['monday', 'saturday', 'sunday'],
            LocalEntityValues::weekOrder(['Sunday', ' monday ', 'saturday', 'funday', 'monday'])
        );
    }

    public function test_time_accepts_unpadded_hours_but_needs_two_digit_minutes(): void
    {
        $this->assertSame('09:05', LocalEntityValues::time('9:05'));
        $this->assertSame('24:00', LocalEntityValues::time('24:00'));
        $this->assertNull(LocalEntityValues::time('9:5'), '分钟必须两位，避免 9:5 被读成 9:50');
        $this->assertNull(LocalEntityValues::time('25:00'));
        $this->assertNull(LocalEntityValues::time('9:60'));
        $this->assertNull(LocalEntityValues::time('0960'));
    }

    public function test_date_accepts_year_and_month_precision_but_rejects_impossible_days(): void
    {
        $this->assertSame('2020', LocalEntityValues::date('2020'));
        $this->assertSame('2020-01-05', LocalEntityValues::date('2020-1-5'));
        $this->assertSame('2020-11', LocalEntityValues::date('2020-11'));
        $this->assertNull(LocalEntityValues::date('2020-02-30'));
        $this->assertNull(LocalEntityValues::date('1700'));
        $this->assertNull(LocalEntityValues::date((string) ((int) date('Y') + 2)), '未来两年以上不可能是成立年份');
    }

    public function test_coordinates_are_bounded_and_near_zero_values_are_dropped(): void
    {
        $this->assertSame('39.90469', (string) LocalEntityValues::latitude('39.90469'));
        $this->assertSame('39.9', LocalEntityValues::latitude('39.9°'), '度数符号应被剥离');
        $this->assertNull(LocalEntityValues::latitude('91'));
        $this->assertNull(LocalEntityValues::longitude('181'));
        $this->assertNull(LocalEntityValues::latitude('0'), '0,0 属于未填写而非赤道');
        $this->assertNull(LocalEntityValues::latitude('0.0000001'));
    }

    public function test_integer_respects_bounds_and_rejects_non_numeric_text(): void
    {
        $this->assertSame(120, LocalEntityValues::integer('120', 1, 1000000));
        $this->assertNull(LocalEntityValues::integer('0', 1));
        $this->assertNull(LocalEntityValues::integer('1200', 1, 999));
        $this->assertNull(LocalEntityValues::integer('1.5'));
        $this->assertNull(LocalEntityValues::integer('约 200'));
    }

    public function test_opening_hours_rejects_overnight_zero_span_and_missing_days(): void
    {
        $overnight = LocalEntityValues::openingHours([['days' => ['friday'], 'opens' => '20:00', 'closes' => '02:00']]);
        $this->assertSame(['local_entity_hours_overnight'], $overnight['errors']);
        $this->assertSame([], $overnight['spec']);

        $zeroSpan = LocalEntityValues::openingHours([['days' => ['monday'], 'opens' => '09:00', 'closes' => '09:00']]);
        $this->assertSame(['local_entity_hours_zero_span'], $zeroSpan['errors']);

        $noDays = LocalEntityValues::openingHours([['days' => [], 'opens' => '09:00', 'closes' => '18:00']]);
        $this->assertSame(['local_entity_hours_days_missing'], $noDays['errors']);

        $badTime = LocalEntityValues::openingHours([['days' => ['monday'], 'opens' => '9am', 'closes' => '18:00']]);
        $this->assertSame(['local_entity_hours_time_invalid'], $badTime['errors']);

        $badEntry = LocalEntityValues::openingHours(['not-an-array']);
        $this->assertSame(['local_entity_hours_entry_invalid'], $badEntry['errors']);
    }

    public function test_opening_hours_deduplicates_identical_slots_and_caps_the_list(): void
    {
        $result = LocalEntityValues::openingHours([
            ['days' => ['monday', 'tuesday'], 'opens' => '09:00', 'closes' => '18:00'],
            ['days' => ['tuesday', 'monday'], 'opens' => '09:00', 'closes' => '18:00'],
        ]);
        $this->assertSame([], $result['errors']);
        $this->assertCount(1, $result['spec']);
        $this->assertSame(['monday', 'tuesday'], $result['spec'][0]['days']);

        $rows = [];
        for ($i = 0; $i < 6; $i++) {
            $rows[] = ['days' => [LocalEntityValues::DAYS[$i % 7]], 'opens' => '0'.($i + 1).':00', 'closes' => '23:00'];
        }
        $capped = LocalEntityValues::openingHours($rows, 3);
        $this->assertContains('local_entity_hours_too_many', $capped['errors']);
        $this->assertCount(3, $capped['spec']);
    }

    public function test_slug_normalizes_ascii_and_refuses_untransliterable_names(): void
    {
        $this->assertSame('chaoyang-store', LocalEntityValues::slug('Chaoyang  Store'));
        $this->assertSame('store-01', LocalEntityValues::slug('store__01'));
        $this->assertNull(LocalEntityValues::slug('朝阳门店'), '中文名无转写能力时应回退给调用方');
        $this->assertSame('fallback-01', LocalEntityValues::slug('朝阳门店', 'fallback-01'));
        $this->assertNull(LocalEntityValues::slug('a'), '单字符 slug 过短');
    }

    public function test_text_collapses_whitespace_while_paragraph_keeps_line_breaks(): void
    {
        $this->assertSame('两家店 相距 3 公里', LocalEntityValues::text("两家店\n相距   3\n公里"));
        $this->assertNull(LocalEntityValues::text('abc', 2));
        $this->assertSame("第一段\n\n第二段", LocalEntityValues::paragraph("第一段\n\n\n\n第二段"));
    }

    public function test_text_list_deduplicates_and_honours_limit(): void
    {
        $this->assertSame(['现金', '微信'], LocalEntityValues::textList(['现金', ' 微信 ', '现金', ''], 50, 10));
        $this->assertSame(['a', 'b'], LocalEntityValues::textList(['a', 'b', 'c'], 50, 2));
    }

    public function test_whitelist_keeps_allowed_options_in_input_order(): void
    {
        $this->assertSame(['Cafe', 'Restaurant'], LocalEntityValues::whiteList(
            ['cafe', 'Bogus', 'Restaurant', 'cafe'],
            ['Restaurant', 'Cafe', 'Store'],
            20
        ));
    }

    public function test_url_only_accepts_http_scheme(): void
    {
        $this->assertSame('https://example.test/a', LocalEntityValues::url('https://example.test/a'));
        $this->assertNull(LocalEntityValues::url('javascript:alert(1)'));
        $this->assertNull(LocalEntityValues::url('example.test'));
    }

    public function test_email_is_lowercased_and_validated(): void
    {
        $this->assertSame('store@example.test', LocalEntityValues::email(' Store@Example.test '));
        $this->assertNull(LocalEntityValues::email('not-an-email'));
        $this->assertNull(LocalEntityValues::email(str_repeat('a', 190).'@example.test'));
    }
}
