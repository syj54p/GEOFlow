<?php

declare(strict_types=1);

namespace App\Services\LocalEntity;

use App\Support\LocalEntity\LocalEntityContract;
use App\Support\LocalEntity\LocalEntityValues;
use App\Support\Site\SchemaGraphBuilder;

/**
 * 把已发布的实体档案投影为对外表达：schema.org 节点 + 一致的文本摘要。
 *
 * 这是门店/工厂信息的唯一出口，页面、结构化数据与内容注入必须共用本投影，不得各写一份。
 */
final class EntitySchemaProjector
{
    /** @var array<string, string> */
    private const EN_DAY_LABELS = [
        'monday' => 'Mon', 'tuesday' => 'Tue', 'wednesday' => 'Wed', 'thursday' => 'Thu',
        'friday' => 'Fri', 'saturday' => 'Sat', 'sunday' => 'Sun',
    ];

    /**
     * @param  array<string, array<string, mixed>>  $profile
     * @return array<string, mixed>
     */
    public function node(string $kind, array $profile, string $entityUrl, string $homeUrl = '', ?string $organizationId = null): array
    {
        $name = $this->text($profile, 'identity.name');
        if ($name === null) {
            return [];
        }

        $entityUrl = rtrim($entityUrl, '/');
        $node = [
            '@type' => $this->types($kind, $profile),
            '@id' => $entityUrl.'#local-business',
            'name' => $name,
            'url' => $entityUrl,
            'alternateName' => $this->text($profile, 'identity.alternate_name'),
            'description' => $this->text($profile, 'identity.description'),
            'image' => $this->list($profile, 'media.images'),
            'telephone' => $this->primaryPhone($profile),
            'email' => $this->text($profile, 'contact.email'),
            'priceRange' => $this->text($profile, 'offer.price_range'),
            'foundingDate' => $this->text($profile, 'identity.founded_on'),
            'paymentAccepted' => $this->joined($profile, 'offer.payment'),
            'address' => $this->address($profile),
            'geo' => $this->geo($profile),
            'areaServed' => $this->areaServed($profile),
            'openingHoursSpecification' => $this->openingHours($profile),
            'hasMap' => LocalEntityValues::url($this->raw($profile, 'platforms.map_url')),
        ];

        $brand = $this->text($profile, 'identity.brand_name');
        if ($brand !== null) {
            $node['brand'] = ['@type' => 'Brand', 'name' => $brand];
        }
        $employees = LocalEntityValues::integer($this->raw($profile, 'offer.employees'), 1, 1000000);
        if ($employees !== null) {
            $node['numberOfEmployees'] = ['@type' => 'QuantitativeValue', 'value' => $employees];
        }

        $sameAs = SchemaGraphBuilder::sanitizeSameAs($this->list($profile, 'platforms.same_as') ?? [], $homeUrl !== '' ? $homeUrl : $entityUrl);
        if ($sameAs !== []) {
            $node['sameAs'] = $sameAs;
        }
        if ($organizationId !== null && $organizationId !== '') {
            $node['parentOrganization'] = ['@id' => $organizationId];
        }

        return SchemaGraphBuilder::cleanNode($node);
    }

    /**
     * 把实体节点并入站点级 @graph：品牌节点获得 location 引用，实体节点获得归属，避免孤立节点。
     *
     * @param  array<string, mixed>  $graph
     * @param  list<array<string, mixed>>  $entityNodes
     * @return array<string, mixed>
     */
    public function attach(array $graph, array $entityNodes, string $homeUrl = ''): array
    {
        if ($entityNodes === []) {
            return $graph;
        }
        $existing = [];
        foreach ((array) ($graph['@graph'] ?? []) as $node) {
            if (is_array($node) && isset($node['@id'])) {
                $existing[(string) $node['@id']] = true;
            }
        }

        $refs = [];
        foreach ($entityNodes as $node) {
            if (! is_array($node) || ! isset($node['@id'])) {
                continue;
            }
            $refs[] = ['@id' => (string) $node['@id']];
            if (! isset($existing[(string) $node['@id']])) {
                $graph['@graph'][] = $node;
            }
        }

        $orgId = rtrim($homeUrl, '/').'#organization';
        foreach ($graph['@graph'] as $index => $node) {
            if (! is_array($node)) {
                continue;
            }
            $type = $node['@type'] ?? '';
            if ((string) ($node['@id'] ?? '') === $orgId || $type === 'Organization') {
                $merged = array_values(array_merge((array) ($node['location'] ?? []), $refs));
                $seen = [];
                $unique = [];
                foreach ($merged as $ref) {
                    $id = (string) ($ref['@id'] ?? '');
                    if ($id !== '' && ! isset($seen[$id])) {
                        $seen[$id] = true;
                        $unique[] = ['@id' => $id];
                    }
                }
                if ($unique !== []) {
                    $graph['@graph'][$index]['location'] = $unique;
                }
            }
        }

        return $graph;
    }

