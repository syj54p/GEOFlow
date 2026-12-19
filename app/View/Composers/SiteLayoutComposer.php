<?php

namespace App\View\Composers;

use App\Models\Category;
use App\Models\HostedSiteProfile;
use App\Models\LocalEntity;
use App\Services\Site\SiteScopedArticleQuery;
use App\Services\Site\SiteUrlGenerator;
use App\Support\Site\CurrentSite;
use App\Support\Site\SiteSettingsBag;
use App\Support\Site\SiteThemePreviewContext;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * 为前台 Blade 布局注入站点名称、分类导航等公共变量。
 */
final class SiteLayoutComposer
{
    public function __construct(
        private readonly SiteScopedArticleQuery $siteArticles,
        private readonly CurrentSite $currentSite,
        private readonly SiteUrlGenerator $siteUrls,
    ) {}

    public function compose(View $view): void
    {
        $map = SiteSettingsBag::all();
        $siteName = (string) ($map['site_name'] ?? config('geoflow.site_name', config('app.name')));
        $siteLogo = (string) ($map['site_logo'] ?? '');
        $siteFavicon = (string) ($map['site_favicon'] ?? '');
        $copyright = (string) ($map['copyright_info'] ?? '');
        $filingInfo = trim((string) ($map['filing_info'] ?? ''));
        $filingUrl = trim((string) ($map['filing_url'] ?? ''));
        $analyticsCode = app(SiteThemePreviewContext::class)->isActive() ? '' : (string) ($map['analytics_code'] ?? '');

        $categories = collect();
        if (Schema::hasTable('categories')) {
            $categories = Category::query()
                ->whereHas('articles', function ($q): void {
                    $this->siteArticles->apply($q);
                })
                ->orderBy('sort_order')
                ->orderBy('id')
                ->withCount([
                    'articles as published_count' => function ($q): void {
                        $this->siteArticles->apply($q);
                    },
                ])
                ->get();
        }

        $view->with([
            'siteName' => $siteName,
            'siteLogo' => $siteLogo,
            'siteFavicon' => $siteFavicon,
            'footerCopyright' => $copyright,
            'footerFilingInfo' => $filingInfo,
            'footerFilingUrl' => $filingUrl,
            'headAnalyticsCode' => $analyticsCode,
            'navCategories' => $categories,
            'hasLocationNav' => $this->hasPublishedLocations(),
            'siteIndexingAllowed' => ! $this->currentSite->isHosted()
                || $this->currentSite->profile()?->indexing_status === HostedSiteProfile::INDEXING_INDEX,
            'siteUrls' => $this->siteUrls,
        ]);
    }

    /** 导航里只给真实存在的入口：一家已发布门店都没有时，不挂空栏目。 */
    private function hasPublishedLocations(): bool
    {
        if (! Schema::hasTable('local_entities')) {
            return false;
        }

        return LocalEntity::query()
            ->forSite((int) ($this->currentSite->profileId() ?? 0))
            ->published()
            ->exists();
    }
}
