<?php

declare(strict_types=1);

namespace Tests\Unit\Services\GeoDiagnosis;

use App\Services\GeoFlow\GeoDiagnosis\GeoDiagnosisRecommendationEngine;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GeoDiagnosisRecommendationEngineTest extends TestCase
{
    private GeoDiagnosisRecommendationEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new GeoDiagnosisRecommendationEngine();
    }

    #[Test]
    public function it_assigns_p0_to_high_severity_recommendations(): void
    {
        $checkOutputs = [
            [
                'finding' => ['id' => 'CS-01', 'title' => 'H1 check', 'description' => '', 'severity' => 'high', 'dimension' => 'content_structure'],
                'recommendation' => [
                    'id' => 'CS-01',
                    'title' => 'Fix H1',
                    'description' => 'Add exactly one H1',
                    'impact_score' => 5,
                    'severity' => 'high',
                    'fix_guide' => 'Add H1 tag',
                    'auto_fixable' => false,
                ],
            ],
        ];

        $result = $this->engine->compile($checkOutputs);

        $this->assertCount(1, $result['recommendations']);
        $this->assertSame('p0', $result['recommendations'][0]['priority_tier']);
        $this->assertSame('立即优化', $result['recommendations'][0]['priority_label']);
        $this->assertCount(1, $result['priority_tiers']['p0']);
        $this->assertCount(0, $result['priority_tiers']['p1']);
        $this->assertCount(0, $result['priority_tiers']['p2']);
    }

    #[Test]
    public function it_assigns_p0_to_high_impact_score(): void
    {
        $checkOutputs = [
            [
                'finding' => ['id' => 'TG-01', 'title' => 'llms.txt', 'description' => '', 'severity' => 'medium', 'dimension' => 'technical_geo'],
                'recommendation' => [
                    'id' => 'TG-01',
                    'title' => 'Add llms.txt',
                    'description' => 'Create llms.txt',
                    'impact_score' => 9,
                    'severity' => 'medium',
                    'fix_guide' => 'Create file',
                    'auto_fixable' => true,
                ],
            ],
        ];

        $result = $this->engine->compile($checkOutputs);

        $this->assertSame('p0', $result['recommendations'][0]['priority_tier']);
    }

    #[Test]
    public function it_assigns_p1_to_medium_severity(): void
    {
        $checkOutputs = [
            [
                'finding' => ['id' => 'CS-02', 'title' => 'Heading hierarchy', 'description' => '', 'severity' => 'medium', 'dimension' => 'content_structure'],
                'recommendation' => [
                    'id' => 'CS-02',
                    'title' => 'Fix hierarchy',
                    'description' => 'No heading jumps',
                    'impact_score' => 4,
                    'severity' => 'medium',
                    'fix_guide' => 'Fix headings',
                    'auto_fixable' => false,
                ],
            ],
        ];

        $result = $this->engine->compile($checkOutputs);

        $this->assertSame('p1', $result['recommendations'][0]['priority_tier']);
        $this->assertSame('近期优化', $result['recommendations'][0]['priority_label']);
    }

    #[Test]
    public function it_assigns_p1_to_moderate_impact_score(): void
    {
        $checkOutputs = [
            [
                'finding' => ['id' => 'TG-02', 'title' => 'Schema.org', 'description' => '', 'severity' => 'low', 'dimension' => 'technical_geo'],
                'recommendation' => [
                    'id' => 'TG-02',
                    'title' => 'Add schema',
                    'description' => 'Add JSON-LD',
                    'impact_score' => 6,
                    'severity' => 'low',
                    'fix_guide' => 'Add schema markup',
                    'auto_fixable' => false,
                ],
            ],
        ];

        $result = $this->engine->compile($checkOutputs);

        $this->assertSame('p1', $result['recommendations'][0]['priority_tier']);
    }

    #[Test]
    public function it_assigns_p2_to_low_severity_low_impact(): void
    {
        $checkOutputs = [
            [
                'finding' => ['id' => 'TG-03', 'title' => 'Canonical', 'description' => '', 'severity' => 'low', 'dimension' => 'technical_geo'],
                'recommendation' => [
                    'id' => 'TG-03',
                    'title' => 'Fix canonical',
                    'description' => 'Add canonical link',
                    'impact_score' => 3,
                    'severity' => 'low',
                    'fix_guide' => 'Add link',
                    'auto_fixable' => true,
                ],
            ],
        ];

        $result = $this->engine->compile($checkOutputs);

        $this->assertSame('p2', $result['recommendations'][0]['priority_tier']);
        $this->assertSame('可选优化', $result['recommendations'][0]['priority_label']);
    }

    #[Test]
    public function it_sorts_recommendations_by_tier_then_impact(): void
    {
        $checkOutputs = [
            [
                'finding' => ['id' => 'A', 'title' => 'A', 'description' => '', 'severity' => 'low', 'dimension' => 'content_structure'],
                'recommendation' => ['id' => 'A', 'title' => 'Low impact P2', 'description' => '', 'impact_score' => 2, 'severity' => 'low', 'fix_guide' => '', 'auto_fixable' => false],
            ],
            [
                'finding' => ['id' => 'B', 'title' => 'B', 'description' => '', 'severity' => 'high', 'dimension' => 'content_structure'],
                'recommendation' => ['id' => 'B', 'title' => 'High severity P0', 'description' => '', 'impact_score' => 5, 'severity' => 'high', 'fix_guide' => '', 'auto_fixable' => false],
            ],
            [
                'finding' => ['id' => 'C', 'title' => 'C', 'description' => '', 'severity' => 'medium', 'dimension' => 'content_structure'],
                'recommendation' => ['id' => 'C', 'title' => 'Medium severity P1', 'description' => '', 'impact_score' => 6, 'severity' => 'medium', 'fix_guide' => '', 'auto_fixable' => false],
            ],
            [
                'finding' => ['id' => 'D', 'title' => 'D', 'description' => '', 'severity' => 'high', 'dimension' => 'content_structure'],
                'recommendation' => ['id' => 'D', 'title' => 'High impact P0', 'description' => '', 'impact_score' => 9, 'severity' => 'high', 'fix_guide' => '', 'auto_fixable' => false],
            ],
        ];

        $result = $this->engine->compile($checkOutputs);

        // P0 items first (sorted by impact desc), then P1, then P2
        $this->assertSame('D', $result['recommendations'][0]['id']); // P0, impact 9
        $this->assertSame('B', $result['recommendations'][1]['id']); // P0, impact 5
        $this->assertSame('C', $result['recommendations'][2]['id']); // P1
        $this->assertSame('A', $result['recommendations'][3]['id']); // P2
    }

    #[Test]
    public function it_groups_recommendations_into_priority_tiers(): void
    {
        $checkOutputs = [
            [
                'finding' => ['id' => 'A', 'title' => 'A', 'description' => '', 'severity' => 'high', 'dimension' => 'content_structure'],
                'recommendation' => ['id' => 'A', 'title' => 'P0 item', 'description' => '', 'impact_score' => 8, 'severity' => 'high', 'fix_guide' => '', 'auto_fixable' => false],
            ],
            [
                'finding' => ['id' => 'B', 'title' => 'B', 'description' => '', 'severity' => 'medium', 'dimension' => 'content_structure'],
                'recommendation' => ['id' => 'B', 'title' => 'P1 item', 'description' => '', 'impact_score' => 5, 'severity' => 'medium', 'fix_guide' => '', 'auto_fixable' => false],
            ],
            [
                'finding' => ['id' => 'C', 'title' => 'C', 'description' => '', 'severity' => 'low', 'dimension' => 'content_structure'],
                'recommendation' => ['id' => 'C', 'title' => 'P2 item', 'description' => '', 'impact_score' => 2, 'severity' => 'low', 'fix_guide' => '', 'auto_fixable' => false],
            ],
        ];

        $result = $this->engine->compile($checkOutputs);

        $this->assertCount(1, $result['priority_tiers']['p0']);
        $this->assertCount(1, $result['priority_tiers']['p1']);
        $this->assertCount(1, $result['priority_tiers']['p2']);
        $this->assertSame('A', $result['priority_tiers']['p0'][0]['id']);
        $this->assertSame('B', $result['priority_tiers']['p1'][0]['id']);
        $this->assertSame('C', $result['priority_tiers']['p2'][0]['id']);
    }

    #[Test]
    public function it_handles_null_recommendations(): void
    {
        $checkOutputs = [
            [
                'finding' => ['id' => 'CS-01', 'title' => 'Passed check', 'description' => '', 'severity' => 'low', 'dimension' => 'content_structure'],
                'recommendation' => null,
            ],
        ];

        $result = $this->engine->compile($checkOutputs);

        $this->assertCount(1, $result['findings']);
        $this->assertCount(0, $result['recommendations']);
        $this->assertCount(0, $result['priority_tiers']['p0']);
        $this->assertCount(0, $result['priority_tiers']['p1']);
        $this->assertCount(0, $result['priority_tiers']['p2']);
    }

    #[Test]
    public function it_always_includes_all_three_tier_keys(): void
    {
        $result = $this->engine->compile([]);

        $this->assertArrayHasKey('priority_tiers', $result);
        $this->assertArrayHasKey('p0', $result['priority_tiers']);
        $this->assertArrayHasKey('p1', $result['priority_tiers']);
        $this->assertArrayHasKey('p2', $result['priority_tiers']);
    }
}