    /**
     * 文本摘要行：页面与内容注入共用同一措辞，杜绝"每个页面自己写一遍地址"。
     *
     * @param  array<string, array<string, mixed>>  $profile
     * @return list<string>
     */
    public function summaryLines(string $kind, array $profile): array
    {
        $lines = [];
        $name = $this->text($profile, 'identity.name');
        if ($name !== null) {
            $lines[] = LocalEntityContract::kindLabel($kind).'：'.$name;
        }
        $address = $this->addressText($profile);
        if ($address !== '') {
            $lines[] = '地址：'.$address;
        }
        $phones = $this->list($profile, 'contact.phones');
        if ($phones !== null && $phones !== []) {
            $lines[] = '电话：'.implode(' / ', $phones);
        }
        foreach ($this->hoursText($profile) as $line) {
            $lines[] = $line;
        }
        [$areas, $total] = $this->areaSlice($profile);
        if ($areas !== []) {
            $lines[] = '服务范围：'.implode('、', $areas).($total > count($areas) ? ' 等 '.$total.' 个区域' : '');
        }
        if ($this->text($profile, 'offer.capacity') !== null) {
            $lines[] = '产能规模：'.(string) $this->raw($profile, 'offer.capacity');
        }

        return $lines;
    }

    /**
     * 同一批已核实事实的英文陈述行，供 llms.txt 这类对外机器表面使用。
     *
     * 只换措辞不换取数：中文站喂模型的口径与英文站喂引擎的口径必须来自同一条已发布快照，
     * 否则「线上页改了、给外部表面的资料没改」会换个语言再犯一遍。
     *
     * @param  array<string, array<string, mixed>>  $profile
     * @return list<string>
     */
    public function factLinesEn(string $kind, array $profile): array
    {
        $lines = [];
        $address = $this->addressText($profile);
        if ($address !== '') {
            $lines[] = 'Address: '.$address;
        }
        $phones = $this->allPhones($profile);
        if ($phones !== []) {
            $lines[] = 'Phone: '.implode(' / ', $phones);
        }
        foreach ($this->hoursLines($profile, self::EN_DAY_LABELS, 'Every day', ', ') as $line) {
            $lines[] = 'Hours: '.$line;
        }
        [$areas, $total] = $this->areaSlice($profile);
        if ($areas !== []) {
            $lines[] = 'Service areas: '.implode(', ', $areas).($total > count($areas) ? ' ('.$total.' in total)' : '');
        }
        if ($this->text($profile, 'offer.capacity') !== null) {
            $lines[] = 'Capacity: '.(string) $this->raw($profile, 'offer.capacity');
        }

        return $lines;
    }

    /** @param  array<string, array<string, mixed>>  $profile @return array{0:list<string>,1:int} */
    private function areaSlice(array $profile, int $limit = 12): array
    {
        $areas = $this->list($profile, 'coverage.areas') ?? [];

        return [array_slice($areas, 0, $limit), count($areas)];
    }

    /** @param  array<string, array<string, mixed>>  $profile */
    public function primaryPhone(array $profile): ?string
    {
        $phones = $this->list($profile, 'contact.phones');

        return $phones === null || $phones === [] ? null : (string) $phones[0];
    }

    /** @return list<string> */
    public function allPhones(array $profile): array
    {
        return $this->list($profile, 'contact.phones') ?? [];
    }

    /** @param  array<string, array<string, mixed>>  $profile */
    public function addressText(array $profile): string
    {
        $parts = [];
        $cores = [];
        foreach (['location.region', 'location.locality', 'location.street'] as $key) {
            $value = $this->text($profile, $key);
            if ($value === null || $value === '') {
                continue;
            }
            // 「北京市」与「北京」是同一层归属，人读地址里重复出现会变成 NAP 噪声。
            $core = $this->adminCore($value);
            if (isset($cores[$core])) {
                continue;
            }
            $cores[$core] = true;
            $parts[] = $value;
        }

        return implode(' ', $parts);
    }

