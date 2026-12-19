<?php

namespace Tests\Support;

use App\Models\Admin;

/**
 * K2/K4（2026-11-08）把 materials 与 tasks 路由挂上了 `api.tenant`：未绑租户且不带
 * `X-Site-Id` 的 Token 会在 scope 判定之前就被 422 拒掉。需要调这些端点的用例先用本
 * trait 拿一个固定租户身份；跨租户隔离本身的行为由 `tests/Feature/MultiTenant/` 覆盖。
 */
trait TenantApiTokens
{
    private const TENANT_SITE_ID = 7;

    /**
     * 签发一个绑定到固定租户的 API Token。
     *
     * @param  list<string>  $scopes
     */
    private function tenantToken(Admin $admin, string $name, array $scopes): string
    {
        $issued = $admin->createToken($name, $scopes);
        $issued->accessToken->forceFill(['site_id' => self::TENANT_SITE_ID])->save();

        return $issued->plainTextToken;
    }
}
