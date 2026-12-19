<?php

declare(strict_types=1);

namespace App\Support\LocalEntity;

/**
 * 线下实体（门店/工厂/服务网点）主数据契约：字段闭集、必填口径与 schema.org 映射的唯一真相源。
 *
 * 页面、结构化数据、AI 生成注入只允许消费本契约产出的档案，禁止在任何下游再手填同类信息。
 */
final class LocalEntityContract
{
    public const KIND_STORE = 'store';

    public const KIND_FACTORY = 'factory';

    public const KIND_SERVICE_CENTER = 'service_center';

    /** schema.org 白名单：Factory 属于 Place，LocalBusiness 才带门店富结果语义，因此需要显式声明。 */
    public const SCHEMA_TYPES = [
        'LocalBusiness', 'Store', 'Retail', 'FoodEstablishment', 'AutoRepair',
        'HomeAndConstructionBusiness', 'ProfessionalService', 'MedicalBusiness',
        'Factory', 'CorporateOffice', 'Warehouse',
    ];

    public const GROUPS = [
        'identity' => ['zh' => '主体标识', 'en' => 'Identity', 'hint_zh' => '名称与品牌口径决定 AI 把内容归属给谁。'],
        'location' => ['zh' => '地址与坐标', 'en' => 'Location', 'hint_zh' => '地址与经纬度是本地检索与地图引用的基础信号。'],
        'hours' => ['zh' => '营业时间', 'en' => 'Opening hours', 'hint_zh' => '"几点开门"是 AI 高频直答问题，缺失即让位于点评平台。'],
        'coverage' => ['zh' => '服务区域', 'en' => 'Service area', 'hint_zh' => '区域声明决定"XX 附近/XX 城市"这类问句能否命中。'],
        'contact' => ['zh' => '联系方式', 'en' => 'Contact', 'hint_zh' => '电话与联系方式必须与所有外部平台完全一致。'],
        'offer' => ['zh' => '经营与能力', 'en' => 'Operations', 'hint_zh' => '产能、人数、案例数属于对外主张，需要来源与核实记录。'],
        'media' => ['zh' => '实景素材', 'en' => 'Imagery', 'hint_zh' => '门头、厂房、店内实景是被引用时最强的可信度素材。'],
        'platforms' => ['zh' => '平台主页', 'en' => 'Profiles', 'hint_zh' => '地图/点评/黄页主页链接用于建立同一性，避免被判为不同主体。'],
    ];

    /**
     * 分组核实有效期（天）：营业时间与联系方式漂移最快，主体标识最慢。
     * 超期的核实不能再当作凭据，因此对账与后台展示必须共用同一口径。
     */
    public const CONFIRM_TTL = [
        'contact' => 90,
        'hours' => 90,
        'location' => 180,
        'coverage' => 180,
        'platforms' => 180,
        'offer' => 365,
        'identity' => 365,
        'media' => 365,
    ];

