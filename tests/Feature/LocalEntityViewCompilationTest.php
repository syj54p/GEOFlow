<?php

namespace Tests\Feature;

use Illuminate\View\Compilers\BladeCompiler;
use Tests\TestCase;

/**
 * Blade 的 @php 块匹配是「从第一个 @php 找到下一个 @endphp」，因此同一个模板里混用
 * 行内 @php(...) 与块状 @php...@endphp 会把中间整段当成原生 PHP：循环与插值不再编译，
 * 页面会把 Blade 源码直接吐给浏览器。实体模块的视图全部带循环，必须用编译闸守住这个形态。
 */
class LocalEntityViewCompilationTest extends TestCase
{
    public function test_local_entity_views_compile_without_leaving_blade_syntax_behind(): void
    {
        /** @var BladeCompiler $compiler */
        $compiler = app('blade.compiler');
        $paths = $this->viewPaths();

        $this->assertCount(8, $paths, '实体模块视图清单');

        $tokens = ['@php', '@endphp', '@foreach', '@endforeach', '@for(', '@if(', '@elseif(', '@endif', '@continue', '@include', '@includeIf', '{{ ', '@once', '@stack', '@extends'];

        foreach ($paths as $path) {
            $source = (string) file_get_contents($path);
            $this->assertNotSame('', $source, basename($path).' 读取失败');

            if (str_contains($source, '@php(') && str_contains($source, '@endphp')) {
                $this->fail(basename($path).' 混用了行内与块状 @php，Blade 会把整段吞成原生 PHP');
            }

            $compiled = $compiler->compileString($source);
            $this->assertStringContainsString('$__env', $compiled, basename($path).' 编译产物异常');

            foreach ($tokens as $token) {
                $this->assertStringNotContainsString(
                    $token,
                    $compiled,
                    basename($path).' 泄漏了未编译的 Blade 语法：'.$token
                );
            }
        }
    }

    public function test_site_location_views_render_the_structured_data_component(): void
    {
        /** @var BladeCompiler $compiler */
        $compiler = app('blade.compiler');
        $compiled = $compiler->compileString((string) file_get_contents(resource_path('views/site/location.blade.php')));

        $this->assertStringContainsString('components.json-ld', $compiled, '公开门店页必须输出 JSON-LD 节点');
        $this->assertStringContainsString('structuredData', $compiled, 'JSON-LD 必须来自控制器投影，而不是页面自己拼');
        $this->assertStringNotContainsString('<?php(', $compiled, '行内 @php 未编译会导致整页源码外泄');
    }

    /** @return list<string> */
    private function viewPaths(): array
    {
        $paths = array_merge(
            glob(resource_path('views/admin/local-entities/*.blade.php')) ?: [],
            glob(resource_path('views/admin/local-entities/partials/*.blade.php')) ?: [],
            glob(resource_path('views/site/location*.blade.php')) ?: [],
        );
        sort($paths);

        return array_values($paths);
    }
}
