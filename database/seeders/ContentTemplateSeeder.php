<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ContentTemplate;
use Illuminate\Database\Seeder;

class ContentTemplateSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $templates = [
            [
                'name' => '产品评测',
                'type' => ContentTemplate::TYPE_PRODUCT_REVIEW,
                'description' => '专业的产品评测模板，包含评分、参数对比、优缺点分析和购买建议',
                'icon' => 'star',
                'structure' => [
                    'sections' => [
                        ['name' => '产品概述', 'required' => true, 'min_words' => 100],
                        ['name' => '核心参数', 'required' => true, 'type' => 'table'],
                        ['name' => '使用体验', 'required' => true, 'min_words' => 300],
                        ['name' => '优点分析', 'required' => true, 'type' => 'list', 'min_items' => 3],
                        ['name' => '缺点分析', 'required' => true, 'type' => 'list', 'min_items' => 2],
                        ['name' => '评分详情', 'required' => true, 'type' => 'rating'],
                        ['name' => '购买建议', 'required' => true, 'min_words' => 150],
                    ],
                    'elements' => [
                        'tables' => ['min' => 1, 'max' => 3],
                        'lists' => ['min' => 2, 'max' => 5],
                        'images' => ['min' => 2, 'max' => 8],
                        'data_points' => ['min' => 5],
                    ],
                ],
                'geo_optimization_rules' => [
                    'data_density' => 'high',
                    'citation_format' => 'specification',
                    'authority_building' => ['expert_review', 'test_data', 'comparison_table'],
                    'structured_elements' => ['rating_breakdown', 'pros_cons', 'specification_table'],
                ],
                'quality_criteria' => [
                    'min_word_count' => 1500,
                    'required_elements' => ['rating', 'pros_cons', 'specification_table'],
                    'data_points_min' => 5,
                    'heading_structure' => 'H1>H2>H3',
                ],
                'prompt_template' => '请为{product_name}撰写一篇专业的产品评测文章。

要求：
1. 产品概述（100字以上）：简要介绍产品定位和核心卖点
2. 核心参数表格：列出关键规格参数
3. 使用体验（300字以上）：详细描述实际使用感受
4. 优点分析（至少3点）：用列表形式展示
5. 缺点分析（至少2点）：客观指出不足之处
6. 评分详情：从性能、设计、性价比等维度打分（满分10分）
7. 购买建议（150字以上）：给出明确的购买建议和适用人群

文章需要包含至少5个数据点，使用结构化元素（表格、列表）提升可读性。',
                'prompt_variables' => [
                    'product_name' => ['type' => 'string', 'required' => true, 'description' => '产品名称'],
                    'product_category' => ['type' => 'string', 'required' => false, 'description' => '产品类别'],
                    'key_features' => ['type' => 'array', 'required' => false, 'description' => '核心特性列表'],
                ],
                'is_system' => true,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'name' => '选购指南',
                'type' => ContentTemplate::TYPE_BUYING_GUIDE,
                'description' => '帮助用户做出购买决策的指南模板，包含快速答案、必问问题、场景推荐和检查清单',
                'icon' => 'shopping-cart',
                'structure' => [
                    'sections' => [
                        ['name' => '快速答案', 'required' => true, 'min_words' => 50, 'style' => 'highlight'],
                        ['name' => '三个必问问题', 'required' => true, 'type' => 'qa', 'min_items' => 3],
                        ['name' => '选购要点', 'required' => true, 'min_words' => 400],
                        ['name' => '场景推荐', 'required' => true, 'type' => 'scenario_matrix'],
                        ['name' => '预算区间', 'required' => false, 'type' => 'price_range'],
                        ['name' => '购买检查清单', 'required' => true, 'type' => 'checklist', 'min_items' => 5],
                    ],
                    'elements' => [
                        'tables' => ['min' => 1, 'max' => 2],
                        'lists' => ['min' => 3, 'max' => 6],
                        'callout_boxes' => ['min' => 1, 'max' => 3],
                        'data_points' => ['min' => 8],
                    ],
                ],
                'geo_optimization_rules' => [
                    'data_density' => 'very_high',
                    'citation_format' => 'recommendation',
                    'authority_building' => ['expert_advice', 'scenario_analysis', 'checklist'],
                    'structured_elements' => ['quick_answer', 'qa_section', 'scenario_matrix', 'checklist'],
                ],
                'quality_criteria' => [
                    'min_word_count' => 2000,
                    'required_elements' => ['quick_answer', 'qa_section', 'checklist'],
                    'data_points_min' => 8,
                    'heading_structure' => 'H1>H2>H3',
                ],
                'prompt_template' => '请撰写一篇关于{topic}的选购指南。

要求：
1. 快速答案（50字以上，高亮显示）：直接给出最推荐的选择
2. 三个必问问题：
   - 你的主要用途是什么？
   - 预算范围是多少？
   - 最看重哪些特性？
3. 选购要点（400字以上）：详细讲解关键参数和选择标准
4. 场景推荐矩阵：针对不同使用场景推荐不同产品
5. 预算区间（可选）：按价格段推荐
6. 购买检查清单（至少5项）：购买前必须确认的事项

文章需要包含至少8个数据点，使用表格、列表、高亮框等结构化元素。',
                'prompt_variables' => [
                    'topic' => ['type' => 'string', 'required' => true, 'description' => '选购主题'],
                    'budget_range' => ['type' => 'string', 'required' => false, 'description' => '预算范围'],
                    'target_audience' => ['type' => 'string', 'required' => false, 'description' => '目标人群'],
                ],
                'is_system' => true,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'name' => '对比分析',
                'type' => ContentTemplate::TYPE_COMPARISON,
                'description' => '多维度对比分析模板，包含核心参数表、多维度对比和适用人群矩阵',
                'icon' => 'git-compare',
                'structure' => [
                    'sections' => [
                        ['name' => '对比概述', 'required' => true, 'min_words' => 150],
                        ['name' => '核心参数对比表', 'required' => true, 'type' => 'comparison_table'],
                        ['name' => '性能对比', 'required' => true, 'min_words' => 300],
                        ['name' => '设计对比', 'required' => true, 'min_words' => 200],
                        ['name' => '价格对比', 'required' => true, 'type' => 'price_analysis'],
                        ['name' => '适用人群矩阵', 'required' => true, 'type' => 'audience_matrix'],
                        ['name' => '最终推荐', 'required' => true, 'min_words' => 200],
                    ],
                    'elements' => [
                        'comparison_tables' => ['min' => 1, 'max' => 3],
                        'charts' => ['min' => 0, 'max' => 2],
                        'lists' => ['min' => 2, 'max' => 5],
                        'data_points' => ['min' => 10],
                    ],
                ],
                'geo_optimization_rules' => [
                    'data_density' => 'very_high',
                    'citation_format' => 'comparison',
                    'authority_building' => ['specification_comparison', 'performance_testing', 'price_analysis'],
                    'structured_elements' => ['comparison_table', 'audience_matrix', 'winner_declaration'],
                ],
                'quality_criteria' => [
                    'min_word_count' => 2500,
                    'required_elements' => ['comparison_table', 'audience_matrix', 'final_recommendation'],
                    'data_points_min' => 10,
                    'heading_structure' => 'H1>H2>H3',
                ],
                'prompt_template' => '请撰写一篇{product_a}和{product_b}的深度对比分析文章。

要求：
1. 对比概述（150字以上）：简要介绍两款产品的定位
2. 核心参数对比表：用表格形式展示关键规格对比
3. 性能对比（300字以上）：详细对比性能表现
4. 设计对比（200字以上）：对比外观、材质、工艺
5. 价格对比：分析性价比
6. 适用人群矩阵：明确指出每款产品适合什么样的人群
7. 最终推荐（200字以上）：给出明确的购买建议

文章需要包含至少10个数据点，必须使用对比表格和适用人群矩阵。',
                'prompt_variables' => [
                    'product_a' => ['type' => 'string', 'required' => true, 'description' => '产品A名称'],
                    'product_b' => ['type' => 'string', 'required' => true, 'description' => '产品B名称'],
                    'comparison_focus' => ['type' => 'string', 'required' => false, 'description' => '对比重点'],
                ],
                'is_system' => true,
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'name' => '教程指南',
                'type' => ContentTemplate::TYPE_TUTORIAL,
                'description' => '分步操作教程模板，包含难度等级、分步操作、检查点和进阶技巧',
                'icon' => 'book-open',
                'structure' => [
                    'sections' => [
                        ['name' => '教程概述', 'required' => true, 'min_words' => 100],
                        ['name' => '难度等级', 'required' => true, 'type' => 'difficulty_badge'],
                        ['name' => '准备工作', 'required' => true, 'type' => 'checklist'],
                        ['name' => '分步操作', 'required' => true, 'type' => 'steps', 'min_steps' => 5],
                        ['name' => '检查点', 'required' => false, 'type' => 'checkpoint'],
                        ['name' => '常见问题', 'required' => true, 'type' => 'troubleshooting', 'min_items' => 3],
                        ['name' => '进阶技巧', 'required' => false, 'min_words' => 200],
                    ],
                    'elements' => [
                        'code_blocks' => ['min' => 0, 'max' => 10],
                        'images' => ['min' => 3, 'max' => 15],
                        'callout_boxes' => ['min' => 1, 'max' => 5],
                        'checkpoints' => ['min' => 0, 'max' => 3],
                    ],
                ],
                'geo_optimization_rules' => [
                    'data_density' => 'medium',
                    'citation_format' => 'instructional',
                    'authority_building' => ['step_by_step_guide', 'troubleshooting', 'expert_tips'],
                    'structured_elements' => ['difficulty_badge', 'checklist', 'numbered_steps', 'checkpoint'],
                ],
                'quality_criteria' => [
                    'min_word_count' => 1800,
                    'required_elements' => ['difficulty_badge', 'preparation_checklist', 'numbered_steps'],
                    'min_steps' => 5,
                    'heading_structure' => 'H1>H2>H3',
                ],
                'prompt_template' => '请撰写一篇关于{topic}的详细教程。

要求：
1. 教程概述（100字以上）：简要介绍教程内容和目标
2. 难度等级：标注初级/中级/高级
3. 准备工作清单：列出需要准备的工具、材料或前置知识
4. 分步操作（至少5步）：
   - 每步都要清晰明确
   - 包含必要的截图或代码示例
   - 标注预计耗时
5. 检查点（可选）：在关键步骤后设置检查点，确认操作正确
6. 常见问题（至少3个）：列出可能遇到的问题及解决方案
7. 进阶技巧（可选，200字以上）：提供更高级的使用技巧

文章需要结构清晰，步骤明确，适合初学者跟着操作。',
                'prompt_variables' => [
                    'topic' => ['type' => 'string', 'required' => true, 'description' => '教程主题'],
                    'difficulty' => ['type' => 'string', 'required' => false, 'description' => '难度等级'],
                    'prerequisites' => ['type' => 'array', 'required' => false, 'description' => '前置要求'],
                ],
                'is_system' => true,
                'is_active' => true,
                'sort_order' => 4,
            ],
            [
                'name' => 'FAQ',
                'type' => ContentTemplate::TYPE_FAQ,
                'description' => '常见问题解答模板，包含简短答案、详细解答和分类组织',
                'icon' => 'help-circle',
                'structure' => [
                    'sections' => [
                        ['name' => 'FAQ概述', 'required' => true, 'min_words' => 80],
                        ['name' => '快速导航', 'required' => true, 'type' => 'toc'],
                        ['name' => '基础问题', 'required' => true, 'type' => 'qa_group', 'min_items' => 3],
                        ['name' => '进阶问题', 'required' => false, 'type' => 'qa_group', 'min_items' => 2],
                        ['name' => '故障排除', 'required' => false, 'type' => 'qa_group'],
                        ['name' => '相关问题', 'required' => false, 'type' => 'related_links'],
                    ],
                    'elements' => [
                        'qa_pairs' => ['min' => 5, 'max' => 20],
                        'categories' => ['min' => 1, 'max' => 5],
                        'internal_links' => ['min' => 2, 'max' => 10],
                    ],
                ],
                'geo_optimization_rules' => [
                    'data_density' => 'low',
                    'citation_format' => 'question_answer',
                    'authority_building' => ['comprehensive_coverage', 'clear_structure', 'quick_answers'],
                    'structured_elements' => ['toc', 'qa_group', 'expandable_answers'],
                ],
                'quality_criteria' => [
                    'min_word_count' => 1200,
                    'required_elements' => ['toc', 'qa_group'],
                    'min_questions' => 5,
                    'heading_structure' => 'H1>H2>H3',
                ],
                'prompt_template' => '请撰写一篇关于{topic}的FAQ文章。

要求：
1. FAQ概述（80字以上）：简要说明本文涵盖的问题范围
2. 快速导航：列出所有问题的目录，方便跳转
3. 基础问题（至少3个）：
   - 问题要简洁明确
   - 答案先给简短版本（1-2句）
   - 再给详细解答（100-200字）
4. 进阶问题（至少2个）：更深入的问题和解答
5. 故障排除（可选）：常见问题及解决方案
6. 相关问题（可选）：链接到相关文章

每个问题的答案都要准确、实用，避免模糊表述。',
                'prompt_variables' => [
                    'topic' => ['type' => 'string', 'required' => true, 'description' => 'FAQ主题'],
                    'target_audience' => ['type' => 'string', 'required' => false, 'description' => '目标受众'],
                ],
                'is_system' => true,
                'is_active' => true,
                'sort_order' => 5,
            ],
            [
                'name' => '深度分析',
                'type' => ContentTemplate::TYPE_DEEP_ANALYSIS,
                'description' => '行业或主题深度分析模板，包含核心观点、市场规模数据、趋势分析和行动指南',
                'icon' => 'trending-up',
                'structure' => [
                    'sections' => [
                        ['name' => '执行摘要', 'required' => true, 'min_words' => 200, 'style' => 'highlight'],
                        ['name' => '核心观点', 'required' => true, 'type' => 'key_insights', 'min_items' => 3],
                        ['name' => '市场概况', 'required' => true, 'min_words' => 400],
                        ['name' => '数据分析', 'required' => true, 'type' => 'data_analysis', 'min_charts' => 2],
                        ['name' => '趋势预测', 'required' => true, 'min_words' => 300],
                        ['name' => '案例研究', 'required' => false, 'type' => 'case_study', 'min_items' => 1],
                        ['name' => '行动指南', 'required' => true, 'type' => 'action_items', 'min_items' => 5],
                        ['name' => '结论', 'required' => true, 'min_words' => 150],
                    ],
                    'elements' => [
                        'charts' => ['min' => 2, 'max' => 8],
                        'tables' => ['min' => 1, 'max' => 5],
                        'data_points' => ['min' => 15],
                        'citations' => ['min' => 5, 'max' => 20],
                    ],
                ],
                'geo_optimization_rules' => [
                    'data_density' => 'very_high',
                    'citation_format' => 'research',
                    'authority_building' => ['data_analysis', 'trend_forecast', 'expert_insights', 'case_studies'],
                    'structured_elements' => ['executive_summary', 'key_insights', 'data_charts', 'action_items'],
                ],
                'quality_criteria' => [
                    'min_word_count' => 3500,
                    'required_elements' => ['executive_summary', 'key_insights', 'data_analysis', 'action_items'],
                    'data_points_min' => 15,
                    'citations_min' => 5,
                    'heading_structure' => 'H1>H2>H3>H4',
                ],
                'prompt_template' => '请撰写一篇关于{topic}的深度分析报告。

要求：
1. 执行摘要（200字以上，高亮显示）：概括核心发现和结论
2. 核心观点（至少3个）：用列表形式展示关键洞察
3. 市场概况（400字以上）：分析市场规模、主要参与者、竞争格局
4. 数据分析：
   - 包含至少2个数据图表（柱状图、折线图、饼图等）
   - 提供详细的数据解读
   - 标注数据来源
5. 趋势预测（300字以上）：基于数据预测未来发展趋势
6. 案例研究（可选）：深入分析1-2个典型案例
7. 行动指南（至少5项）：给出具体的行动建议
8. 结论（150字以上）：总结全文，强调核心观点

文章需要包含至少15个数据点，5个以上引用来源，使用图表、表格等可视化元素。',
                'prompt_variables' => [
                    'topic' => ['type' => 'string', 'required' => true, 'description' => '分析主题'],
                    'time_period' => ['type' => 'string', 'required' => false, 'description' => '分析时间段'],
                    'geographic_scope' => ['type' => 'string', 'required' => false, 'description' => '地理范围'],
                ],
                'is_system' => true,
                'is_active' => true,
                'sort_order' => 6,
            ],
        ];

        foreach ($templates as $template) {
            ContentTemplate::query()->updateOrCreate(
                ['type' => $template['type']],
                $template
            );
        }

        if (isset($this->command)) {
            $this->command->info('Content templates seeded successfully.');
        } else {
            echo 'Content templates seeded successfully.' . PHP_EOL;
        }
    }
}
