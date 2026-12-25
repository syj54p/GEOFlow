<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\LocalEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantApiTokens;
use Tests\TestCase;

class ApiLocalEntityTest extends TestCase
{
    use RefreshDatabase;
    use TenantApiTokens;

    private function createActiveAdmin(string $username = 'local_entity_api_admin'): Admin
    {
        return Admin::query()->create([
            'username' => $username,
            'password' => 'secret-123',
            'email' => $username.'@example.com',
            'display_name' => 'Local Entity API Admin',
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    public function test_local_entities_index_requires_auth_and_read_scope(): void
    {
        $this->getJson('/api/v1/local-entities')->assertUnauthorized();

        $admin = $this->createActiveAdmin('le_scope_admin');
        $writeOnly = $this->tenantToken($admin, 'le-write-only', ['articles:write']);

        $this->withHeader('Authorization', 'Bearer '.$writeOnly)
            ->getJson('/api/v1/local-entities')
            ->assertForbidden();
    }

    public function test_local_entities_index_returns_only_published_entities_and_rewrites_base_url(): void
    {
        $admin = $this->createActiveAdmin('le_list_admin');
        $token = $this->tenantToken($admin, 'le-read', ['articles:read']);

        $publishedProfile = [
            'identity' => [
                'identity.name' => '山野鲜货成都旗舰店',
                'identity.brand_name' => '山野鲜货',
                'identity.description' => '成都本地生鲜直供门店',
            ],
            'contact' => [
                'contact.phones' => ['028-88886666'],
                'contact.email' => 'cd@shanye.test',
            ],
            'location' => [
                'location.street' => '天府大道北段 88 号',
                'location.city' => '成都市',
                'location.region' => '四川省',
                'location.country' => 'CN',
            ],
        ];

        $published = LocalEntity::query()->create([
            'site_id' => 0,
            'kind' => 'store',
            'name' => '山野鲜货成都旗舰店',
            'slug' => 'chengdu-flagship',
            'status' => 'published',
            'is_primary' => true,
            'sort_order' => 1,
            'draft_json' => $publishedProfile,
            'published_json' => $publishedProfile,
            'published_hash' => LocalEntity::profileHash($publishedProfile),
            'published_at' => now(),
        ]);

        LocalEntity::query()->create([
            'site_id' => 0,
            'kind' => 'factory',
            'name' => '未发布草稿工厂',
            'slug' => 'draft-factory',
            'status' => 'draft',
            'is_primary' => false,
            'sort_order' => 2,
            'draft_json' => ['identity' => ['name' => '未发布草稿工厂']],
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/local-entities?base_url=https://client-site.example.com&path_prefix=/stores');

        $response->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.organization_id', 'https://client-site.example.com/#organization')
            ->assertJsonPath('data.items.0.id', $published->id)
            ->assertJsonPath('data.items.0.slug', 'chengdu-flagship')
            ->assertJsonPath('data.items.0.entity_url', 'https://client-site.example.com/stores/chengdu-flagship')
            ->assertJsonPath('data.items.0.schema_node.@id', 'https://client-site.example.com/stores/chengdu-flagship#local-business')
            ->assertJsonPath('data.items.0.schema_node.url', 'https://client-site.example.com/stores/chengdu-flagship')
            ->assertJsonPath('data.items.0.schema_node.parentOrganization.@id', 'https://client-site.example.com/#organization')
            ->assertJsonCount(1, 'data.schema_nodes');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/local-entities/chengdu-flagship?base_url=https://client-site.example.com')
            ->assertOk()
            ->assertJsonPath('data.slug', 'chengdu-flagship')
            ->assertJsonPath('data.entity_url', 'https://client-site.example.com/locations/chengdu-flagship');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/local-entities/draft-factory')
            ->assertNotFound();
    }
}
