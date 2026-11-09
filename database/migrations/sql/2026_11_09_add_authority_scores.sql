-- =====================================================
-- GEOFlow 权威性评分数据库迁移脚本
-- 创建时间: 2026-11-09
-- 说明: 为 geo_diagnosis_runs 表添加权威性评分字段
-- =====================================================

-- 1. 为 geo_diagnosis_runs 表添加权威性评分字段
ALTER TABLE geo_diagnosis_runs
    ADD COLUMN IF NOT EXISTS authority_score INTEGER DEFAULT 0,
    ADD COLUMN IF NOT EXISTS authority_level VARCHAR(20),
    ADD COLUMN IF NOT EXISTS domain_authority_score INTEGER DEFAULT 0,
    ADD COLUMN IF NOT EXISTS content_structure_quality_score INTEGER DEFAULT 0,
    ADD COLUMN IF NOT EXISTS citation_credibility_score INTEGER DEFAULT 0;

-- 2. 为 geo_diagnosis_settings 表添加权威性权重配置字段
ALTER TABLE geo_diagnosis_settings
    ADD COLUMN IF NOT EXISTS authority_weights JSONB;

-- 3. 为现有设置记录初始化权威性权重（三维框架：域名35% + 结构35% + 引用30%）
UPDATE geo_diagnosis_settings
SET authority_weights = '{"domain_authority": 0.35, "content_structure_quality": 0.35, "citation_credibility": 0.30}'::jsonb
WHERE authority_weights IS NULL;

-- 4. 为新字段添加注释
COMMENT ON COLUMN geo_diagnosis_runs.authority_score IS '权威性综合评分 (0-100)';
COMMENT ON COLUMN geo_diagnosis_runs.authority_level IS '权威性等级 (high/medium/low)';
COMMENT ON COLUMN geo_diagnosis_runs.domain_authority_score IS '域名权威性得分 (0-100)';
COMMENT ON COLUMN geo_diagnosis_runs.content_structure_quality_score IS '内容结构质量得分 (0-100)';
COMMENT ON COLUMN geo_diagnosis_runs.citation_credibility_score IS '引用可信度得分 (0-100)';
COMMENT ON COLUMN geo_diagnosis_settings.authority_weights IS '权威性维度权重配置 JSON';

-- 5. 创建索引优化查询性能
CREATE INDEX IF NOT EXISTS idx_geo_diagnosis_runs_authority_score ON geo_diagnosis_runs(authority_score);
CREATE INDEX IF NOT EXISTS idx_geo_diagnosis_runs_authority_level ON geo_diagnosis_runs(authority_level);

-- =====================================================
-- 回滚脚本（如需撤销请执行以下 SQL）
-- =====================================================
-- DROP INDEX IF EXISTS idx_geo_diagnosis_runs_authority_level;
-- DROP INDEX IF EXISTS idx_geo_diagnosis_runs_authority_score;
-- ALTER TABLE geo_diagnosis_settings DROP COLUMN IF EXISTS authority_weights;
-- ALTER TABLE geo_diagnosis_runs DROP COLUMN IF EXISTS citation_credibility_score;
-- ALTER TABLE geo_diagnosis_runs DROP COLUMN IF EXISTS content_structure_quality_score;
-- ALTER TABLE geo_diagnosis_runs DROP COLUMN IF EXISTS domain_authority_score;
-- ALTER TABLE geo_diagnosis_runs DROP COLUMN IF EXISTS authority_level;
-- ALTER TABLE geo_diagnosis_runs DROP COLUMN IF EXISTS authority_score;