    /**
     * @return array<string, array{group:string,type:string,label_zh:string,label_en:string,schema:string,max:int,limit:int,floor:int,ceiling:int,required:list<string>,recommended:list<string>,hint_zh:string}>
     */
    public static function facets(): array
    {
        return [
            'identity.name' => [
                'group' => 'identity', 'type' => 'text', 'max' => 120, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '门店/工厂名称', 'label_en' => 'Business name', 'schema' => 'name',
                'required' => [self::KIND_STORE, self::KIND_FACTORY, self::KIND_SERVICE_CENTER],
                'recommended' => [], 'hint_zh' => '与招牌、营业执照、地图标注保持完全一致，不要带促销后缀。',
            ],
            'identity.alternate_name' => [
                'group' => 'identity', 'type' => 'text', 'max' => 120, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '常用别名', 'label_en' => 'Alternate name', 'schema' => 'alternateName',
                'required' => [], 'recommended' => [self::KIND_STORE, self::KIND_FACTORY, self::KIND_SERVICE_CENTER],
                'hint_zh' => '客户口头叫法，用于让 AI 认出同一实体。',
            ],
            'identity.brand_name' => [
                'group' => 'identity', 'type' => 'text', 'max' => 120, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '品牌名', 'label_en' => 'Brand', 'schema' => 'brand.name',
                'required' => [], 'recommended' => [self::KIND_STORE], 'hint_zh' => '连锁体系统一品牌名，分店靠它归并。',
            ],
            'identity.description' => [
                'group' => 'identity', 'type' => 'paragraph', 'max' => 1000, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '一句话主体描述', 'label_en' => 'Description', 'schema' => 'description',
                'required' => [], 'recommended' => [self::KIND_STORE, self::KIND_FACTORY, self::KIND_SERVICE_CENTER],
                'hint_zh' => '写清"给谁提供什么"，避免与站点描述长期分叉。',
            ],
            'identity.founded_on' => [
                'group' => 'identity', 'type' => 'date', 'max' => 0, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '开业/建厂时间', 'label_en' => 'Founded', 'schema' => 'foundingDate',
                'required' => [], 'recommended' => [self::KIND_FACTORY], 'hint_zh' => '支持 YYYY、YYYY-MM、YYYY-MM-DD；年限是工厂的信任信号。',
            ],
            'identity.schema_types' => [
                'group' => 'identity', 'type' => 'schema_types', 'max' => 0, 'limit' => 4, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '结构化类型补充', 'label_en' => 'Additional schema types', 'schema' => '@type',
                'required' => [], 'recommended' => [], 'hint_zh' => '工厂若接受到店参观，可补充 LocalBusiness 以获得门店语义。',
            ],

            'location.street' => [
                'group' => 'location', 'type' => 'text', 'max' => 200, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '街道门牌', 'label_en' => 'Street address', 'schema' => 'address.streetAddress',
                'required' => [self::KIND_STORE, self::KIND_FACTORY, self::KIND_SERVICE_CENTER],
                'recommended' => [], 'hint_zh' => '写到门牌号，不要只写"XX 路附近"。',
            ],
            'location.locality' => [
                'group' => 'location', 'type' => 'text', 'max' => 80, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '城市/区县', 'label_en' => 'City', 'schema' => 'address.addressLocality',
                'required' => [self::KIND_STORE, self::KIND_FACTORY, self::KIND_SERVICE_CENTER],
                'recommended' => [], 'hint_zh' => '地域维度的锚点：区域落地页与"附近"类问句都按它归集。',
            ],
            'location.region' => [
                'group' => 'location', 'type' => 'text', 'max' => 80, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '省/直辖市', 'label_en' => 'Region', 'schema' => 'address.addressRegion',
                'required' => [], 'recommended' => [self::KIND_STORE, self::KIND_FACTORY, self::KIND_SERVICE_CENTER],
                'hint_zh' => '',
            ],
            'location.postal_code' => [
                'group' => 'location', 'type' => 'text', 'max' => 16, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '邮编', 'label_en' => 'Postal code', 'schema' => 'address.postalCode',
                'required' => [], 'recommended' => [self::KIND_STORE, self::KIND_FACTORY], 'hint_zh' => '',
            ],
            'location.country' => [
                'group' => 'location', 'type' => 'text', 'max' => 2, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '国家代码', 'label_en' => 'Country code', 'schema' => 'address.addressCountry',
                'required' => [self::KIND_STORE, self::KIND_FACTORY, self::KIND_SERVICE_CENTER],
                'recommended' => [], 'hint_zh' => '两位大写代码，如 CN。',
            ],
            'location.latitude' => [
                'group' => 'location', 'type' => 'lat', 'max' => 0, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '纬度', 'label_en' => 'Latitude', 'schema' => 'geo.latitude',
                'required' => [], 'recommended' => [self::KIND_STORE, self::KIND_FACTORY, self::KIND_SERVICE_CENTER],
                'hint_zh' => '与经度成对填写；只填一个不会进入结构化数据。',
            ],
            'location.longitude' => [
                'group' => 'location', 'type' => 'lng', 'max' => 0, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '经度', 'label_en' => 'Longitude', 'schema' => 'geo.longitude',
                'required' => [], 'recommended' => [self::KIND_STORE, self::KIND_FACTORY, self::KIND_SERVICE_CENTER],
                'hint_zh' => '',
            ],
            'location.landmark' => [
                'group' => 'location', 'type' => 'text', 'max' => 200, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '找店提示', 'label_en' => 'Landmark', 'schema' => '',
                'required' => [], 'recommended' => [self::KIND_STORE], 'hint_zh' => '如"地铁 2 号线 A 口出，银行隔壁"，只用于页面与正文。',
            ],

            'hours.spec' => [
                'group' => 'hours', 'type' => 'hours', 'max' => 0, 'limit' => 14, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '营业时段', 'label_en' => 'Opening hours', 'schema' => 'openingHoursSpecification',
                'required' => [self::KIND_STORE, self::KIND_SERVICE_CENTER],
                'recommended' => [self::KIND_FACTORY], 'hint_zh' => '跨零点请拆成两条，例如周一至周四 09:00-21:00。',
            ],
            'hours.by_appointment' => [
                'group' => 'hours', 'type' => 'bool', 'max' => 0, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '需预约', 'label_en' => 'By appointment', 'schema' => '',
                'required' => [], 'recommended' => [self::KIND_FACTORY, self::KIND_SERVICE_CENTER], 'hint_zh' => '',
            ],
            'hours.note' => [
                'group' => 'hours', 'type' => 'text', 'max' => 200, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '营业补充说明', 'label_en' => 'Hours note', 'schema' => '',
                'required' => [], 'recommended' => [], 'hint_zh' => '节假日安排等，不进结构化数据。',
            ],

            'coverage.areas' => [
                'group' => 'coverage', 'type' => 'areas', 'max' => 100, 'limit' => 60, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '覆盖城市/区域', 'label_en' => 'Areas served', 'schema' => 'areaServed',
                'required' => [self::KIND_SERVICE_CENTER], 'recommended' => [self::KIND_STORE, self::KIND_FACTORY],
                'hint_zh' => '逐个城市写全称；区域落地页要能对应上这些名字。',
            ],
            'coverage.radius_km' => [
                'group' => 'coverage', 'type' => 'int', 'max' => 0, 'limit' => 0, 'floor' => 1, 'ceiling' => 500,
                'label_zh' => '服务半径（公里）', 'label_en' => 'Radius (km)', 'schema' => 'geo.radius',
                'required' => [], 'recommended' => [self::KIND_SERVICE_CENTER], 'hint_zh' => '',
            ],
            'coverage.nationwide' => [
                'group' => 'coverage', 'type' => 'bool', 'max' => 0, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '全国承接', 'label_en' => 'Nationwide', 'schema' => '',
                'required' => [], 'recommended' => [self::KIND_FACTORY], 'hint_zh' => '勾选后不再要求逐城市覆盖证据。',
            ],

            'contact.phones' => [
                'group' => 'contact', 'type' => 'phones', 'max' => 0, 'limit' => 6, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '联系电话', 'label_en' => 'Phone numbers', 'schema' => 'telephone',
                'required' => [self::KIND_STORE, self::KIND_FACTORY, self::KIND_SERVICE_CENTER],
                'recommended' => [], 'hint_zh' => '第一个号码即对外权威号码，必须与地图、点评、黄页完全一致。',
            ],
            'contact.email' => [
                'group' => 'contact', 'type' => 'email', 'max' => 0, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '联系邮箱', 'label_en' => 'Email', 'schema' => 'email',
                'required' => [], 'recommended' => [self::KIND_FACTORY], 'hint_zh' => '',
            ],
            'contact.wechat' => [
                'group' => 'contact', 'type' => 'text', 'max' => 60, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '微信/企业微信', 'label_en' => 'WeChat', 'schema' => '',
                'required' => [], 'recommended' => [self::KIND_STORE], 'hint_zh' => '',
            ],
            'contact.contact_name' => [
                'group' => 'contact', 'type' => 'text', 'max' => 60, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '对接人', 'label_en' => 'Contact person', 'schema' => '',
                'required' => [], 'recommended' => [self::KIND_FACTORY], 'hint_zh' => '',
            ],

            'offer.price_range' => [
                'group' => 'offer', 'type' => 'text', 'max' => 40, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '价位区间', 'label_en' => 'Price range', 'schema' => 'priceRange',
                'required' => [], 'recommended' => [self::KIND_STORE], 'hint_zh' => '用 ¥、¥¥、¥¥¥ 或"人均 80 元"这类口径。',
            ],
            'offer.payment' => [
                'group' => 'offer', 'type' => 'text_list', 'max' => 60, 'limit' => 12, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '支付方式', 'label_en' => 'Payment accepted', 'schema' => 'paymentAccepted',
                'required' => [], 'recommended' => [self::KIND_STORE], 'hint_zh' => '',
            ],
            'offer.services' => [
                'group' => 'offer', 'type' => 'text_list', 'max' => 60, 'limit' => 40, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '服务项目', 'label_en' => 'Services', 'schema' => '',
                'required' => [], 'recommended' => [self::KIND_STORE, self::KIND_SERVICE_CENTER],
                'hint_zh' => '区域问句（"附近能配钥匙的"）依赖这份服务清单。',
            ],
            'offer.capacity' => [
                'group' => 'offer', 'type' => 'text', 'max' => 200, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '产能/规模', 'label_en' => 'Capacity', 'schema' => '', 'claim' => true,
                'required' => [], 'recommended' => [self::KIND_FACTORY], 'hint_zh' => '如"月产 12 万件"，属于对外主张，需要来源与核实。',
            ],
            'offer.employees' => [
                'group' => 'offer', 'type' => 'int', 'max' => 0, 'limit' => 0, 'floor' => 1, 'ceiling' => 1000000,
                'label_zh' => '在册人数', 'label_en' => 'Employees', 'schema' => 'numberOfEmployees',
                'required' => [], 'recommended' => [self::KIND_FACTORY], 'hint_zh' => '',
            ],
            'offer.case_count' => [
                'group' => 'offer', 'type' => 'int', 'max' => 0, 'limit' => 0, 'floor' => 0, 'ceiling' => 1000000,
                'label_zh' => '已交付案例数', 'label_en' => 'Projects delivered', 'schema' => '', 'claim' => true,
                'required' => [], 'recommended' => [self::KIND_FACTORY], 'hint_zh' => '',
            ],
            'offer.certifications' => [
                'group' => 'offer', 'type' => 'text_list', 'max' => 120, 'limit' => 20, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '资质与认证', 'label_en' => 'Certifications', 'schema' => '', 'claim' => true,
                'required' => [], 'recommended' => [self::KIND_FACTORY], 'hint_zh' => '写全称与编号，正文引用时按此口径。',
            ],

            'media.images' => [
                'group' => 'media', 'type' => 'urls', 'max' => 0, 'limit' => 12, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '实景图地址', 'label_en' => 'Images', 'schema' => 'image',
                'required' => [], 'recommended' => [self::KIND_STORE, self::KIND_FACTORY],
                'hint_zh' => '门头/厂房/店内照片的直链，站外可访问。',
            ],
            'media.video_url' => [
                'group' => 'media', 'type' => 'url', 'max' => 0, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '视频导览', 'label_en' => 'Video tour', 'schema' => '',
                'required' => [], 'recommended' => [], 'hint_zh' => '',
            ],

            'platforms.same_as' => [
                'group' => 'platforms', 'type' => 'urls', 'max' => 0, 'limit' => 20, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '平台主页链接', 'label_en' => 'Same as', 'schema' => 'sameAs',
                'required' => [], 'recommended' => [self::KIND_STORE, self::KIND_FACTORY, self::KIND_SERVICE_CENTER],
                'hint_zh' => '地图、点评、黄页、自营商城的主页；本站域名与低质量链接会被自动剔除。',
            ],
            'platforms.map_url' => [
                'group' => 'platforms', 'type' => 'url', 'max' => 0, 'limit' => 0, 'floor' => 0, 'ceiling' => 0,
                'label_zh' => '地图详情链接', 'label_en' => 'Map link', 'schema' => 'hasMap',
                'required' => [], 'recommended' => [self::KIND_STORE], 'hint_zh' => '',
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public static function grouped(): array
    {
        $groups = [];
        foreach (self::facets() as $key => $facet) {
            $groups[$facet['group']][$key] = $facet;
        }

        return $groups;
    }

    /** @return list<string> */
    public static function kinds(): array
    {
        return [self::KIND_STORE, self::KIND_FACTORY, self::KIND_SERVICE_CENTER];
    }

    public static function isKind(string $kind): bool
    {
        return in_array($kind, self::kinds(), true);
    }

    /**
     * 闭世界输入过滤：只保留已声明分面，未声明键由 normalize() 判为 field_unknown。
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function facetsOnly(array $input): array
    {
        $facets = self::facets();
        $out = [];
        foreach ($input as $key => $value) {
            if (is_string($key) && isset($facets[$key])) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    public static function kindLabels(string $locale = 'zh'): array
    {
        $out = [];
        foreach (self::kinds() as $kind) {
            $out[$kind] = self::kindLabel($kind, $locale);
        }

        return $out;
    }

    /** @return string */
    public static function kindLabel(string $kind, string $locale = 'zh'): string
    {
        $labels = [
            self::KIND_STORE => ['zh' => '实体门店', 'en' => 'Store'],
            self::KIND_FACTORY => ['zh' => '工厂/基地', 'en' => 'Factory'],
            self::KIND_SERVICE_CENTER => ['zh' => '服务网点', 'en' => 'Service centre'],
        ];

        return $labels[$kind][str_starts_with($locale, 'zh') ? 'zh' : 'en'] ?? $kind;
    }

    /** @return list<string> */
    public static function defaultSchemaTypes(string $kind): array
    {
        return match ($kind) {
            self::KIND_STORE => ['LocalBusiness', 'Store'],
            self::KIND_FACTORY => ['Factory'],
            self::KIND_SERVICE_CENTER => ['LocalBusiness', 'ProfessionalService'],
            default => ['LocalBusiness'],
        };
    }

    /** 该分组核实的有效期（天），未知分组按 180 天兜底。 */
    public static function confirmTtl(string $group): int
    {
        return max(1, (int) (self::CONFIRM_TTL[$group] ?? 180));
    }

    /**
     * @return list<string>
     */
    public static function requiredFor(string $kind): array
    {
        return array_values(array_keys(array_filter(
            self::facets(),
            static fn (array $facet): bool => in_array($kind, $facet['required'], true)
        )));
    }

    /**
     * @return list<string>
     */
    public static function recommendedFor(string $kind): array
    {
        $required = self::requiredFor($kind);
        $out = [];
        foreach (self::facets() as $key => $facet) {
            if (in_array($key, $required, true)) {
                continue;
            }
            if (in_array($kind, $facet['recommended'], true)) {
                $out[] = $key;
            }
        }

        return $out;
    }

    /**
     * 表单输入 → 规范化档案。输入用「契约键 => 原始值」的扁平结构，列表类允许换行或数组。
     *
     * @param  array<string, mixed>  $input
     * @return array{profile: array<string, array<string, mixed>>, errors: array<string, string>, warnings: list<string>}
     */
    public static function normalize(string $kind, array $input): array
    {
        $facets = self::facets();
        $errors = [];
        $warnings = [];
        $profile = [];

        foreach (array_keys($input) as $key) {
            if (! is_string($key) || ! isset($facets[$key])) {
                $errors[(string) $key] = 'local_entity_field_unknown';
            }
        }

        foreach ($facets as $key => $facet) {
            if (! array_key_exists($key, $input)) {
                continue;
            }
            $raw = $input[$key];
            $value = self::coerce($facet, $raw, $errors, $key, $warnings);
            if ($value === null) {
                continue;
            }
            $profile[$facet['group']][$key] = $value;
        }

        if (! isset($profile['identity']['identity.name'])) {
            $errors['identity.name'] = 'local_entity_name_required';
        }
        if (($profile['location']['location.latitude'] ?? null) !== null
            && ($profile['location']['location.longitude'] ?? null) === null) {
            $warnings[] = 'local_entity_geo_incomplete';
            unset($profile['location']['location.latitude']);
        }
        if (($profile['location']['location.longitude'] ?? null) !== null
            && ($profile['location']['location.latitude'] ?? null) === null) {
            $warnings[] = 'local_entity_geo_incomplete';
            unset($profile['location']['location.longitude']);
        }

        if (($profile['coverage']['coverage.nationwide'] ?? false) === true
            && empty($profile['coverage']['coverage.areas'])) {
            $warnings[] = 'local_entity_nationwide_without_areas';
        }

        ksort($profile);
        foreach ($profile as $group => $fields) {
            ksort($fields);
            $profile[$group] = $fields;
        }

        return ['profile' => $profile, 'errors' => $errors, 'warnings' => array_values(array_unique($warnings))];
    }

    /**
     * @param  array<string, mixed>  $facet
     * @param  array<string, string>  $errors
     * @param  list<string>  $warnings
     */
    private static function coerce(array $facet, mixed $raw, array &$errors, string $key, array &$warnings): mixed
    {
        $type = $facet['type'];
        $empty = $raw === null || $raw === '' || $raw === [] || $raw === '0' && ! in_array($type, ['text', 'paragraph', 'text_list'], true);

        if ($type === 'bool') {
            $on = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;

            return $on ? true : null;
        }
        if ($empty) {
            return null;
        }

        switch ($type) {
            case 'text':
                $value = LocalEntityValues::text($raw, $facet['max']);
                break;
            case 'paragraph':
                $value = LocalEntityValues::paragraph($raw, $facet['max']);
                break;
            case 'date':
                $value = LocalEntityValues::date($raw);
                break;
            case 'lat':
                $value = LocalEntityValues::latitude($raw);
                break;
            case 'lng':
                $value = LocalEntityValues::longitude($raw);
                break;
            case 'int':
                $value = LocalEntityValues::integer($raw, $facet['floor'], $facet['ceiling']);
                break;
            case 'phone':
                $value = LocalEntityValues::phone($raw);
                break;
            case 'phones':
                $value = LocalEntityValues::phones(self::listInput($raw));
                break;
            case 'email':
                $value = LocalEntityValues::email($raw);
                break;
            case 'url':
                $value = LocalEntityValues::url($raw);
                break;
            case 'urls':
                $value = LocalEntityValues::urls(self::listInput($raw));
                break;
            case 'areas':
            case 'text_list':
                $value = LocalEntityValues::textList(self::listInput($raw), $facet['max'], $facet['limit']);
                break;
            case 'schema_types':
                $value = LocalEntityValues::whiteList(self::listInput($raw), self::SCHEMA_TYPES, $facet['limit']);
                break;
            case 'hours':
                $result = LocalEntityValues::openingHours(self::rowsInput($raw));
                foreach ($result['errors'] as $error) {
                    $errors[$key] = $error;
                }
                $value = $result['spec'] === [] ? null : $result['spec'];
                break;
            default:
                $value = null;
        }

        if ($value === null || $value === []) {
            if (! isset($errors[$key])) {
                $errors[$key] = 'local_entity_field_invalid';
            }

            return null;
        }

        return $value;
    }

    /** @return list<mixed> */
    private static function listInput(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values($raw);
        }
        $text = trim((string) $raw);
        if ($text === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,;、]+/u', $text) ?: []),
            static fn (string $item): bool => $item !== ''));
    }

