<?php

declare(strict_types=1);

namespace App\Services\LocalEntity;

use App\Models\LocalEntity;
use App\Support\LocalEntity\LocalEntityContract;
use App\Support\LocalEntity\LocalEntityValues;
use App\Support\Site\SchemaGraphBuilder;

/**
 * 线下实体一致性对账：把「已发布档案」与「站点上真实存在的表达」逐项比对，输出可执行的漂移清单。
 *
 * 门店/工厂的 GEO 故障几乎都不是"没内容"，而是同一事实在多处不一致，因此对账必须是纯函数、可单测、
 * 且不自己查库——外部数据由调用方注入，避免在扫描时产生 N+1。
 */
final class EntityConsistencyAuditor
{
    private const PENALTY = ['high' => 22, 'medium' => 12, 'low' => 6];

    /**
     * @param  array{articles?: list<array{label:string, text:string}>, region_page_counts?: array<string,int>, sibling_entities?: list<array{slug:string, name:string, latitude?:string, longitude?:string, street?:string}>, site_url?: string}  $context
     * @return array{score:int, grade:string, findings: list<array{code:string, level:string, title:string, detail:string, fields: list<string>, action:string, action_route:?string, anchor:string}>}
     */
    public function audit(LocalEntity $entity, array $context = []): array
    {
        $profile = $entity->publishedProfile();
        $draft = $entity->draftProfile();
        $findings = [];

        if (! $entity->isPublished()) {
            $findings[] = $this->finding('LE-01', 'high', '尚无对外发布的实体档案',
                '结构化数据与门店页只能使用已发布快照，当前状态为 '.$entity->status.'。',
                [], '发布档案', 'admin.local-entities.publish');
        }

        if ($entity->isPublished() && $draft !== [] && $entity->hasUnpublishedChanges()) {
            $findings[] = $this->finding('LE-02', 'medium', '草稿已改动但未发布',
                '线上仍在用旧快照，改过的地址、电话、营业时间不会被任何页面引用。',
                [], '重新发布', 'admin.local-entities.publish');
        }

        if ($profile !== []) {
            $completeness = LocalEntityContract::completeness($entity->kind, $profile);
            if ($completeness['missing_required'] !== []) {
                $findings[] = $this->finding('LE-03', 'high', '已发布档案缺少必填实体事实',
                    '缺失：'.$this->labelList($completeness['missing_required']).'。AI 无法回答"几点开门/在哪里/电话多少"。',
                    $completeness['missing_required'], '补全并发布', 'admin.local-entities.edit');
            }

            $findings = array_merge($findings, $this->confirmFindings($entity, $profile));
            $findings = array_merge($findings, $this->geoFindings($profile, (array) ($context['sibling_entities'] ?? [])));
            $findings = array_merge($findings, $this->articleFindings($profile, (array) ($context['articles'] ?? [])));
            $findings = array_merge($findings, $this->coverageFindings($profile, (array) ($context['region_page_counts'] ?? [])));
            $findings = array_merge($findings, $this->platformFindings($profile, (string) ($context['site_url'] ?? '')));
        }

        $score = 100;
        foreach ($findings as $finding) {
            $score -= self::PENALTY[$finding['level']] ?? 6;
        }
        $score = max(0, min(100, $score));

        return [
            'score' => $score,
            'grade' => $score >= 90 ? 'A' : ($score >= 75 ? 'B' : ($score >= 60 ? 'C' : 'D')),
            'findings' => $findings,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $profile
     * @return list<array<string, mixed>>
     */
    private function confirmFindings(LocalEntity $entity, array $profile): array
    {
        $confirmations = $entity->confirmationsByGroup();
        $stale = [];
        $never = [];
        foreach (array_keys(LocalEntityContract::GROUPS) as $group) {
            $hasValue = isset($profile[$group]) && $profile[$group] !== [];
            if (! $hasValue) {
                continue;
            }
            $confirmation = $confirmations[$group] ?? null;
            if ($confirmation === null) {
                $never[] = $group;

                continue;
            }
            if ($confirmation->isStale()) {
                $stale[$group] = $confirmation->confirmed_at?->toDateString() ?? '';
            }
        }

        $findings = [];
        if ($never !== []) {
            $findings[] = $this->finding('LE-04', 'medium', '已公开的信息没有核实记录',
                '以下分组从未登记来源：'.$this->groupList($never).'。门店电话、地址一旦换而未改，AI 会长期引用过期信息。',
                $never, '登记核实来源', null, 'confirmations');
        }
        if ($stale !== []) {
            $lines = [];
            foreach ($stale as $group => $date) {
                $lines[] = $this->groupLabel($group).'（'.$date.'）';
            }
            $findings[] = $this->finding('LE-05', 'high', '核实记录已过期',
                '超期未复核：'.implode('、', $lines).'。',
                array_keys($stale), '重新核实', null, 'confirmations');
        }

        return $findings;
    }

    /**
     * @param  array<string, array<string, mixed>>  $profile
     * @param  list<mixed>  $siblings
     * @return list<array<string, mixed>>
     */
    private function geoFindings(array $profile, array $siblings): array
    {
        $lat = isset($profile['location']['location.latitude']) ? (string) $profile['location']['location.latitude'] : null;
        $lng = isset($profile['location']['location.longitude']) ? (string) $profile['location']['location.longitude'] : null;
        $street = isset($profile['location']['location.street']) ? (string) $profile['location']['location.street'] : '';

        if ($lat === null || $lng === null) {
            return [$this->finding('LE-06', 'medium', '缺少经纬度',
                '地址只到文字层级时，"附近的/离我最近的"这类问句无法命中，地图侧也难以归并。',
                ['location.latitude', 'location.longitude'], '补坐标', 'admin.local-entities.edit')];
        }

        $collisions = [];
        foreach ($siblings as $sibling) {
            if (! is_array($sibling)) {
                continue;
            }
            if ((string) ($sibling['latitude'] ?? '') !== $lat || (string) ($sibling['longitude'] ?? '') !== $lng) {
                continue;
            }
            if ((string) ($sibling['street'] ?? '') === $street) {
                continue;
            }
            $collisions[] = (string) ($sibling['name'] ?? $sibling['slug'] ?? '');
        }
        if ($collisions !== []) {
            return [$this->finding('LE-07', 'high', '多个实体共用同一坐标但地址不同',
                '与 '.implode('、', array_slice($collisions, 0, 3)).' 坐标完全相同。同一坐标挂不同门牌会让地图与 AI 把它们判成同一家店。',
                ['location.latitude', 'location.longitude'], '逐点校准坐标', 'admin.local-entities.edit')];
        }

        return [];
    }

    /**
     * 正文里的电话/地址与权威档案冲突：这是门店 GEO 最常见的自相矛盾。
     *
     * @param  array<string, array<string, mixed>>  $profile
     * @param  list<mixed>  $articles
     * @return list<array<string, mixed>>
     */
    private function articleFindings(array $profile, array $articles): array
    {
        $authorities = array_map(
            static fn (mixed $phone): string => (string) LocalEntityValues::phone($phone),
            (array) ($profile['contact']['contact.phones'] ?? [])
        );
        $authorities = array_values(array_filter($authorities));
        $address = $this->keyless($this->addressPlain($profile));

        $phoneConflicts = [];
        $addressConflicts = [];
        foreach ($articles as $article) {
            if (! is_array($article)) {
                continue;
            }
            $label = (string) ($article['label'] ?? '未命名内容');
            $text = (string) ($article['text'] ?? '');
            if (trim($text) === '') {
                continue;
            }
            foreach ($this->phoneMentions($text) as $mention) {
                if ($authorities !== [] && ! $this->matchesAuthority($mention, $authorities)) {
                    $phoneConflicts[$mention][] = $label;
                }
            }
            foreach ($this->addressMentions($text) as $mention) {
                $plain = $this->keyless($mention);
                if ($address !== '' && $plain !== $address && ! str_contains($plain, $address) && ! str_contains($address, $plain)) {
                    $addressConflicts[$mention][] = $label;
                }
            }
        }

        $findings = [];
        if ($phoneConflicts !== []) {
            $findings[] = $this->finding('LE-08', 'high', '内容中出现了非权威电话',
                $this->conflictDetail($phoneConflicts, $authorities),
                ['contact.phones'], '统一为权威号码', null, 'snapshot');
        }
        if ($addressConflicts !== []) {
            $findings[] = $this->finding('LE-09', 'medium', '内容中的地址写法与档案不一致',
                $this->conflictDetail($addressConflicts, [$this->addressPlain($profile)]),
                ['location.street', 'location.locality'], '按档案口径改写', null, 'snapshot');
        }

        return $findings;
    }

    /**
     * @param  array<string, array<string, mixed>>  $profile
     * @param  array<string, int>  $regionPageCounts
     * @return list<array<string, mixed>>
     */
    private function coverageFindings(array $profile, array $regionPageCounts): array
    {
        if ($regionPageCounts === []) {
            return [];
        }
        $areas = (array) ($profile['coverage']['coverage.areas'] ?? []);
        $locality = (string) ($profile['location']['location.locality'] ?? '');
        $gaps = [];
        foreach ($areas as $area) {
            $area = trim((string) $area);
            if ($area === '' || str_contains($locality, $area) || str_contains($area, $locality)) {
                continue;
            }
            if ((int) ($regionPageCounts[$area] ?? 0) === 0) {
                $gaps[] = $area;
            }
        }
        if ($gaps === []) {
            return [];
        }

        return [$this->finding('LE-10', 'medium', '声明了服务区域但站内没有对应内容',
            '未覆盖：'.implode('、', array_slice($gaps, 0, 6)).(count($gaps) > 6 ? ' 等 '.count($gaps).' 个区域' : '').'。区域问句只能落到通用页，答不出本地细节。',
            ['coverage.areas'], '为区域补内容', null, 'snapshot')];
    }

    /**
     * @param  array<string, array<string, mixed>>  $profile
     * @return list<array<string, mixed>>
     */
    private function platformFindings(array $profile, string $siteUrl): array
    {
        $stored = array_values(array_filter(array_map('strval', (array) ($profile['platforms']['platforms.same_as'] ?? []))));
        if ($stored === []) {
            return [$this->finding('LE-11', 'low', '没有登记任何外部平台主页',
                '地图、点评、黄页上的同一家店如果没有链接回本站，AI 难以确认它们是同一主体。',
                ['platforms.same_as'], '登记平台主页', 'admin.local-entities.edit')];
        }
        $kept = SchemaGraphBuilder::sanitizeSameAs($stored, $siteUrl);
        $dropped = count($stored) - count($kept);
        if ($dropped > 0) {
            return [$this->finding('LE-12', 'low', '平台链接有 '.$dropped.' 条被判定为无效',
                '本站域名与低质量链接不会进入结构化数据，请改为平台上的店铺主页地址。',
                ['platforms.same_as'], '检查平台链接', 'admin.local-entities.edit')];
        }

        return [];
    }

    /**
     * 只认「带电话语境」的数字串，避免把价格、编号、年份误判成电话。
     *
     * @return list<string>
     */
    private function phoneMentions(string $text): array
    {
        $clean = (string) preg_replace('#https?://\S+#u', ' ', $text);
        $out = [];
        if (preg_match_all('/(电话|热线|咨询|联系|预约|手机|Tel|TEL|tel)[^\d]{0,12}(1[3-9]\d{9}|(?:4|8)00[\s\-]?\d{3}[\s\-]?\d{4}|\+?8?6?[\s\-]?0?\d{2,3}[\s\-]?\d{7,8}(?:[\s\-]?\d{1,4})?)/u', $clean, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $phone = LocalEntityValues::phone($match[2]);
                if ($phone !== null && ! in_array($phone, $out, true)) {
                    $out[] = $phone;
                }
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function addressMentions(string $text): array
    {
        $out = [];
        if (preg_match_all('/(地址|店面地址|工厂地址|位置|厂址)[：: ]{0,3}([^\n。；;]{6,80})/u', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $value = trim($match[2]);
                if ($value !== '' && ! in_array($value, $out, true)) {
                    $out[] = $value;
                }
            }
        }

        return $out;
    }

    /** @param  list<string>  $authorities */
    private function matchesAuthority(string $mention, array $authorities): bool
    {
        $left = ltrim($mention, '+');
        foreach ($authorities as $authority) {
            $right = ltrim((string) $authority, '+');
            if ($left === $right) {
                return true;
            }
            // 座机常省略区号：只要尾号一致且长度足够，视为同一号码。
            if (strlen($left) >= 7 && strlen($right) >= 7
                && (str_ends_with($right, $left) || str_ends_with($left, $right))) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, list<string>>  $conflicts @param list<string> $authorities */
    private function conflictDetail(array $conflicts, array $authorities): string
    {
        $lines = [];
        foreach ($conflicts as $value => $labels) {
            $lines[] = $value.'（出现在：'.implode('、', array_slice(array_values(array_unique($labels)), 0, 2)).'）';
        }

        return '冲突值：'.implode('；', array_slice($lines, 0, 3)).($authorities === [] ? '。当前档案没有权威值。' : '。权威值：'.implode(' / ', $authorities).'。');
    }

    /** @param  array<string, array<string, mixed>>  $profile */
    private function addressPlain(array $profile): string
    {
        $parts = [];
        foreach (['location.region', 'location.locality', 'location.street'] as $key) {
            $value = trim((string) ($profile['location'][$key] ?? ''));
            if ($value !== '') {
                $parts[] = $value;
            }
        }

        return implode('', $parts);
    }

    private function keyless(string $text): string
    {
        return mb_strtolower((string) preg_replace('/[\s\-—－（）()、,，.。]/u', '', $text), 'UTF-8');
    }

    /** @param  list<string>  $keys */
    private function labelList(array $keys): string
    {
        $facets = LocalEntityContract::facets();
        $labels = [];
        foreach ($keys as $key) {
            $labels[] = $facets[$key]['label_zh'] ?? $key;
        }

        return implode('、', $labels);
    }

    /** @param  list<string>  $groups */
    private function groupList(array $groups): string
    {
        return implode('、', array_map(fn (string $group): string => $this->groupLabel($group), $groups));
    }

    private function groupLabel(string $group): string
    {
        return LocalEntityContract::GROUPS[$group]['zh'] ?? $group;
    }

    /** @return array<string, mixed> */
    private function finding(string $code, string $level, string $title, string $detail, array $fields, string $action, ?string $actionRoute = null, string $anchor = ''): array
    {
        return [
            'code' => $code,
            'level' => $level,
            'title' => $title,
            'detail' => $detail,
            'fields' => array_values($fields),
            'action' => $action,
            'action_route' => $actionRoute,
            'anchor' => $anchor,
        ];
    }
}
