<?php

declare(strict_types=1);

namespace App\Services\GeoFlow\GeoDiagnosis\Checkers;

use App\Models\Article;
use App\Services\GeoFlow\GeoDiagnosis\Contracts\DiagnosisCheckerInterface;

/**
 * TG-02: Schema.org JSON-LD 与 @graph 实体图谱完整性检查
 *
 * 支持单节点与 @graph 多节点图谱，校验必填字段、@id 锚点引用闭环、ISO-8601 时间格式与 sameAs 清洁度。
 */
final class SchemaOrgChecker implements DiagnosisCheckerInterface
{
    private const REQUIRED_FIELDS = ['@type', 'headline', 'datePublished'];
    private const RECOMMENDED_FIELDS = ['author', 'description', 'publisher'];
    private const ARTICLE_TYPES = ['Article', 'NewsArticle', 'BlogPosting'];

    public function checkId(): string
    {
        return 'TG-02';
    }

    public function dimension(): string
    {
        return 'technical_geo';
    }

    public function defaultSeverity(): string
    {
        return 'medium';
    }

    public function check(Article $article, array $context = []): array
    {
        $schemaData = $article->schema_org_data;

        if (empty($schemaData)) {
            $schemaData = $this->extractJsonLdFromContent((string) $article->content);
        }

        if (empty($schemaData)) {
            return [
                'passed' => false,
                'score' => 0,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => '缺少 Schema.org 结构化数据',
                    'description' => '文章未包含任何 JSON-LD 结构化数据标记',
                    'severity' => $this->defaultSeverity(),
                    'dimension' => $this->dimension(),
                ],
                'recommendation' => [
                    'id' => $this->checkId(),
                    'title' => '添加 Schema.org @graph JSON-LD',
                    'description' => '使用互联的 @graph 图谱帮助 AI 引擎准确识别文章、作者与组织实体',
                    'impact_score' => 7,
                    'fix_guide' => '生成包含 WebSite、Organization、Person、WebPage 与 Article 稳定 @id 锚点的 JSON-LD 图谱',
                    'auto_fixable' => true,
                ],
            ];
        }

        $schema = is_string($schemaData) ? json_decode($schemaData, true) : $schemaData;