    /** 只剥省级/地级后缀；保留「区/县」原样，避免把门牌里的「A 区」误判成行政归属。 */
    private function adminCore(string $value): string
    {
        $compact = trim((string) preg_replace('/\s+/u', '', $value));
        foreach (['特别行政区', '自治区', '自治州', '地区', '盟', '省', '市'] as $suffix) {
            $length = mb_strlen($compact, 'UTF-8');
            $cut = mb_strlen($suffix, 'UTF-8');
            if ($length > $cut && str_ends_with($compact, $suffix)) {
                return mb_substr($compact, 0, $length - $cut, 'UTF-8');
            }
        }

        return $compact;
    }

    /**
     * @param  array<string, array<string, mixed>>  $profile
     * @return list<string>
     */
    public function hoursText(array $profile): array
    {
        $labels = [
            'monday' => '周一', 'tuesday' => '周二', 'wednesday' => '周三', 'thursday' => '周四',
            'friday' => '周五', 'saturday' => '周六', 'sunday' => '周日',
        ];
        $out = [];
        foreach ($this->hoursLines($profile, $labels) as $line) {
            $out[] = '营业时间：'.$line;
        }

        return $out;
    }

    /**
     * 同一时段的星期归并结果（day key + `HH:MM-HH:MM`），语言无关，供各出口自行措辞。
     *
     * @param  array<string, array<string, mixed>>  $profile
     * @return list<array{days:list<string>, span:string}>
     */
    public function hourGroups(array $profile): array
    {
        $grouped = [];
        foreach ($this->slots($profile) as $slot) {
            $span = $slot['opens'].'-'.$slot['closes'];
            $grouped[$span] = array_merge($grouped[$span] ?? [], $slot['days']);
        }
        $out = [];
        foreach ($grouped as $span => $days) {
            $out[] = ['days' => array_values(array_unique($days)), 'span' => (string) $span];
        }

        return $out;
    }

