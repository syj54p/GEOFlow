<?php

namespace App\Models;

use App\Support\LocalEntity\LocalEntityContract;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocalEntityConfirmation extends Model
{
    public const SOURCES = [
        'license' => '营业执照/登记证',
        'official_site' => '企业官网',
        'storefront' => '实地查看',
        'phone_call' => '电话核实',
        'platform' => '地图/点评后台',
        'document' => '内部文件',
        'other' => '其它来源',
    ];

    protected $fillable = [
        'entity_id', 'group_key', 'source_type', 'source_ref', 'note',
        'confirmed_by_admin_id', 'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'entity_id' => 'integer',
            'confirmed_by_admin_id' => 'integer',
            'confirmed_at' => 'datetime',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(LocalEntity::class, 'entity_id');
    }

    /** 核实来源的可选项：后台文案走语言包，缺译时退回内置中文。 @return array<string,string> */
    public static function sources(): array
    {
        $out = [];
        foreach (self::SOURCES as $key => $fallback) {
            $label = __('admin.local_entities.sources.'.$key);
            $out[$key] = $label === 'admin.local_entities.sources.'.$key ? $fallback : $label;
        }

        return $out;
    }

    /** 核实到期时间：超过该日期后，这条核实不能再作为对外事实的凭据。 */
    public function expiresAt(): ?Carbon
    {
        return $this->confirmed_at?->copy()->addDays(LocalEntityContract::confirmTtl((string) $this->group_key));
    }

    public function isStale(): bool
    {
        $expiresAt = $this->expiresAt();

        return $expiresAt === null || $expiresAt->lt(now());
    }
}