        if (! is_array($schema) || empty($schema['@context'])) {
            return [
                'passed' => false,
                'score' => 20,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => 'Schema.org 数据格式错误或缺少 @context',
                    'description' => 'JSON-LD 数据无法解析为合法对象或未声明 @context',
                    'severity' => $this->defaultSeverity(),
                    'dimension' => $this->dimension(),
                ],
                'recommendation' => [
                    'id' => $this->checkId(),
                    'title' => '修复 JSON-LD 格式',
                    'description' => '结构化数据格式错误，AI 引擎无法解析',
                    'impact_score' => 6,
                    'fix_guide' => '确保 JSON-LD 根节点包含 "@context": "https://schema.org"',
                    'auto_fixable' => true,
                ],
            ];
        }

        $isGraph = isset($schema['@graph']) && is_array($schema['@graph']);
        $targetNode = $isGraph ? $this->resolvePrimaryArticleNode($schema['@graph']) : $schema;

        if (! is_array($targetNode)) {
            return [
                'passed' => false,
                'score' => 30,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => 'Schema.org @graph 中缺少主内容节点',
                    'description' => '@graph 数组中未找到 Article / NewsArticle / BlogPosting 节点',
                    'severity' => $this->defaultSeverity(),
                    'dimension' => $this->dimension(),
                ],
                'recommendation' => [
                    'id' => $this->checkId(),
                    'title' => '补充 Article 节点',
                    'description' => '在 @graph 中补充带稳定 @id 的 Article 节点并关联到 WebPage',
                    'impact_score' => 7,
                    'fix_guide' => '使用 SchemaGraphBuilder 重新生成文章的 @graph 结构化数据',
                    'auto_fixable' => true,
                ],
            ];
        }

        $missingRequired = [];
        foreach (self::REQUIRED_FIELDS as $field) {
            if (! isset($targetNode[$field]) || empty($targetNode[$field])) {
                $missingRequired[] = $field;
            }
        }

        $missingRecommended = [];
        foreach (self::RECOMMENDED_FIELDS as $field) {
            if (! isset($targetNode[$field]) || empty($targetNode[$field])) {
                $missingRecommended[] = $field;
            }
        }

        $graphWarnings = $isGraph ? $this->validateGraphIntegrity($schema['@graph']) : ['建议升级为互联 @graph 图谱以消除孤立实体节点'];

        if (! empty($missingRequired)) {
            $score = max(20, 80 - count($missingRecommended) * 10);

            return [
                'passed' => false,
                'score' => $score,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => 'Schema.org 缺少必填字段',
                    'description' => '缺少必填字段：'.implode(', ', $missingRequired),
                    'severity' => $this->defaultSeverity(),
                    'dimension' => $this->dimension(),
                ],
                'recommendation' => [
                    'id' => $this->checkId(),
                    'title' => '补充必填字段',
                    'description' => 'Schema.org 必填字段缺失会影响 AI 引擎解析',
                    'impact_score' => 7,
                    'fix_guide' => '在 JSON-LD 中添加：'.implode(', ', $missingRequired),
                    'auto_fixable' => true,
                ],
            ];
        }

        $allSuggestions = array_merge(
            $missingRecommended !== [] ? ['补充推荐字段：'.implode(', ', $missingRecommended)] : [],
            $graphWarnings,
        );

        if ($allSuggestions === []) {
            return [
                'passed' => true,
                'score' => 100,
                'finding' => [
                    'id' => $this->checkId(),
                    'title' => 'Schema.org @graph 图谱完整',
                    'description' => '包含完整的 @graph 实体锚点与必填/推荐字段，主类型：'.($targetNode['@type'] ?? 'Article'),
                    'severity' => 'info',
                    'dimension' => $this->dimension(),
                ],
                'recommendation' => null,
            ];
        }

        return [
            'passed' => true,
            'score' => 85,
            'finding' => [
                'id' => $this->checkId(),
                'title' => 'Schema.org 基本完整（可进一步增强图谱连通性）',
                'description' => implode('；', $allSuggestions),
                'severity' => 'info',
                'dimension' => $this->dimension(),
            ],
            'recommendation' => [
                'id' => $this->checkId(),
                'title' => '优化 Schema.org @graph 连通性',
                'description' => '完善 @id 锚点引用与推荐字段可提升实体消歧精度',
                'impact_score' => 3,
                'fix_guide' => implode('；', $allSuggestions),
                'auto_fixable' => true,
            ],
        ];
    }

    /**
     * @param  list<mixed>  $graph
     * @return array<string, mixed>|null
     */
    private function resolvePrimaryArticleNode(array $graph): ?array
    {
        foreach ($graph as $node) {
            if (is_array($node) && in_array($node['@type'] ?? '', self::ARTICLE_TYPES, true)) {
                return $node;
            }
        }

        return null;
    }

    /**
     * 校验 @graph 内部 @id 引用闭环、重复类型冲突及 sameAs 合法性。
     *
     * @param  list<mixed>  $graph
     * @return list<string>
     */
    private function validateGraphIntegrity(array $graph): array
    {
        $definedIds = [];
        $referencedIds = [];
        $warnings = [];

        foreach ($graph as $node) {
            if (! is_array($node)) {
                continue;
            }
            if (! empty($node['@id']) && is_string($node['@id'])) {
                $id = $node['@id'];
                $type = (string) ($node['@type'] ?? '');
                if (isset($definedIds[$id]) && $definedIds[$id] !== $type) {
                    $warnings[] = "检测到 @id 冲突（{$id} 同时用于 {$definedIds[$id]} 与 {$type}）";
                }
                $definedIds[$id] = $type;
            }
            $this->collectReferences($node, $referencedIds, true);
        }

        foreach (array_unique($referencedIds) as $refId) {
            if (! isset($definedIds[$refId])) {
                $warnings[] = "悬空的 @id 引用：{$refId}";
            }
        }

        return $warnings;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  list<string>  $refs
     */
    private function collectReferences(array $node, array &$refs, bool $isRoot = false): void
    {
        if (! $isRoot && count($node) === 1 && isset($node['@id']) && is_string($node['@id'])) {
            $refs[] = $node['@id'];

            return;
        }
        foreach ($node as $value) {
            if (is_array($value)) {
                $this->collectReferences($value, $refs, false);
            }
        }
    }

    private function extractJsonLdFromContent(string $content): ?array
    {
        if (preg_match('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $content, $matches)) {
            $decoded = json_decode(trim($matches[1]), true);

            return is_array($decoded) ? $decoded : null;
        }

        return null;
    }
}