    /**
     * 措辞可注入的营业时间行：公开页按语言包渲染，避免英文站出现「营业时间：周一」这类硬编码中文。
     *
     * @param  array<string, array<string, mixed>>  $profile
     * @param  array<string, string>  $labels
     * @return list<string>
     */
    public function hoursLines(array $profile, array $labels, string $every = '每天', string $separator = '、'): array
    {
        $out = [];
        foreach ($this->hourGroups($profile) as $group) {
            $out[] = $this->dayRange($group['days'], $labels, $every, $separator).' '.$group['span'];
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, mixed>>  $profile
     * @return list<string>
     */
    public function cities(array $profile): array
    {
        $areas = $this->list($profile, 'coverage.areas') ?? [];
        $locality = $this->text($profile, 'location.locality');
        if ($locality !== null && ! in_array($locality, $areas, true)) {
            array_unshift($areas, $locality);
        }

        return $areas;
    }

    /**
     * @param  array<string, array<string, mixed>>  $profile
     * @return list<string>
     */
    private function types(string $kind, array $profile): array
    {
        $declared = $this->list($profile, 'identity.schema_types') ?? [];
        $types = [];
        foreach (array_merge(self::defaultTypes($kind), $declared) as $type) {
            if (in_array($type, LocalEntityContract::SCHEMA_TYPES, true) && ! in_array($type, $types, true)) {
                $types[] = $type;
            }
        }
        if ($types === []) {
            $types = self::defaultTypes($kind);
        }

        return $types;
    }

    /** @return list<string> */
    private static function defaultTypes(string $kind): array
    {
        return LocalEntityContract::defaultSchemaTypes($kind);
    }

    /** @param  array<string, array<string, mixed>>  $profile */
    private function address(array $profile): ?array
    {
        $node = [
            '@type' => 'PostalAddress',
            'streetAddress' => $this->text($profile, 'location.street'),
            'addressLocality' => $this->text($profile, 'location.locality'),
            'addressRegion' => $this->text($profile, 'location.region'),
            'postalCode' => $this->text($profile, 'location.postal_code'),
            'addressCountry' => $this->text($profile, 'location.country'),
        ];

        return SchemaGraphBuilder::cleanNode($node) === [] ? null : $node;
    }

    /** @param  array<string, array<string, mixed>>  $profile */
    private function geo(array $profile): ?array
    {
        $lat = $this->text($profile, 'location.latitude');
        $lng = $this->text($profile, 'location.longitude');
        if ($lat === null || $lng === null) {
            return null;
        }
        $radius = LocalEntityValues::integer($this->raw($profile, 'coverage.radius_km'), 1, 500);
        if ($radius !== null) {
            return [
                '@type' => 'GeoCircle',
                'geoLatitude' => (float) $lat,
                'geoLongitude' => (float) $lng,
                'radius' => $radius.' km',
            ];
        }

        return ['@type' => 'GeoCoordinates', 'latitude' => (float) $lat, 'longitude' => (float) $lng];
    }

    /** @param  array<string, array<string, mixed>>  $profile */
    private function areaServed(array $profile): ?array
    {
        $areas = $this->list($profile, 'coverage.areas');
        if ($areas === null || $areas === []) {
            return $this->raw($profile, 'coverage.nationwide') ? [['@type' => 'Country', 'name' => 'CN']] : null;
        }
        $out = [];
        foreach ($areas as $area) {
            $out[] = ['@type' => 'AdministrativeArea', 'name' => $area];
        }

        return $out;
    }

    /**
     * 归一化后的营业时段：结构化数据与页面文案必须走同一份，避免"JSON-LD 写了时间、页面写错星期"。
     *
     * @return list<array{days: list<string>, opens: string, closes: string}>
     */
    private function slots(array $profile): array
    {
        $raw = $this->raw($profile, 'hours.spec');
        if (! is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $slot) {
            if (! is_array($slot)) {
                continue;
            }
            $days = LocalEntityValues::weekOrder(array_map('strval', (array) ($slot['days'] ?? [])));
            $opens = LocalEntityValues::time($slot['opens'] ?? '');
            $closes = LocalEntityValues::time($slot['closes'] ?? '');
            if ($days === [] || $opens === null || $closes === null) {
                continue;
            }
            $out[] = ['days' => $days, 'opens' => $opens, 'closes' => $closes];
        }

        return $out;
    }

    /** @param  array<string, array<string, mixed>>  $profile */
    private function openingHours(array $profile): ?array
    {
        $out = [];
        foreach ($this->slots($profile) as $slot) {
            $out[] = [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => array_map(static fn (string $day): string => 'https://schema.org/'.ucfirst($day), $slot['days']),
                'opens' => $slot['opens'],
                'closes' => $slot['closes'],
            ];
        }

        return $out === [] ? null : $out;
    }

    /**
     * @param  list<string>  $days
     * @param  array<string, string>  $labels
     */
    private function dayRange(array $days, array $labels, string $every = '每天', string $separator = '、'): string
    {
        $ordered = LocalEntityValues::weekOrder($days);
        if ($ordered === LocalEntityValues::DAYS) {
            return $every;
        }
        $index = array_flip(LocalEntityValues::DAYS);
        $sorted = $ordered;
        usort($sorted, static fn (string $a, string $b): int => $index[$a] <=> $index[$b]);
        $runs = [];
        $start = null;
        $previous = null;
        foreach ($sorted as $day) {
            if ($start !== null && $previous !== null && $index[$day] === $index[$previous] + 1) {
                $previous = $day;

                continue;
            }
            if ($start !== null) {
                $runs[] = [$start, $previous];
            }
            $start = $day;
            $previous = $day;
        }
        if ($start !== null) {
            $runs[] = [$start, $previous];
        }
        $parts = [];
        foreach ($runs as [$from, $to]) {
            $parts[] = $from === $to ? ($labels[$from] ?? $from) : ($labels[$from] ?? $from).'-'.($labels[$to] ?? $to);
        }

        return implode($separator, $parts);
    }

    /** @param  array<string, array<string, mixed>>  $profile */
    private function raw(array $profile, string $key): mixed
    {
        $group = LocalEntityContract::facets()[$key]['group'] ?? null;

        return $group === null ? null : ($profile[$group][$key] ?? null);
    }

    /** @param  array<string, array<string, mixed>>  $profile */
    private function text(array $profile, string $key): ?string
    {
        $value = $this->raw($profile, $key);

        return is_scalar($value) ? LocalEntityValues::text((string) $value, 2000) : null;
    }

    /** @param  array<string, array<string, mixed>>  $profile */
    private function list(array $profile, string $key): ?array
    {
        $value = $this->raw($profile, $key);
        if (! is_array($value)) {
            return null;
        }
        $out = [];
        foreach ($value as $item) {
            if (is_scalar($item)) {
                $out[] = (string) $item;
            }
        }

        return $out;
    }

    /** @param  array<string, array<string, mixed>>  $profile */
    private function joined(array $profile, string $key): ?string
    {
        $list = $this->list($profile, $key);

        return $list === null || $list === [] ? null : implode(', ', $list);
    }
}