    /** @return list<mixed> */
    private static function rowsInput(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }
        $rows = [];
        foreach ($raw as $row) {
            if (is_array($row)) {
                $days = $row['days'] ?? $row['day'] ?? [];
                $rows[] = ['days' => self::listInput($days), 'opens' => $row['opens'] ?? '', 'closes' => $row['closes'] ?? ''];
            }
        }

        return $rows;
    }

    /**
     * 完整度评分：必填权重 3，推荐权重 1。
     *
     * @param  array<string, array<string, mixed>>  $profile
     * @return array{score:int, missing_required:list<string>, missing_recommended:list<string>}
     */
    public static function completeness(string $kind, array $profile): array
    {
        $present = [];
        foreach ($profile as $fields) {
            foreach (array_keys((array) $fields) as $key) {
                $present[] = (string) $key;
            }
        }
        $required = self::requiredFor($kind);
        $missingRequired = [];
        foreach ($required as $key) {
            if (! in_array($key, $present, true)) {
                $missingRequired[] = $key;
            }
        }
        $recommended = self::recommendedFor($kind);
        $missingRecommended = array_values(array_filter($recommended,
            static fn (string $key): bool => ! in_array($key, $present, true)));

        // 分母固定为该类型的满分口径（必填 3、推荐 1），否则必填填满会因推荐全缺而显示 0 分。
        $total = 3 * count($required) + count($recommended);
        $gained = 3 * (count($required) - count($missingRequired)) + count($recommended) - count($missingRecommended);
        $score = $total === 0 ? 100 : (int) round(100 * $gained / $total);

        return [
            'score' => max(0, min(100, $score)),
            'missing_required' => $missingRequired,
            'missing_recommended' => $missingRecommended,
        ];
    }

    /** @param  array<string, mixed>  $facet */
    public static function label(array $facet, string $locale = 'zh'): string
    {
        return str_starts_with($locale, 'zh') ? (string) $facet['label_zh'] : (string) $facet['label_en'];
    }
}
